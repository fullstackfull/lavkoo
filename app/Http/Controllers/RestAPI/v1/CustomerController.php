<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Enums\Address\AddressChannel;
use App\Http\Controllers\Controller;
use App\Http\Requests\API\v1\SupportTicketRequest;
use App\Http\Requests\API\v1\UpdateProfileApiRequest;
use App\Models\BusinessSetting;
use App\Models\DeliveryCountryCode;
use App\Models\DeliveryZipCode;
use App\Models\GuestUser;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Review;
use App\Models\ShippingAddress;
use App\Models\SupportTicket;
use App\Models\SupportTicketConv;
use App\Models\Wishlist;
use App\Services\Documents\Paper;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Storefront\OrderMarketReading;
use App\Services\Address\AddressSchema;
use App\Services\Address\AddressSnapshot;
use App\Services\Address\StorefrontAddressService;
use App\Services\Geography\Address\PlaceOfAnAddress;
use App\Services\Shipping\CrossBorderPolicy;
use App\Services\Shipping\ShippingEligibility;
use App\Services\CustomerAccountDeletionGuardService;
use App\Services\CustomerAccountDeletionService;
use App\Services\DigitalFileAddressService;
use App\Services\SupportTicketService;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Services\Identity\WhatAGuestReadsBack;
use App\Services\ShippingAddressService;
use App\Traits\CommonTrait;
use App\Traits\PdfGenerator;
use App\Traits\FileManagerTrait;
use App\Models\User;
use App\Services\Address\DefaultAddress;
use App\Services\Identity\ANewPassword;
use App\Services\Identity\ProofBeforeAWeightyChange;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Orders\OrderHistory;
use App\Utils\CustomerManager;
use App\Utils\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Auction\app\Models\AuctionBid;
use Modules\Auction\app\Models\AuctionParticipant;
use Modules\Auction\app\Models\AuctionProduct;
use Modules\Auction\app\Models\AuctionSavedProduct;
use Modules\Auction\app\Services\AuctionAccountDeletionGuardService;
use App\Services\Storefront\AuctionMarkets;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Wallet\MarketBalanceReader;

class CustomerController extends Controller
{
    use CommonTrait, PdfGenerator, FileManagerTrait;

    private const ADDRESS_FIELDS = ['contact_person_name', 'address_type', 'address', 'city', 'zip', 'country', 'phone', 'latitude', 'longitude', 'is_billing'];

    // `zip` is here so the per-market postal-code rule (H1-05) is asked on this path too; the address service reads it and returns
    // nothing named `zip`, so what is stored is still only what the customer typed.
    private const STRUCTURED_ADDRESS_FIELDS = ['country', 'city', 'region_id', 'city_id', 'place_id', 'district', 'national_address', 'phone', 'zip'];

    private const LOCATION_FIELDS = ['city', 'country', 'region_id', 'city_id', 'place_id', 'district', 'national_address'];

    public function __construct(
        private readonly ShippingAddressService $shippingAddressService,
        private readonly DigitalFileAddressService $digitalFileAddresses,
        private readonly CustomerAccountDeletionGuardService $accountDeletionGuard,
        private readonly CustomerAccountDeletionService $customerAccountDeletionService,
        private readonly OrderMarketReading $orderMarketReading,
    )
    {
    }

    public function info(Request $request):JsonResponse
    {
        $user = $request->user();
        $getUser = User::where(['id' => $user->id])->first();
        $referralUserCount = User::where('referred_by', $user->id)->count();
        $user->referral_user_count = $referralUserCount;
        $user->orders_count = User::withCount('orders')->find($user->id)->orders_count;
        $user->is_phone_verified = $getUser->is_phone_verified;
        $user->email_verified_at = $getUser->email_verified_at;

        // Mirrors shouldShowAuctionMenu() in Modules/Auction/app/Utils/auction-menu-helper.php
        // using the API-resolved user instead of the customer guard.
        $auctionAddonPublished = function_exists('getCheckAddonPublishedStatus') && getCheckAddonPublishedStatus(moduleName: 'Auction');
        if (!$auctionAddonPublished || !app(AuctionMarkets::class)->areOfferedHere()) {
            $user->show_auction_menu_for_customer = 0;
        } elseif (getWebConfig(name: 'auction_feature_status')) {
            $user->show_auction_menu_for_customer = 1;
        } else {
            $hasEngagement = AuctionBid::where('user_id', $user->id)->exists()
                || AuctionParticipant::where('user_id', $user->id)->exists()
                || AuctionSavedProduct::where('user_id', $user->id)->exists()
                || AuctionProduct::where('owner_type', 'customer')->where('owner_id', $user->id)->exists();
            $user->show_auction_menu_for_customer = $hasEngagement ? 1 : 0;
        }

        // The two balances of the market being served, which the app names in its `X-Storefront` header (E-01, E-04, J-09). Every other
        // customer-facing balance read already asks MarketBalanceReader -- the wallet list, the loyalty list, both web pages, the till's
        // customer lookup and the overdraft check that judges a wallet payment -- and this profile was the one that did not, so a customer
        // with a hundred dinars in Kuwait and nothing in Riyadh was shown one number here that was neither, beside a wallet screen that had
        // it right. The reader answers the `users` column untouched for a market that has not been switched over and for a request that
        // names no market, which is every request as the platform ships, so the shape of this answer does not move: a whole number of
        // points still reaches the app without a decimal point.
        //
        // Replaced in the payload rather than on the model, deliberately: `$user` is the authenticated instance for the whole request, and
        // writing a market's balance onto it would leave the wrong figure in the one column every movement is still written to, for anything
        // later in the request that saved it.
        // `$user` and not `$getUser`: this answer has always been `$user` serialised, so the two balances are replaced in THAT payload and
        // every other field keeps the shape the app has always read. The guards hand over `App\User`, which the reader takes.
        $balances = app(MarketBalanceReader::class);

        return response()->json(array_replace($user->toArray(), [
            'wallet_balance' => $balances->wallet($user),
            'loyalty_point' => $balances->points($user),
            // A key the released apps have always been answered. What stands under it is no longer said to anybody.
            'email_verification_token' => null,
        // And the marketing choices this customer HOLDS, so the app's account page can show its boxes ticked the way the website's
        // does -- it reads `holdsAGrant()` per channel as it renders, and an app has no such moment (A2-13). The held state, not the
        // last decision: a grant then a withdrawal reads false. Absent entirely while the forms switch or the consent gate is off,
        // which is every installation today, so the shape of this answer does not move.
        ] + app(MarketingConsentChoice::class)->apiHeldBy((int) $user->id)), 200);
    }

    public function create_support_ticket(SupportTicketRequest $request)
    {
        $images = [];
        if ($request->file('image')) {
            foreach ($request->image as $key => $value) {
                $image_name = $this->upload('support-ticket/', 'webp', $value);
                $images[] = [
                    'file_name' => $image_name,
                    'storage' => getWebConfig(name: 'storage_connection_type') ?? 'public',
                ];
            }
        }

        $request['customer_id'] = $request->user()->id;
        $request['status'] = 'pending';
        $request['attachment'] = $images;

        try {
            CustomerManager::create_support_ticket($request);
        } catch (\Exception $e) {
            return response()->json([
                'errors' => [
                    'code' => 'failed',
                    'message' => translate('answer_something_went_wrong'),
                ],
            ], 422);
        }
        return response()->json(['message' => translate('answer_support_ticket_created_successfully')], 200);
    }

    public function account_delete(Request $request, $id): JsonResponse
    {
        if ($request->user()->id == $id) {
            $user = User::find($id);
            if (Order::onItsWayForCustomer($user->id)->exists()) {
                return response()->json(['message' => translate('answer_due_to_ongoing_orders_you_are_unable_to_delete_your_account')], 403);
            }

            if (getCheckAddonPublishedStatus(moduleName: 'Auction')) {
                $auctionBlocker = app(AuctionAccountDeletionGuardService::class)->blockingReason((int) $user->id);
                if ($auctionBlocker !== null) {
                    return response()->json(['message' => translate($auctionBlocker)], 403);
                }
            }

            $moneyBlocker = $this->accountDeletionGuard->blockingReason(customer: $user);
            if ($moneyBlocker !== null) {
                return response()->json(['message' => translate($moneyBlocker)], 403);
            }

            $this->delete('/profile/' . $user['image']);
            $this->customerAccountDeletionService->closeAccount(customer: $user);
            return response()->json(['message' => translate('answer_your_account_deleted_successfully')], 200);
        } else {
            return response()->json(['message' => 'access_denied!!'], 403);
        }
    }

    public function reply_support_ticket(Request $request, $ticket_id)
    {
        // Ownership: without this any authenticated customer could reopen and reply on another
        // customer's ticket by passing its id.
        $ownTicket = SupportTicket::where('id', $ticket_id)->where('customer_id', $request->user()->id)->first();
        if (!$ownTicket) {
            return response()->json(['message' => translate('ticket_not_found')], 404);
        }

        DB::table('support_tickets')->where(['id' => $ticket_id])->update([
            'status' => 'open',
            'updated_at' => now(),
        ]);

        $images = [];
        if ($request->file('image')) {
            foreach ($request->image as $key => $value) {
                $image_name = $this->upload('support-ticket/', 'webp', $value);
                $images[] = [
                    'file_name' => $image_name,
                    'storage' => getWebConfig(name: 'storage_connection_type') ?? 'public',
                ];
            }
        }

        $support = new SupportTicketConv();
        $support->support_ticket_id = $ticket_id;
        $support->attachment = $images;
        $support->admin_id = 0;
        $support->customer_message = $request['message'];
        $support->save();
        return response()->json(['message' => translate('answer_support_ticket_reply_sent')], 200);
    }

    public function get_support_tickets(Request $request)
    {
        return response()->json(SupportTicket::where('customer_id', $request->user()->id)->latest()->get(), 200);
    }

    public function get_support_ticket_conv($ticket_id)
    {
        // Ownership: the conversation is private (PII / support messages). Only the ticket's owner may read it.
        $support_ticket = SupportTicket::where('id', $ticket_id)->where('customer_id', auth('api')->id())->first();
        if (!$support_ticket) {
            return response()->json(['message' => translate('ticket_not_found')], 404);
        }
        $conversations = SupportTicketConv::where('support_ticket_id', $ticket_id)->get();

        $conversations = $conversations->toArray();

        if ($support_ticket) {
            $description = array(
                'support_ticket_id' => $ticket_id,
                'admin_id' => null,
                'customer_message' => $support_ticket->description,
                'admin_message' => null,
                'attachment' => $support_ticket->attachment,
                'attachment_full_url' => $support_ticket->attachment_full_url,
                'position' => 0,
                'created_at' => $support_ticket->created_at,
                'updated_at' => $support_ticket->updated_at,
            );
            array_unshift($conversations, $description);
        }
        return response()->json($conversations, 200);
    }

    public function support_ticket_close($id)
    {
        // Ownership: scope to the caller's own ticket.
        $ticket = SupportTicket::where('id', $id)->where('customer_id', auth('api')->id())->first();
        if ($ticket) {
            $ticket->status = 'close';
            $ticket->updated_at = now();
            $ticket->save();
            return response()->json(['message' => translate('answer_successfully_close_the_ticket')], 200);
        }
        return response()->json(['message' => translate('answer_ticket_not_found')], 403);
    }

    public function deleteSupportTicket(int $id, SupportTicketService $tickets): JsonResponse
    {
        return $tickets->deleteOf(customerId: (int) auth('api')->id(), ticketId: $id)
            ? response()->json(['message' => translate('the_ticket_is_deleted')])
            : response()->json(['message' => translate('ticket_not_found')], 404);
    }

    public function add_to_wishlist(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $wishlist = Wishlist::where('customer_id', $request->user()->id)->where('product_id', $request->product_id)->first();

        if (empty($wishlist)) {
            $wishlist = new Wishlist;
            $wishlist->customer_id = $request->user()->id;
            $wishlist->product_id = $request->product_id;
            $wishlist->save();
            return response()->json(['message' => translate('answer_successfully_added')], 200);
        }

        return response()->json(['message' => translate('answer_already_in_your_wishlist')], 409);
    }

    public function remove_from_wishlist(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $wishlist = Wishlist::where('customer_id', $request->user()->id)->where('product_id', $request->product_id)->first();

        if (!empty($wishlist)) {
            Wishlist::where(['customer_id' => $request->user()->id, 'product_id' => $request->product_id])->delete();
            return response()->json(['message' => translate('successfully_removed')], 200);

        }
        return response()->json(['message' => translate('No such data found!')], 404);
    }

    public function wish_list(Request $request):JsonResponse
    {
        $wishlist = Wishlist::whereHas('wishlistProduct', function ($query) use ($request) {
            return $query->when(isset($request['search']) && !empty($request['search']), function ($query) use ($request) {
                return $query->where('name', 'like', '%' . $request['search'] . '%');
            });
        })->with(['productFullInfo' => function ($query) {
            return $query->with(['reviews', 'rating', 'clearanceSale' => function ($query) {
                return $query->active();
            }])->withCount('reviews')->withAvg('reviews', 'rating');
        }])->where('customer_id', $request->user()->id)->get();

        $wishlist->map(function ($data) {
            $data['productFullInfo'] = Helpers::product_data_formatting(json_decode($data['productFullInfo'], true));
            return $data;
        });

        return response()->json($wishlist, 200);
    }

    public function address_list(Request $request): JsonResponse
    {
        $addresses = app(DefaultAddress::class)->first(addresses: $this->ownAddresses(request: $request))->get();

        // A2-12: each saved address says whether the storefront this request is served from can deliver to it, and the checkout refuses
        // the ones it cannot by the same rule. Added only while the cross-border engine is ON: with it off the question does not arise,
        // every saved address is deliverable, and this answer stays byte for byte the one an unmigrated store has always given.
        $undeliverable = ShippingEligibility::isOn() ? app(StorefrontAddressService::class)->undeliverableAddressIds($addresses) : null;
        // The REASON as well as the flag, already in the customer's language, and only on an address that has one (J-14). An app that
        // learns which address cannot be delivered to has to be able to say why, and the sentence it shows must be the sentence the
        // checkout refuses the order with -- so it is this key, translated here, rather than a string the app keeps in step by hand.
        $refusal = static fn (): string => translate(CrossBorderPolicy::REFUSAL);
        $flagOf = static fn (ShippingAddress $address): array => $undeliverable === null
            ? []
            : (in_array($address->getKey(), $undeliverable, true)
                ? ['storefront_can_deliver' => false, 'storefront_delivery_refusal' => $refusal()]
                : ['storefront_can_deliver' => true]);

        if (!AddressSchema::enabled()) {
            return response()->json(
                $undeliverable === null
                    ? $addresses
                    : $addresses->map(static fn (ShippingAddress $address): array => $address->toArray() + $flagOf($address))->values(),
                200,
            );
        }

        $places = app(PlaceOfAnAddress::class);

        return response()->json(
            $addresses->map(static fn (ShippingAddress $address): array => [...AddressSnapshot::build($address), ...$places->ofASavedAddress($address)] + $flagOf($address))->values(),
            200,
        );
    }

    public function add_new_address(Request $request):JsonResponse
    {
        [$structuredAttributes, $structuredError] = $this->structuredAddress(request: $request);
        $isStructured = $structuredAttributes !== [] || $structuredError !== null;

        $validator = Validator::make($request->all(), [
            'contact_person_name' => 'required',
            'address_type' => 'required',
            'address' => 'required',
            'city' => $isStructured ? 'nullable' : 'required',
            'zip' => !$isStructured && getWebConfig(name: 'delivery_zip_code_area_restriction') ? 'required' : 'nullable',
            'country' => 'required|string|max:191',
            'phone' => 'required',
            'latitude' => $isStructured ? 'nullable' : 'required',
            'longitude' => $isStructured ? 'nullable' : 'required',
            // Optional: an app that only knows about "my address" should not have to classify it.
            'is_billing' => 'nullable|boolean',
            'region_id' => 'nullable',
            'city_id' => 'nullable',
            'district' => 'nullable',
            'national_address' => 'nullable',
        ]);
        $validator->after(fn ($validator) => $validator->errors()->merge($structuredError?->errors() ?? []));

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $zip_restrict_status = getWebConfig(name: 'delivery_zip_code_area_restriction');
        $country_restrict_status = getWebConfig(name: 'delivery_country_restriction');

        if ($country_restrict_status && !self::delivery_country_exist_check($structuredAttributes['country'] ?? $request->input('country'))) {
            return response()->json(['message' => translate('Delivery_unavailable_for_this_country')], 403);

        } elseif ($zip_restrict_status && !self::delivery_zipcode_exist_check($request->input('zip'))) {
            return response()->json(['message' => translate('Delivery_unavailable_for_this_zip_code_area')], 403);
        }

        $user = Helpers::getCustomerInformation($request);

        $address = [
            'customer_id' => $user == 'offline' ? $request->guest_id : $user->id,
            'is_guest' => $user == 'offline' ? 1 : 0,
            'contact_person_name' => $request->contact_person_name,
            'address_type' => $request->address_type,
            'address' => $request->address,
            'city' => $request->city,
            'zip' => $request->zip,
            'country' => $request->country,
            'phone' => $request->phone,
            'email' => $request->email,
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'is_billing' => (int) ($request->is_billing ?? 0),
            'created_at' => now(),
            'updated_at' => now(),
        ];
        $addressId = ShippingAddress::insertGetId(array_merge($address, $structuredAttributes));
        if ($user == 'offline') {
            app(WhatAGuestReadsBack::class)->rememberAddress(guestId: $request->guest_id, addressId: $addressId);
        }
        return response()->json(['message' => translate('successfully added!')], 200);
    }

    public function update_address(Request $request): JsonResponse
    {
        $shippingAddress = $this->ownAddresses(request: $request)->where('id', $request->id)->first();

        if (!$shippingAddress) {
            // 200 here made the app read "not_found" as a successful update.
            return response()->json(['message' => translate('not_found')], 404);
        }

        [$structuredAttributes, $structuredError] = $this->structuredAddress(request: $request, existing: $shippingAddress);
        if ($structuredError !== null) {
            return $this->refusedAddress(refusal: $structuredError);
        }

        $zipRestrictStatus = getWebConfig(name: 'delivery_zip_code_area_restriction');
        $countryRestrictStatus = getWebConfig(name: 'delivery_country_restriction');

        if ($countryRestrictStatus && !self::delivery_country_exist_check($structuredAttributes['country'] ?? $request->input('country', $shippingAddress->country))) {
            return response()->json(['error_type' => 'address', 'message' => translate('Delivery_unavailable_for_this_country')], 403);
        } elseif ($zipRestrictStatus && !self::delivery_zipcode_exist_check($request->input('zip', $shippingAddress->zip))) {
            return response()->json(['error_type' => 'zip_code', 'message' => translate('Delivery_unavailable_for_this_zip_code_area')], 403);
        }

        // Only what the app sent is changed: a field it left out (the ZIP code, or the structured address of an app that predates it) keeps its value.
        // The structured columns are decided again from the row as it is when it is written, so an edit made from a stale read cannot leave ids that name another city.
        try {
            $this->shippingAddressService->amend(
                address: $shippingAddress,
                attributes: $request->only(self::ADDRESS_FIELDS),
                structuredFor: function (ShippingAddress $current) use ($request): array {
                    [$columns, $refusal] = $this->structuredAddress(request: $request, existing: $current);

                    return $refusal === null ? $columns : throw $refusal;
                },
            );
        } catch (ValidationException $refusal) {
            return $this->refusedAddress(refusal: $refusal);
        }

        return response()->json(['message' => translate('update_successful')], 200);
    }

    /** The endpoint's older refusals carry a `message`; a build that reads it is told what to do, one that reads `errors` is too. */
    private function refusedAddress(ValidationException $refusal): JsonResponse
    {
        return response()->json([
            'message' => (string) collect($refusal->errors())->flatten()->first(),
            'errors' => Helpers::validationErrorProcessor($refusal->validator),
        ], 403);
    }

    public function delete_address(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'address_id' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $shipping_address = $this->ownAddresses(request: $request)->where('id', $request['address_id'])->first();

        if ($shipping_address && $shipping_address->delete()) {
            return response()->json(['message' => translate('answer_successfully_removed')], 200);
        }
        return response()->json(['message' => translate('No such data found!')], 404);
    }

    public function chooseDefaultAddress(Request $request): JsonResponse
    {
        return app(DefaultAddress::class)->choose(owned: $this->ownAddresses(request: $request), addressId: $request['address_id'])
            ? response()->json(['message' => translate('this_address_is_offered_first_from_now_on')])
            : response()->json(['message' => translate('not_found')], 404);
    }

    /** The saved addresses of whoever is calling: the signed-in customer's, or the guest's own. A guest never reaches a customer's row. */
    private function ownAddresses(Request $request): Builder
    {
        $user = Helpers::getCustomerInformation($request);

        return $user == 'offline'
            ? app(WhatAGuestReadsBack::class)->savedAddressesOf(query: ShippingAddress::query(), guestId: $request->guest_id)
            : ShippingAddress::where(['customer_id' => $user->id, 'is_guest' => '0']);
    }

    /**
     * The region, city, district and National Address columns for this request: none while the store, the country or an older app
     * keeps the old fields, the exception when the structured address was sent wrongly or an older app would overwrite one. Editing
     * something else about a saved address (its type, its phone) leaves its place alone.
     *
     * @return array{0: array<string, mixed>, 1: ValidationException|null}
     */
    private function structuredAddress(Request $request, ?ShippingAddress $existing = null): array
    {
        try {
            if ($existing !== null && !$request->hasAny(self::LOCATION_FIELDS)) {
                if ($request->has('phone')) {
                    $this->shippingAddressService->assertPhone(phone: $request->input('phone'), country: $existing->country, channel: AddressChannel::Api);
                }
                if ($request->has('zip')) {
                    $this->shippingAddressService->assertPostalCode(zip: $request->input('zip'), country: $existing->country);
                }

                return [[], null];
            }

            return [$this->shippingAddressService->structuredAttributes(input: $request->only(self::STRUCTURED_ADDRESS_FIELDS), channel: AddressChannel::Api, existing: $existing), null];
        } catch (ValidationException $exception) {
            return [[], $exception];
        }
    }

    public function get_order_list(Request $request): JsonResponse
    {
        $status = array(
            'ongoing' => ['out_for_delivery', 'processing', 'confirmed', 'pending'],
            'canceled' => ['canceled', 'failed', 'returned'],
            'delivered' => ['delivered'],
        );

        $orders = Order::with(['details.product', 'deliveryMan', 'seller.shop', 'deliveryManReview'])
            ->withSum('details as order_details_count', 'qty')
            ->where(['customer_id' => $request->user()->id, 'is_guest' => '0'])
            ->when($request->status && $request->status != 'all', function ($query) use ($request, $status) {
                $query->whereIn('order_status', $status[$request->status])
                    ->when($request->type == 'reorder', function ($query) use ($request) {
                        $query->where('order_type', 'default_type');
                    });
            })
            ->when($request['storefront'], fn ($query) => $this->orderMarketReading->narrowToPickedMarket($query, $request['storefront']))
            ->tap(static fn (Builder $query) => app(OrderHistory::class)->narrow(orders: $query, state: null, words: OrderHistory::words(asked: $request['search'])))
            ->orderBy('id', 'desc')
            ->paginate($request['limit'], ['*'], 'page', $request['offset']);

        $orders->map(function ($data) {
            $data->details->map(function ($query) {
                $query['product'] = Helpers::product_data_formatting(json_decode($query['product'], true));
                return $query;
            });

            return $data;
        });

        // Additive: the row's own columns are untouched and three keys say what they MEAN -- an order that carries no stamp still names
        // the market and the company it was sold by, which a null column cannot do.
        $this->orderMarketReading->nameOn($orders->items());

        $orders = [
            'total_size' => $orders->total(),
            'limit' => $request['limit'],
            'offset' => $request['offset'],
            'orders' => $orders->items()
        ];
        return response()->json($orders, 200);
    }

    public function get_order_details(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $user = Helpers::getCustomerInformation($request);

        $detailsList = OrderDetail::with(['productAllStatus', 'order.offlinePayments', 'order.deliveryMan', 'order.deliveryManReview', 'verificationImages', 'seller.shop', 'latestEditHistory'])
            ->whereHas('order', function ($query) use ($request, $user) {
                $user == 'offline'
                    ? app(WhatAGuestReadsBack::class)->ordersOf(query: $query, guestId: $request->guest_id)
                    : $query->ownedByCustomer(customerId: $user->id);
            })
            ->where(['order_id' => $request['order_id']])
            ->get();

        $detailsList->map(function ($query) use ($user) {
            $query['variation'] = is_array($query['variation']) ? $query['variation'] : json_decode($query['variation'], true);
            $currentProduct = Product::with(['digitalVariation', 'clearanceSale' => function ($query) {
                return $query->active();
            }])->where('id', $query['product_id'])->first();
            $product = json_decode($query['product_details'], true);
            $product['thumbnail_full_url'] = $currentProduct?->thumbnail_full_url;
            if (isset($product['product_type']) && $product['product_type'] == 'digital' && $product['digital_product_type'] == 'ready_product' && $product['digital_file_ready']) {
                $product['digital_file_ready_full_url'] = $this->digitalFileAddresses->readyFileAnswerOfLine(orderDetail: $query);
            }
            $query['product_details'] = Helpers::product_data_formatting_for_json_data($product);

            // Only a customer can review a product, so a guest's line has no review to look for.
            $reviews = $user === 'offline'
                ? []
                : Review::writtenBy(customerId: $user->id)->where('product_id', $query['product_id'])->whereNull('delivery_man_id')->get();
            $reviewData = null;
            foreach ($reviews as $review) {
                if ($review->order_id == $query['order_id']) {
                    $reviewData = $review;
                }
            }
            $query['reviewData'] = $reviewData;
            return $query;
        });

        $this->orderMarketReading->nameOn($detailsList->pluck('order')->filter());

        return response()->json($detailsList, 200);
    }

    public function getOrderInvoice(Request $request): JsonResponse
    {
        // Ownership scope: an invoice carries the customer's PII and must not be downloadable for an
        // arbitrary order id. Authenticated customer -> own orders; guest -> orders under their guest_id.
        $order = Order::with('seller')->with('shipping')
            ->where('id', $request['order_id'])
            ->where(function ($query) use ($request) {
                auth('api')->check()
                    ? $query->ownedByCustomer(customerId: auth('api')->id())
                    : app(WhatAGuestReadsBack::class)->ordersOf(query: $query, guestId: $request['guest_id']);
            })
            ->first();

        if (!$order) {
            return response()->json(['errors' => [['code' => 'order', 'message' => translate('not_found')]]], 404);
        }

        $invoiceSettings = json_decode(BusinessSetting::where(['type' => 'invoice_settings'])->first()?->value, true);
        $mpdf = Paper::sheet();
        // Unconditional, as SellerInvoiceService does it: this method prints nothing but invoices, and the condition that stood here
        // asked about a `$pdfType` the method has no parameter for, so it created the variable rather than reading one. Written as a
        // comparison it would be an undefined-variable warning and no footer on any customer's invoice.
        $mpdf->SetHTMLFooter($this->footerHtml(requestFrom: 'web'));
        // The variables are named, not compact()ed: an arrow function captures only what its body
        // mentions by name, and compact() names them in strings, so the template was handed nothing
        // and this route answered with "compact(): Undefined variable $order" instead of an invoice.
        $mpdf_view = app(StorefrontCurrency::class)->withinOrderCurrency(
            order: $order,
            callback: fn (): string => \View::make(VIEW_FILE_NAMES['order_invoice'], ['order' => $order, 'invoiceSettings' => $invoiceSettings])->render(),
        );
        $mpdf->WriteHTML($mpdf_view);
        $pdfContentStr = $mpdf->Output('', 'S');
        $pdfContentBytes = $pdfContentStr;
        $byteArray = array_values(unpack('C*', $pdfContentBytes));
        return response()->json($byteArray);
    }

    public function getOrderById(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        // Ownership scope: authenticated customer -> own orders; guest -> orders under their guest_id.
        $order = Order::withCount('orderDetails')->with(['deliveryMan', 'offlinePayments', 'verificationImages', 'latestEditHistory', 'orderEditHistory'])
            ->where('id', $request['order_id'])
            ->where(function ($query) use ($request) {
                auth('api')->check()
                    ? $query->ownedByCustomer(customerId: auth('api')->id())
                    : app(WhatAGuestReadsBack::class)->ordersOf(query: $query, guestId: $request['guest_id']);
            })
            ->first();
        if (!$order) {
            return response()->json(['errors' => [['code' => 'order', 'message' => translate('not_found')]]], 404);
        }
        if (isset($order['offlinePayments'])) {
            $order['offlinePayments']->payment_info = $order->offlinePayments->payment_info;
        }
        $order = json_decode(json_encode($order), true);
        $order += $this->orderMarketReading->of($order);
        // Additive: only an order that has provider shipments carries this key, so existing responses are unchanged.
        if ($fulfillments = app(CustomerFulfillmentPresenter::class)->forOrder((int) $order['id'])) {
            $order['fulfillments'] = $fulfillments;
        }
        return response()->json($order, 200);
    }

    public function update_profile(UpdateProfileApiRequest $request):JsonResponse
    {
        $user = User::where(['id' => $request->user()->id])->first();
        $imageName = $request->user()->image;
        if ($request->has('image')) {
            $imageName = $this->update('profile/', $request->user()->image, 'webp', $request->file('image'));
        }

        $password = $request->user()->password;
        if (filled($request['password'])) {
            $password = bcrypt($request['password']);
        }

        User::where(['id' => $request->user()->id])->update([
            'f_name' => $request->f_name,
            'l_name' => $request->l_name,
            'image' => $imageName,
            'phone' => $user['is_phone_verified'] ? $user['phone'] : $request['phone'],
            'email' => $request['email'],
            'is_phone_verified' => $request['phone'] == $user['phone'] ? $user['is_phone_verified'] : 0,
            'is_email_verified' => $request['email'] == $user['email'] ? $user['is_email_verified'] : 0,
            'email_verified_at' => $request['email'] == $user['email'] ? $user['email_verified_at'] : null,
            'password' => $password,
            'updated_at' => now(),
        ]);
        if ($password !== $user['password']) {
            app(ANewPassword::class)->ofCustomer(id: $user['id'], keptToken: $request->user()->token()?->id);
        }
        app(ProofBeforeAWeightyChange::class)->tellTheFormerAddress(former: $user['email'], new: $request['email']);

        // The account page's half of the marketing choice (I1-05, A1-V6), through the one service the website's own account page uses:
        // a yes per ticked channel, a no per box that was shown and left empty, and nothing for a channel whose field was not posted. A
        // save that changes nothing writes nothing, because the store is append-only and a row per save is noise rather than a trail. It
        // answers 0 before reading anything while the consent gate or the forms switch is off, which is every installation today.
        app(MarketingConsentChoice::class)->recordOnTheAccountPage(customerId: (int) $request->user()->id, input: $request->all());

        return response()->json(['message' => translate('successfully_updated')], 200);
    }

    public function update_cm_firebase_token(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'cm_firebase_token' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $user = Helpers::getCustomerInformation($request);

        if ($user == 'offline') {
            $guest = GuestUser::find($request->guest_id);

            if ($guest === null) {
                return response()->json(['errors' => [['code' => 'guest_id', 'message' => translate('not_found')]]], 404);
            }

            // An older release sends this at every start and shows whatever refuses it, so it is answered as before.
            if (app(WhatAGuestReadsBack::class)->mayMoveThePhoneOf($guest)) {
                $guest->fcm_token = $request['cm_firebase_token'];
                $guest->save();
            }
        } else {
            DB::table('users')->where('id', $user->id)->update([
                'cm_firebase_token' => $request['cm_firebase_token'],
            ]);
        }

        return response()->json(['message' => translate('successfully_updated')], 200);
    }

    public function get_restricted_country_list(Request $request)
    {
        $stored_countries = DeliveryCountryCode::orderBy('country_code', 'ASC')->pluck('country_code')->toArray();
        $country_list = COUNTRIES;

        $countries = array();

        foreach ($country_list as $country) {
            if (in_array($country['code'], $stored_countries)) {
                $countries [] = $country['name'];
            }
        }

        if ($request->search) {
            $countries = array_values(preg_grep('~' . $request->search . '~i', $countries));
        }

        return response()->json($countries, 200);
    }

    public function get_restricted_zip_list(Request $request)
    {
        $zipcodes = DeliveryZipCode::orderBy('zipcode', 'ASC')
            ->when($request->search, function ($query) use ($request) {
                $query->where('zipcode', 'like', "%{$request->search}%");
            })
            ->get();

        return response()->json($zipcodes, 200);
    }

    public function language_change(Request $request): JsonResponse
    {
        $user = Helpers::getCustomerInformation($request);

        if ($user != 'offline') {
            $user->app_language = LanguageOfAFolder::inThisShop($request->current_language);
            $user->save();
        }

        return response()->json(['message' => translate('answer_changed_successfully')], 200);
    }
}
