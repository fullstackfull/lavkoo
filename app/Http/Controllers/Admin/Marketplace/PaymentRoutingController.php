<?php

namespace App\Http\Controllers\Admin\Marketplace;

use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeMarketplaceToStaffCountries;
use App\Models\PaymentRoutingRule;
use App\Rules\NoFinerThanItsCurrency;
use App\Services\Marketplace\PaymentRoutingService;
use App\Services\Marketplace\RoutingLimitCurrency;
use App\Services\Marketplace\ThreadsOfPayment;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontResolver;
use App\Services\AuditLogger;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Admin payment orchestration (Phase 3, Stage E). Manage gateway routing rules and preview the
 * gateways an order resolves to. The resolver is non-breaking — with no rule the gateway list is
 * returned unchanged.
 */
class PaymentRoutingController extends BaseController
{
    public function __construct(
        private readonly PaymentRoutingService $routing,
        private readonly AuditLogger $audit,
        private readonly StaffCountryScope $scope,
        private readonly RoutingLimitCurrency $limitCurrency,
        private readonly ThreadsOfPayment $threads,
    ) {
        // Which SHOP a routing rule governs is a column of the rule's own, so a restricted employee is judged by that market and not
        // through any product (GCC-14c; D2-06). Registered here rather than on the route group, as the other eleven screens of this slice
        // register it, so it runs after the sign-in check and the module permission.
        $this->middleware(ScopeMarketplaceToStaffCountries::class);
    }

    public function index(Request|null $request, ?string $type = null): View
    {
        $rules = $this->routing->rules();
        $gateways = $this->gatewayCodes();

        // Optional resolution preview.
        $preview = null;
        if ($request?->filled('amount') || $request?->filled('country')) {
            $preview = [
                'input' => $request->only('amount', 'country'),
                'result' => $this->routing->resolve($gateways, (float) $request->input('amount', 0), $request->input('country')),
            ];
        }

        return view('admin-views.marketplace.payment-routing', [
            'rules' => $rules,
            'limitCurrencies' => $rules->mapWithKeys(fn (PaymentRoutingRule $rule): array => [$rule->id => $this->limitCurrency->of(rule: $rule)]),
            'gateways' => $gateways,
            'preview' => $preview,
            'markets' => $this->threads->seenBy(admin: auth('admin')->user(), gateways: $gateways, rules: $rules),
            // The markets a rule may be bound to, from the platform's own list rather than typed: the
            // destination is free text because it comes from an address book, the storefront is not.
            // Empty while the storefront column has not been added, which hides the field entirely.
            //
            // Narrowed to the employee's own markets, so the form never offers one whose rule the guard
            // would then refuse: an option that answers 404 teaches the operator nothing about why.
            'storefronts' => $this->storefrontIsRecorded() ? $this->scope->narrow(StorefrontResolver::fromConfig()->configuredCountries()) : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $rule = PaymentRoutingRule::create($this->validated($request) + ['created_by' => auth('admin')->id()]);
        $this->audit->record(action: 'payment.routing_rule_created', subject: ['type' => 'payment_routing_rule', 'id' => $rule->id], after: ['gateway' => $rule->gateway_code, 'action' => $rule->action]);
        ToastMagic::success(translate('routing_rule_created'));

        return back();
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        PaymentRoutingRule::findOrFail($id)->update($this->validated($request));
        ToastMagic::success(translate('routing_rule_updated'));

        return back();
    }

    public function destroy(int $id): RedirectResponse
    {
        PaymentRoutingRule::findOrFail($id)->delete();
        ToastMagic::success(translate('routing_rule_deleted'));

        return back();
    }

    private function validated(Request $request): array
    {
        $storefront = $request->input('storefront');
        $typedIn = $this->limitCurrency->typedFor(storefront: is_string($storefront) ? $storefront : null);
        $limit = ['nullable', 'bail', 'numeric', 'min:0', new NoFinerThanItsCurrency(currencyCode: $typedIn)];

        $v = $request->validate([
            'name' => 'required|string|max:191',
            'gateway_code' => 'required|string|max:60',
            'action' => 'required|in:hide,prefer',
            'min_amount' => $limit,
            'max_amount' => $limit,
            'country' => 'nullable|string|max:120',
            // One of the platform's own markets, never free text: this is which SHOP the rule governs,
            // and the shops are a list the platform holds. `country` above is the destination an address
            // book wrote, which is why that one stays free text and is resolved to ISO when compared.
            'storefront' => ['nullable', Rule::in(StorefrontResolver::fromConfig()->configuredCountries())],
            'priority' => 'nullable|integer|min:0',
            'status' => 'nullable|in:active,inactive',
        ]);

        $fields = [
            'name' => $v['name'],
            'gateway_code' => $v['gateway_code'],
            'action' => $v['action'],
            'min_amount' => ($v['min_amount'] ?? '') === '' ? null : $v['min_amount'],
            'max_amount' => ($v['max_amount'] ?? '') === '' ? null : $v['max_amount'],
            'country' => ($v['country'] ?? '') === '' ? null : $v['country'],
            'priority' => $v['priority'] ?? 10,
            'status' => $v['status'] ?? 'active',
        ];

        // Named only where the column is there. The table itself may come from the installed SQL dump
        // rather than from the guarded create migration, so the column cannot be assumed -- and an insert
        // naming a column that does not exist is the whole screen failing, not one field being ignored.
        // And only where the form carried it: a shop of one country is not asked, and what a rule says of its market is kept.
        if ($this->storefrontIsRecorded() && $request->has('storefront')) {
            $fields['storefront'] = ($v['storefront'] ?? '') === '' ? null : $v['storefront'];
        }

        // Written down when the limits are typed, so that a shop whose currency changes later does not change what they meant (d:614).
        if ($this->isRecorded(column: 'currency_code')) {
            $fields['currency_code'] = $typedIn === '' ? null : $typedIn;
        }

        return $fields;
    }

    /** Whether a rule can say which storefront it governs yet (D2-06); false until the column's migration has run. */
    private function storefrontIsRecorded(): bool
    {
        return $this->isRecorded(column: 'storefront');
    }

    private function isRecorded(string $column): bool
    {
        return Schema::hasTable('payment_routing_rules') && Schema::hasColumn('payment_routing_rules', $column);
    }

    /** The payment gateway codes the platform knows about (from addon_settings). */
    private function gatewayCodes(): array
    {
        if (!Schema::hasTable('addon_settings')) {
            return [];
        }

        return DB::table('addon_settings')->where('settings_type', 'payment_config')
            ->orderBy('key_name')->pluck('key_name')->all();
    }
}
