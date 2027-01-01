<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Models\Cart;
use App\Models\OtoAccount;
use App\Models\OtoAccountBinding;
use App\Models\OtoCheckoutChoice;
use App\Models\OtoChoiceRule;
use App\Models\OtoPickupPlace;
use App\Models\ProviderProductMapping;
use App\Models\ShippingAddress;
use App\Services\Checkout\BundleDiscount;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Parcels\WhoShipsABasket;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderCurrency;
use App\Services\Shipping\DestinationCountryCode;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The customer's own choice of how a basket is brought, where the shop has opened it.
 *
 * It offers only what a parcel of this basket could really be sent with: one live account that sends, one warehouse that is beyond doubt, weights that are
 * known, a city that is linked, and the carriers of a rule that leaves the choice to the customer. Where one of these is missing nothing is shown and
 * the checkout is as it was. What the customer pays for delivery is the shop's own price and is not touched here; whether OTO answers or not, an order
 * can always be placed.
 */
class OtoCheckout
{
    private const MOST_WAYS = 3;
    private const MOST_POINTS = 6;
    private const DAYS_AHEAD = 7;
    private const SLOTS_ARE_KEPT_MINUTES = 15;
    private const POINTS_ARE_KEPT_HOURS = 12;
    private const A_BASKET_IS_LEFT_AFTER_DAYS = 30;

    public function __construct(
        private readonly OtoAccounts $accounts,
        private readonly OtoClient $client,
        private readonly OtoPlaces $places,
        private readonly OtoPickupPlaces $pickupPlaces,
        private readonly OtoRates $rates,
        private readonly OtoChoice $choice,
        private readonly ProviderCurrency $currency,
        private readonly BundleDiscount $bundles,
        private readonly WhoShipsABasket $whoShips,
    ) {
    }

    /** Whether any account leaves something to the customer. A shop without an account of OTO is asked nothing of its database. */
    public function isOpen(): bool
    {
        return config('fulfillment.enabled') && OtoAccounts::wereEverOpened() && OtoSchema::has('oto_checkout_choices') && $this->openAccounts() !== [];
    }

    public function offersFor(string $cartGroupId, ShippingAddress $address): ?OtoCheckoutOffers
    {
        if (!$this->isOpen()) {
            return null;
        }
        try {
            return $this->workOut($cartGroupId, $address);
        } catch (ProviderUnavailableException) {
            return null;
        }
    }

    /** @return bool whether it was taken; what is not offered to this basket now is not */
    public function choose(string $cartGroupId, ShippingAddress $address, int $optionId, ?string $slotKey): bool
    {
        $offers = $this->offersFor($cartGroupId, $address);
        $offer = $offers?->offer($optionId);
        $slot = $offers?->slot($slotKey);
        if ($offer === null || ($slotKey !== null && $slot === null)) {
            return false;
        }
        $columns = $offer->asColumns();
        OtoCheckoutChoice::updateOrCreate(['cart_group_id' => $cartGroupId], [
            'oto_account_id' => $offers->accountId, 'slot_day' => $slot['day'] ?? null, 'slot_from' => $slot['from'] ?? null, 'slot_to' => $slot['to'] ?? null,
            ...array_intersect_key($columns, array_flip(['delivery_option_id', 'option_name', 'carrier_code', 'service_kind', 'delivery_kind', 'contract', 'promised_on'])),
        ]);

        return true;
    }

    public function leaveToTheShop(string $cartGroupId): void
    {
        if ($this->isOpen()) {
            OtoCheckoutChoice::where('cart_group_id', $cartGroupId)->delete();
        }
    }

    /** The basket became this order. Inside the transaction that writes the order, so the two stand or fall together. */
    public function becameTheOrder(string $cartGroupId, int $orderId): void
    {
        if ($this->isOpen()) {
            OtoCheckoutChoice::where('cart_group_id', $cartGroupId)->update(['cart_group_id' => null, 'order_id' => $orderId]);
        }
    }

    public function ofOrder(int $orderId): ?OtoCheckoutChoice
    {
        return OtoSchema::has('oto_checkout_choices') ? OtoCheckoutChoice::where('order_id', $orderId)->first() : null;
    }

    public function forgetOld(): void
    {
        if (OtoSchema::has('oto_checkout_choices')) {
            OtoCheckoutChoice::whereNull('order_id')->where('updated_at', '<', now()->subDays(self::A_BASKET_IS_LEFT_AFTER_DAYS))->limit(1000)->delete();
        }
    }

    /** @return list<int> */
    private function openAccounts(): array
    {
        return OtoAccount::query()->in(OtoEnvironment::Live)->where('enabled', true)->get()->map($this->accounts->configOf(...))
            ->filter(fn (ProviderConfig $account): bool => !$account->bool('dry_run', true) && $this->accounts->isOpen($account, OtoSwitch::CustomersChoice))
            ->pluck('accountId')->values()->all();
    }

    private function workOut(string $cartGroupId, ShippingAddress $address): ?OtoCheckoutOffers
    {
        $lines = $this->linesOf($cartGroupId);
        $weight = $lines->sum(static fn (Cart $line): int => (int) $line->product->weight_grams * (int) $line->quantity) / 1000;
        if ($lines->isEmpty() || $lines->contains(static fn (Cart $line): bool => (int) $line->product->weight_grams < 1)) {
            return null;
        }
        $market = StorefrontCatalog::countryOfCartGroup($cartGroupId);
        $account = $this->accountOf($lines, $market);
        $country = $account === null ? null : DestinationCountryCode::of($address->country) ?? $account->country;
        $pickup = $account === null ? null : $this->pickupOf($account);
        // Where the owner's rules give the goods to another company, or to nobody, no way of this one is shown.
        if ($account !== null && !$this->whoShips->mayOffer(account: StandingOfAccounts::named($account), cartGroupIds: [$cartGroupId], address: $address)) {
            return null;
        }
        // Across a border a parcel needs facts of customs that a person writes, so its way is not chosen at the checkout.
        if ($pickup === null || ($pickup->country ?? $account->country) !== $country) {
            return null;
        }
        $destination = $this->places->destinationOf($account, $address->toArray(), $country);
        $worth = $this->currency->forMarket($market);
        $value = $worth->fromStored($this->bundles->addTo(lines: $lines)->sum(static fn (Cart $line): float => ((float) $line->price - (float) $line->discount) * (int) $line->quantity));
        if ($destination === null || $value === null) {
            return null;
        }

        $quote = $this->rates->quote(account: $account, parcel: [
            'origin_city' => $pickup->city_word, 'origin_country' => $country, 'pickup_code' => $pickup->code, 'destination_city' => $destination->cityWord, 'destination_country' => $country,
            'weight_kg' => round($weight, 3), 'length_cm' => null, 'width_cm' => null, 'height_cm' => null, 'boxes' => 1, 'cash' => 0.0, 'currency' => $worth->code(),
        ], orderId: null);
        $first = $lines->first();
        $among = $quote === null ? null : $this->choice->among(OtoRates::offersOf($quote), [
            'account_id' => (int) $account->accountId, 'shop_id' => $first->seller_is === 'seller' ? (int) $first->seller_id : null, 'market' => $market ?? ($account->country ?: null),
            'pickup_code' => $pickup->code, 'destination_country' => $country, 'category_ids' => $lines->flatMap(static fn (Cart $line): array => UnitsOfAnOrder::categoriesOf($line->product->getAttributes()))->unique()->values()->all(),
            'cash' => 0.0, 'value' => $value, 'currency' => $worth->code(),
        ]);
        if ($among === null || $among['rule']?->rank_by !== OtoChoiceRule::CUSTOMER) {
            return null;
        }

        return $this->shown($cartGroupId, $account, $among['allowed'], $destination);
    }

    /** @param list<OtoOffer> $allowed */
    private function shown(string $cartGroupId, ProviderConfig $account, array $allowed, OtoDestination $destination): ?OtoCheckoutOffers
    {
        $collects = $this->accounts->isOpen($account, OtoSwitch::CustomersPickup);
        $offers = array_slice(array_values(array_filter($allowed, static fn (OtoOffer $offer): bool => $collects || !$offer->isCollectedByTheCustomer())), 0, self::MOST_WAYS);
        if ($offers === []) {
            return null;
        }
        $kept = OtoCheckoutChoice::where('cart_group_id', $cartGroupId)->where('oto_account_id', $account->accountId)->first();

        return new OtoCheckoutOffers(
            accountId: (int) $account->accountId,
            offers: $offers,
            slots: $this->accounts->isOpen($account, OtoSwitch::CustomersTime) ? $this->slotsOf($account) : [],
            points: $this->pointsOf($account, $offers, $destination),
            chosenOption: $kept?->among($offers)?->optionId,
            chosenSlot: $kept?->slot(),
        );
    }

    /** @return Collection<int, Cart> what of the basket this shop sends itself: no download, and nothing another carrier brings out of its own store */
    private function linesOf(string $cartGroupId): Collection
    {
        $lines = Cart::with('product')->where('cart_group_id', $cartGroupId)->where('is_checked', 1)->where('product_type', 'physical')->get()->filter(static fn (Cart $line): bool => $line->product !== null);
        $elsewhere = ProviderProductMapping::query()->approved()->where('provider', '!=', OtoAccounts::CODE)->whereIn('product_id', $lines->pluck('product_id'))->pluck('product_id')->all();

        return $lines->whereNotIn('product_id', $elsewhere)->values();
    }

    /** @param Collection<int, Cart> $lines */
    private function accountOf(Collection $lines, ?string $market): ?ProviderConfig
    {
        $companies = $lines->map(static fn (Cart $line): mixed => StorefrontCatalog::sellingScopeOf($line->product)[StorefrontCatalog::ENTITY_COLUMN] ?? null)->unique();
        $chosen = $this->accounts->chooseFor(facts: [
            OtoAccountBinding::MARKET => $market,
            OtoAccountBinding::COMPANY => $companies->count() === 1 ? $companies->first() : null,
        ], environment: OtoEnvironment::Live);

        return $chosen !== null && in_array($chosen->id, $this->openAccounts(), true) ? $this->accounts->configOf($chosen) : null;
    }

    /** The only warehouse the account sends from. Where there are several nobody knows yet which one this order leaves from, and none is taken for it. */
    private function pickupOf(ProviderConfig $account): ?OtoPickupPlace
    {
        $usable = $this->pickupPlaces->usable((int) $account->accountId);

        return $usable->count() === 1 ? $usable->first() : null;
    }

    /**
     * The hours OTO lists (docs.tryoto.com, Available Time Slots, read 2027-01-01): days as 05/11/2020 and hours as 9:30AM-11:30AM. In whose time they are is not
     * written there; they are shown and sent back as they came. OTO calls them preferred, and so does the page.
     *
     * @return list<array{day: string, from: string, to: string}>
     */
    private function slotsOf(ProviderConfig $account): array
    {
        $listed = $this->kept("oto:slots:{$account->accountId}", now()->addMinutes(self::SLOTS_ARE_KEPT_MINUTES), $account, OtoOperation::Timeslots, ['serviceType' => 'courier'], 'availableSlots');
        $slots = [];
        foreach ($listed as $row) {
            $written = (string) ($row['day'] ?? '');
            if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $written) !== 1) {
                continue;
            }
            $day = Carbon::createFromFormat('!d/m/Y', $written);
            if (!$day->between(today()->addDay(), today()->addDays(self::DAYS_AHEAD))) {
                continue;
            }
            foreach ((array) ($row['times'] ?? []) as $time) {
                if (is_string($time) && preg_match('/^(\d{1,2}(?::\d{2})?[AP]M)-(\d{1,2}(?::\d{2})?[AP]M)$/i', str_replace(' ', '', $time), $hours) === 1) {
                    $slots[] = ['day' => $day->format('Y-m-d'), 'from' => strtolower($hours[1]), 'to' => strtolower($hours[2])];
                }
            }
        }

        return $slots;
    }

    /**
     * Where a parcel that is not brought to the door can lie. OTO lists these places (Check DC Branch List, read 2027-01-01) but documents no field for the one a
     * customer would like, neither in Create Order nor in Create Shipment. So they are shown, and which one it is the carrier says.
     *
     * @param list<OtoOffer> $offers
     * @return array<int, list<array{name: string, address: string, hours: string, cash: bool}>>
     */
    private function pointsOf(ProviderConfig $account, array $offers, OtoDestination $destination): array
    {
        $points = [];
        foreach ($offers as $offer) {
            if (!$offer->isCollectedByTheCustomer()) {
                continue;
            }
            $listed = $this->kept(
                'oto:points:' . sha1(implode('|', [$account->accountId, $offer->carrier, $destination->country, $destination->cityWord])),
                now()->addHours(self::POINTS_ARE_KEPT_HOURS),
                $account,
                OtoOperation::CarrierBranches,
                ['deliveryCompanyName' => $offer->carrier, 'countryCode' => $destination->country, 'city' => $destination->cityWord],
                'pickupPoints',
            );
            $word = static fn (array $row, string $key): string => is_scalar($row[$key] ?? null) ? mb_substr(trim((string) $row[$key]), 0, 191) : '';
            $points[$offer->optionId] = array_map(
                static fn (array $row): array => ['name' => $word($row, 'dcBranchName'), 'address' => $word($row, 'address'), 'hours' => $word($row, 'workingHours'), 'cash' => ($row['codSupported'] ?? null) === true],
                array_slice(array_values(array_filter($listed, static fn (array $row): bool => $word($row, 'dcBranchName') !== '')), 0, self::MOST_POINTS),
            );
        }

        return $points;
    }

    /** A list that was answered is kept for a while; one that was not is asked for again. @param array<string, mixed> $with @return list<array<string, mixed>> */
    private function kept(string $key, Carbon $until, ProviderConfig $account, OtoOperation $operation, array $with, string $rows): array
    {
        $kept = Cache::get($key);
        if (is_array($kept)) {
            return $kept;
        }
        try {
            $answer = $this->client->ask($account->account(), $operation, $with);
        } catch (ProviderUnavailableException) {
            return [];
        }
        if (!$answer->ok()) {
            return [];
        }
        $listed = $answer->rows($rows);
        Cache::put($key, $listed, $until);

        return $listed;
    }
}
