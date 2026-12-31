<?php

namespace App\Http\Controllers\Admin\Marketplace;

use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeMarketplaceToStaffCountries;
use App\Models\CommissionRule;
use App\Services\Marketplace\CategoriesUpwards;
use App\Services\Marketplace\CommissionEngine;
use App\Services\Marketplace\CommissionRulesInTheirOrder;
use App\Services\Marketplace\WhatARuleIsFor;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Admin commission rules (Phase 3, Stage B).
 *
 * The commission engine already resolves the winning rule by scope (product > vendor > category >
 * global) and priority and snapshots it per order line — but nothing wrote the `commission_rules`
 * table, so only the legacy flat-percentage fallback ever fired. This is the missing writer: define,
 * edit, activate and remove rules the engine reads. Non-breaking — with no active rule the engine keeps
 * using the legacy percentage exactly as before.
 */
class CommissionRuleController extends BaseController
{
    public function __construct(private readonly CommissionEngine $engine)
    {
        // Slice 5 of the staff country scopes (GCC-14c): only a rule that names a PRODUCT belongs to a market, so a restricted employee
        // lists their own countries' product rules and writes nothing else -- a global, category or vendor rule changes what the sellers
        // of every market are charged. Inert while the switch is off.
        $this->middleware(ScopeMarketplaceToStaffCountries::class);
    }

    public function index(Request|null $request, ?string $type = null): View
    {
        $rules = Schema::hasTable('commission_rules')
            ? CommissionRule::orderByDesc('priority')->orderByDesc('id')->get()
            : collect();

        // Optional resolution preview: what rule wins, and what commission it charges, for a sample line.
        $preview = null;
        if ($request?->filled('preview_amount')) {
            $line = CommissionRulesInTheirOrder::lineOf(asked: [
                'product_id' => $request->integer('preview_product_id') ?: null,
                'seller_id' => $request->integer('preview_seller_id') ?: null,
                'category_id' => $request->integer('preview_category_id') ?: null,
            ]);
            $preview = [
                'input' => $request->only('preview_amount', 'preview_product_id', 'preview_seller_id', 'preview_category_id'),
                'result' => $this->engine->calculate($line, (float) $request->input('preview_amount', 0)),
            ];
        }

        return view('admin-views.marketplace.commission-rules', [
            'rules' => $rules,
            ...CommissionRulesInTheirOrder::of(rules: $rules),
            'scopeTypes' => [CommissionEngine::SCOPE_GLOBAL, CommissionEngine::SCOPE_CATEGORY, CommissionEngine::SCOPE_VENDOR, CommissionEngine::SCOPE_PRODUCT],
            'rateTypes' => [CommissionEngine::RATE_PERCENTAGE, CommissionEngine::RATE_FIXED, CommissionEngine::RATE_PERCENTAGE_PLUS_FIXED],
            'preview' => $preview,
            'reachesBeneath' => CategoriesUpwards::areAsked(),
            'known' => fn (string $scope, mixed $id): ?array => is_scalar($id) ? WhatARuleIsFor::one(scope: $scope, id: $id) : null,
        ]);
    }

    public function find(Request $request): JsonResponse
    {
        $words = $request->query('q');
        $scope = $request->query('of');

        return response()->json(['goods' => is_string($words) && is_string($scope) ? WhatARuleIsFor::meantBy(scope: $scope, words: mb_substr($words, 0, 100)) : []]);
    }

    public function store(Request $request): RedirectResponse
    {
        CommissionRule::create($this->validated($request) + ['created_by' => auth('admin')->id()]);
        ToastMagic::success(translate('commission_rule_created'));

        return back();
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        CommissionRule::findOrFail($id)->update($this->validated($request));
        ToastMagic::success(translate('commission_rule_updated'));

        return back();
    }

    public function toggle(Request $request, int $id): RedirectResponse
    {
        $rule = CommissionRule::findOrFail($id);
        $rule->update(['is_active' => $request->boolean('is_active')]);
        ToastMagic::success($rule->is_active ? translate('commission_rule_activated') : translate('commission_rule_deactivated'));

        return back();
    }

    public function destroy(int $id): RedirectResponse
    {
        CommissionRule::findOrFail($id)->delete();
        ToastMagic::success(translate('commission_rule_deleted'));

        return back();
    }

    private function validated(Request $request): array
    {
        // The form has a field for each thing a rule can be about, and only the one of the chosen kind counts.
        $chosen = $request->input('scope.' . (is_string($request->input('scope_type')) ? $request->input('scope_type') : ''));
        if ($chosen !== null) {
            $request->merge(['scope_id' => $chosen]);
        }

        $v = $request->validate([
            'label' => 'nullable|string|max:191',
            'scope_type' => 'required|in:global,category,vendor,product',
            'scope_id' => ['nullable', 'integer', 'min:1', 'required_unless:scope_type,global', function (string $field, mixed $id, Closure $fail) use ($request): void {
                $scope = $request->input('scope_type');
                if (in_array($scope, [CommissionEngine::SCOPE_PRODUCT, CommissionEngine::SCOPE_VENDOR, CommissionEngine::SCOPE_CATEGORY], true) && !WhatARuleIsFor::exists(scope: $scope, id: $id)) {
                    $fail(translate('choose_what_the_rule_is_for_from_the_list'));
                }
            }],
            'rate_type' => 'required|in:percentage,fixed,percentage_plus_fixed',
            'percentage' => 'nullable|numeric|min:0|max:100',
            'fixed_amount' => 'nullable|numeric|min:0',
            'min_amount' => 'nullable|numeric|min:0',
            'max_amount' => 'nullable|numeric|min:0',
            'priority' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
        ]);

        $blank = fn ($k) => ($v[$k] ?? '') === '' || !isset($v[$k]);

        return [
            'label' => $v['label'] ?? null,
            'scope_type' => $v['scope_type'],
            'scope_id' => $v['scope_type'] === 'global' ? null : ($v['scope_id'] ?? null),
            'rate_type' => $v['rate_type'],
            'percentage' => $blank('percentage') ? 0 : $v['percentage'],
            'fixed_amount' => $blank('fixed_amount') ? 0 : $v['fixed_amount'],
            'min_amount' => $blank('min_amount') ? 0 : $v['min_amount'],
            'max_amount' => $blank('max_amount') ? 0 : $v['max_amount'],
            'priority' => $v['priority'] ?? 10,
            'is_active' => (int) ($request->boolean('is_active')),
            'starts_at' => $blank('starts_at') ? null : $v['starts_at'],
            'ends_at' => $blank('ends_at') ? null : $v['ends_at'],
        ];
    }
}
