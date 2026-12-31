<?php

namespace App\Http\Controllers\RestAPI\v3\seller\auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureOutsideSellersAreOn;
use App\Http\Middleware\SellerApiAuthMiddleware;
use App\Models\Product;
use App\Models\Seller;
use App\Models\SellerWallet;
use App\Models\Shop;
use App\Services\Marketplace\OutsideSellers;
use App\Services\Marketplace\WorkLeftOfASeller;
use App\Services\Marketplace\SellerTeamService;
use App\Services\Profiles\Members\MemberDoor;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Models\SellerStaff;
use App\Services\Identity\SignInOfAnApp;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class LoginController extends Controller
{
    public function __construct(private readonly SignInOfAnApp $signIns, private readonly MemberDoor $members, private readonly WorkLeftOfASeller $workLeft)
    {
    }

    /**
     * Issue an API token to a staff member, or null when these are not valid staff credentials.
     *
     * Refuses an inactive member, and one whose employer is not approved: a staff account is only
     * ever a way into someone else's shop, so it cannot outlive that shop's standing.
     */
    private function staffToken(string $email, string $password): ?string
    {
        if (!Schema::hasTable('seller_staff')) {
            return null;
        }

        // Staff emails are unique per shop, not per platform, so the same address may legitimately
        // belong to two employers. Taking the first row locked one of them out of the app while the
        // panel signed them in fine — and if both used the same password, minted a token on the
        // wrong shop's row. Every candidate is checked, exactly as the vendor panel does it.
        $candidates = SellerStaff::where(['email' => $email, 'status' => SellerStaff::STATUS_ACTIVE])->get();

        $staff = $candidates->first(
            fn (SellerStaff $candidate) => $candidate->password
                && Hash::check($password, $candidate->password)
                && Seller::approved()->whereKey($candidate->seller_id)->exists(),
        );

        if (!$staff) {
            return null;
        }

        $staff->forceFill(['last_login_at' => now()])->save();

        return $this->signIns->begin(person: $staff);
    }

    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required',
            'password' => 'required|min:6'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $data = [
            'email' => $request['email'],
            'password' => $request['password']
        ];

        $seller = Seller::where(['email' => $request['email']])->first();

        // Whoever looks after a page and sells nothing holds a row among the sellers. An app that has a place for them is given a token that opens
        // their page alone, and every other app the refusal it always had.
        if ($seller?->status === Seller::MEMBER && $request->boolean(MemberDoor::AN_APP_THAT_KNOWS_MEMBERS)) {
            $token = $this->members->signInAnApp(email: (string) $request['email'], password: (string) $request['password']);

            return $token === null ? self::refused() : response()->json(['token' => $token, 'signed_in_as' => MemberDoor::SIGNED_IN_AS]);
        }

        // Only an app that knows members comes this far while the shop sells alone, and a seller where the owner lets them finish. A seller hears why once the
        // password was right.
        if (OutsideSellers::areOff() && !($seller !== null && WorkLeftOfASeller::mayBeFinished() && $this->workLeft->isLeftTo($seller))) {
            return $seller?->status !== Seller::MEMBER && auth('seller')->validate($data) ? EnsureOutsideSellersAreOn::refusal() : self::refused();
        }

        // A staff member signs in with their own credentials and gets a token of their own. Before
        // this, `seller_staff` credentials worked only on the web panel, so a warehouse or finance
        // employee had no way into the app but to be handed the owner's token — which carries owner
        // rights. Tried after the seller lookup, so an owner's own address is never shadowed.
        if (!$seller) {
            $staffToken = $this->staffToken(email: $request['email'], password: $request['password']);

            if ($staffToken !== null) {
                return response()->json(['token' => $staffToken], 200);
            }
        }

        // Which account state the caller is told about is decided after the password, not before it. The `pending` branch below used to
        // stand in front of any credential check, so the review sentence and `loginStatus: pending` came back for whatever password was
        // sent: typing an address was enough to learn that it belongs to a seller who is waiting for approval, and to tell that apart
        // from an address nobody holds. The app reads `loginStatus` to route to its waiting screen, so the sentence is kept for a caller
        // who HAS proved who they are; everyone else gets the one generic refusal. `validate()` rather than `attempt()`, because a seller
        // who is not approved must not end up signed in on the guard.
        if (isset($seller) && $seller['status'] == 'approved' && auth('seller')->attempt($data)) {
            $token = $this->signIns->begin(person: $seller);
            if (SellerWallet::where('seller_id', $seller['id'])->first() == false) {
                DB::table('seller_wallets')->insert([
                    'seller_id' => $seller['id'],
                    'withdrawn' => 0,
                    'commission_given' => 0,
                    'total_earning' => 0,
                    'pending_withdraw' => 0,
                    'delivery_charge_earned' => 0,
                    'collected_cash' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $this->startTheSetupGuide(seller: $seller);

            return response()->json(['token' => $token], 200);
        } elseif (isset($seller) && $seller['status'] == 'pending' && auth('seller')->validate($data)) {
            $errors = [];
            $errors[] = ['code' => 'auth-001', 'message' => translate('your_account_is_in_review_process').'. '.translate('please-wait_for_admin_approval')];
            return response()->json([
                'errors' => $errors,
                'loginStatus' => 'pending'
            ], 401);
        } else {
            return self::refused();
        }
    }

    /** One answer for a wrong address, a wrong password and an account that may not come in. */
    private static function refused(): JsonResponse
    {
        return response()->json(['errors' => [['code' => 'auth-001', 'message' => translate('invalid_credential')]], 'loginStatus' => 'unauthorized'], 401);
    }

    /**
     * The guide the app walks a new seller through, written once, on the sign-in that hands out their first token.
     *
     * It used to be written before any credential was checked, for any address that matched a seller row, so an unauthenticated caller
     * could create the row for a seller who has never signed in. It records nothing a caller needs before they hold a token.
     */
    private function startTheSetupGuide(Seller $seller): void
    {
        if (!isset($seller->shop) || !empty($seller->shop->setup_guide_app)) {
            return;
        }

        Shop::where(['seller_id' => $seller['id']])->update([
            'setup_guide_app' => json_encode([
                'shop_setup' => 0,
                'add_new_product' => Product::where(['added_by' => 'seller', 'user_id' => $seller['id']])->count() > 0 ? 1 : 0,
                'order_setup' => 0,
                'withdraw_setup' => 0,
                'payment_information' => 0,
            ]),
        ]);
    }

    /**
     * End the session this request is holding (K-12).
     *
     * A session on this API is nothing but the bearer token the row carries, so signing out has to
     * take the token away on the SERVER: an app that forgets its own copy and nothing else leaves a
     * live credential behind on a phone that has been sold, lent or stolen, and the token has no
     * expiry to save it. The same controller mints it at login, which is why it is revoked here.
     *
     * The answer says nothing a client has to understand in words, deliberately: an app signs out
     * by clearing its own store whatever the server says, and a message it would never show is a
     * phrase in seven language files that nothing reads.
     *
     * Nothing else about the account changes. Replaying this request with the same token is answered
     * 401 by {@see \App\Http\Middleware\SellerApiAuthMiddleware}, because the token no longer
     * resolves to anybody -- which is the property being asked for, seen from the outside.
     */
    public function logout(Request $request, SellerTeamService $team): JsonResponse
    {
        $team->signOut(principal: $request->attributes->get(SellerApiAuthMiddleware::PRINCIPAL));

        return response()->json(['signed_out' => true], 200);
    }
}
