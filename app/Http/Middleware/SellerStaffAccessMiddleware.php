<?php

namespace App\Http\Middleware;

use App\Models\SellerStaff;
use App\Services\Identity\PasswordBehindASession;
use App\Services\Marketplace\SellerDevices;
use App\Services\Marketplace\SellerPermissionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Enforces a seller staff member's permissions across the vendor panel (Phase 3, Stage A).
 *
 * Runs after the `seller` guard on the vendor route group. A **real seller** (no `seller_staff_id` in
 * session) passes straight through — this middleware never changes owner behavior. A **staff** session
 * is one where the owner signed in through the staff login, which logs the staff in as their parent
 * seller (so all existing `auth('seller')` scoping keeps working) and stamps `seller_staff_id`.
 *
 * For a staff request the required permission is derived from the vendor URL, and `staffCan()` decides.
 * The map is **deny-by-default**: a navigation/self area is allowed to any active staff, a core domain
 * requires its catalog permission, and anything unmapped is refused (403) — so a gap fails closed, never
 * open. Read (GET) needs the `.view` permission where a domain has one; writes need `.manage`.
 */
class SellerStaffAccessMiddleware
{
    private const ALLOW = '__allow__';
    private const DENY = '__deny__';

    /** GET routes of the vendor panel that change something: the map asks for the write permission of their domain, as it does for a POST. */
    private const STATE_CHANGING_GET_ROUTES = [
        'vendor.orders.add-delivery-man', 'vendor.products.delete-image', 'vendor.reviews.update-status', 'vendor.coupon.update-status',
    ];

    public function __construct(
        private readonly SellerPermissionService $permissions,
        private readonly SellerDevices $devices,
        private readonly PasswordBehindASession $passwords,
    ) {
    }

    public function handle(Request $request, Closure $next): mixed
    {
        $staffId = session('seller_staff_id');
        if (!$staffId) {
            return $next($request);   // a real seller (owner) — untouched
        }

        // Stale / tampered session: the staff row must still exist, be active, and belong to the seller
        // currently signed in, and their password must be the one the session was opened under. Otherwise drop the staff context and send them back to the staff login.
        $staff = SellerStaff::find($staffId);
        if (!$staff || $staff->status !== SellerStaff::STATUS_ACTIVE || (int) $staff->seller_id !== (int) auth('seller')->id() || !$this->passwords->isStillGoodForStaff(staff: $staff)) {
            session()->forget('seller_staff_id');
            Auth::guard('seller')->logout();

            return redirect()->route('vendor.staff-auth.login');
        }

        abort_unless($this->lets(staffId: $staffId, request: $request), 403, translate('you_do_not_have_permission_for_this_action'));

        return $next($request);
    }

    /** What this map answers for one address; {@see \App\Services\Marketplace\OpenDoors} asks it too, before a door is drawn. */
    public function lets(int|string $staffId, Request $request): bool
    {
        $required = $this->requiredPermission($request);

        return $required === self::ALLOW || ($required !== self::DENY && $this->permissions->staffCan($staffId, $required));
    }

    /**
     * The permission a vendor URL requires of a staff member: ALLOW (navigation/self), a catalog key, or
     * DENY (unmapped → refused).
     */
    private function requiredPermission(Request $request): string
    {
        // Money movement first — withdrawals, payout requests, and bank/withdraw-method details — needs
        // the finance permission regardless of the segment it otherwise falls under. Without this these
        // paths (e.g. dashboard/withdraw-request, shop/payment-information, business-settings/payouts)
        // would inherit their segment's ALLOW / shop_settings mapping and let a staffer with no finance
        // rights move funds or redirect payouts. It reads the route's own address, never the request's path: a value the client puts
        // in a parameter ({id}, {status}) that the handler ignores must not decide which rule applies.
        if ($this->isMoneyMovementPath($request->route()->uri())) {
            return 'payouts.request';
        }

        // The part after /vendor/, taken from the ROUTE's own address rather than from the path the client typed -- for the reason the
        // money rule above gives in its own comment. No route of this tree has a parameter where the area goes (which
        // VendorStaffAreaComesFromTheRouteTest pins), so this changes no answer today; it stops a route added later with a parameter
        // there from letting a client name a mapped area, as `/vendor/dashboard/...` would have named the dashboard.
        $area = $this->routeSegment(request: $request, position: 2);
        $isWrite = (!$request->isMethod('get') && !$request->isMethod('head')) || in_array($request->route()->getName(), self::STATE_CHANGING_GET_ROUTES, true);

        return match ($area) {
            // Navigation, self-service and read-only cockpit — any active staff member.
            'auth', 'staff-auth', 'dashboard', 'notification', 'messages', 'v2', 'seller-center',
            // The long lists this very person asked for; each is asked for its own right again before it is handed out.
            'long-sheets'
                => self::ALLOW,

            // The signed-in seller's web push token. A staff member signs in as the owner, so their browser's token would replace the
            // owner's (one column of the seller's row) and redirect the shop's order and chat alerts to it: saving it is the owner's alone,
            // until each person of the shop has devices of their own and a browser is written on a row that is nobody else's.
            'system' => $this->devices->isOn() ? self::ALLOW : self::DENY,

            // The owner's profile and the shop's page. Reading them is how a staff member sees which shop they work for. Changing the
            // account itself (password, name, phone, photo) is refused to every staff member, whatever their role: a role that could
            // change the owner's password could take the shop, so no permission grants it, exactly as the seller app's `seller_owner`
            // gate. Changing the shop (details, vacation, temporary close, order settings) takes shop_settings.manage, as its
            // `seller_can` gate does. The profile index is the bank information card (holder, bank, branch, account number), so it asks for
            // payouts.request, as the bank information page beside it does.
            'profile' => $isWrite ? self::DENY : ($this->routeSegment(request: $request, position: 3) === 'index' ? 'payouts.request' : self::ALLOW),
            'shop' => $isWrite ? 'shop_settings.manage' : self::ALLOW,

            // The Seller Center's own screens. They sit on the same `/vendor` prefix as the classic
            // panel, so this map decides whether a staff member reaches them at all — and being
            // deny-by-default, every segment absent from here was a staff member locked out of the
            // whole redesign.
            //
            // The cockpit is allowed to any active staff for the same reason the dashboard is: it
            // shows them what is already theirs to see. Each screen behind it still declares its own
            // `seller_can:` gate on the route, which is the real enforcement — this is the coarse
            // pre-filter, not the decision.
            'overview', 'control-tower', 'issues', 'opportunities', 'search', 'help', 'preferences', 'foundation'
                => self::ALLOW,

            // Stock is catalogue work, and the routes gate it as products.view / products.manage.
            'inventory' => $isWrite ? 'products.manage' : 'products.view',

            // Reading a rule and the record of what it did is catalogue history; writing one changes
            // the catalogue. The same split the routes declare.
            'automation' => $isWrite ? 'products.manage' : 'products.view',

            // The brands a shop sells under, what its goods may cost and what was changed of many goods at once.
            'brands', 'pricing', 'bulk-jobs' => $isWrite ? 'products.manage' : 'products.view',

            // What the groups of businesses pay for the goods of the shop.
            'wholesale' => $isWrite ? 'products.manage' : 'products.view',

            // Catalogue.
            'products', 'product' => $isWrite ? 'products.manage' : 'products.view',

            // The AI helpers of the auction product form: an auction product is a product of the shop. Nothing else under /vendor/auction is mapped, so it stays refused.
            'auction' => $this->routeSegment(request: $request, position: 3) === 'product' ? ($isWrite ? 'products.manage' : 'products.view') : self::DENY,

            // Orders and everything that acts on an order.
            'orders', 'get-order-data', 'returns' => $isWrite ? 'orders.manage' : 'orders.view',
            'pos', 'refund' => 'orders.manage',
            'customer' => 'orders.view',

            // Promotions.
            'coupon', 'clearance-sale', 'platform-offers' => 'promotions.manage',

            // Reviews.
            'reviews' => 'reviews.view',

            // Money. `analytics` is the shop's own numbers — the same screen the API already serves
            // this staff member under finance.view. It was absent from this map, so deny-by-default
            // 403'd every staff member on the web page while their token reached the identical data.
            'transaction', 'report', 'analytics', 'finance' => 'finance.view',

            // Delivery team is an order-fulfilment concern.
            'delivery-man' => 'orders.manage',

            // The shop's own history. Same permission as the team screens it sits beside, and the
            // route declares it too — this is the coarse pre-filter, not the decision.
            'audit' => 'staff.manage',

            // Settings — the staff area itself needs staff.manage; the rest needs shop settings.
            'business-settings' => $this->routeSegment(request: $request, position: 3) === 'staff' ? 'staff.manage' : 'shop_settings.manage',

            // Anything not explicitly mapped is refused for staff.
            default => self::DENY,
        };
    }

    /**
     * One segment of the ROUTE's address, counted as `$request->segment()` counts: `vendor/products/edit/{id}` answers `products` at
     * position 2. Null where the route has no such segment, which the map refuses by default, exactly as a missing path segment did.
     *
     * The route's address is also the one thing a rewrite cannot move: `ServeStorefrontPathPrefix` takes a market's segment off the path
     * before routing, so the path and the route can differ in how many segments precede the area.
     */
    private function routeSegment(Request $request, int $position): ?string
    {
        $segments = explode('/', trim($request->route()->uri(), '/'));

        return $segments[$position - 1] ?? null;
    }

    /**
     * Whether the path moves money or manages the details funds are paid to — withdrawals, payout
     * requests, and withdraw-method/bank information — wherever it lives in the vendor URL tree.
     */
    private function isMoneyMovementPath(string $path): bool
    {
        foreach (['withdraw', 'payout', 'payment-information', 'bank-info', 'money-withdraw'] as $needle) {
            if (str_contains($path, $needle)) {
                return true;
            }
        }

        return false;
    }
}
