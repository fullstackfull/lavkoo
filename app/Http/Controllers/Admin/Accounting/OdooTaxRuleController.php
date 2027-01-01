<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Enums\Odoo\OdooDomain;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OdooTaxRuleRequest;
use App\Models\LegalEntity;
use App\Models\OdooTaxDecision;
use App\Models\OdooTaxRule;
use App\Models\OdooTaxTie;
use App\Models\Scopes\StaffCountryCompanyRowScope;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Taxes\TaxCompanies;
use App\Services\Odoo\Taxes\TaxFile;
use App\Services\Odoo\Taxes\TaxWords;
use App\Services\Odoo\Taxes\Ties\KindsWithoutALine;
use App\Services\Odoo\Taxes\Ties\OdooTaxBook;
use App\Services\Staff\StaffCompanyScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** One tax rule: written while it is proposed, proved and approved by a person, switched on, ended, and followed by its next version. */
class OdooTaxRuleController extends Controller
{
    public function __construct(private readonly TaxFile $file, private readonly TaxCompanies $companies, private readonly StaffCompanyScope $scope)
    {
    }

    public function show(int $rule, KindsWithoutALine $kinds): View
    {
        $rule = $this->rule($rule);
        $scopes = $this->scopesOf($rule);
        $kind = KindsWithoutALine::kind(direction: $rule->direction, treatment: $rule->treatment);

        return view('admin-views.accounting.odoo.taxes.rule', [
            'rule' => $rule,
            'entity' => LegalEntity::query()->findOrFail($rule->legal_entity_id),
            'missing' => $this->file->whatIsMissing($rule),
            'decided' => OdooTaxDecision::query()->where('rule_id', $rule->id)->count(),
            'versions' => OdooTaxRule::query()->where(['legal_entity_id' => $rule->legal_entity_id, 'country' => $rule->country, 'code' => $rule->code])->orderBy('version')->get(),
            'ties' => OdooTaxTie::query()->where('rule_id', $rule->id)->get(),
            'scopes' => $scopes,
            'mayHaveNoLine' => KindsWithoutALine::mayHaveNone($rule),
            'withoutALine' => array_filter(array_column($scopes, 'id'), static fn (int $scope): bool => $kinds->of(scopeId: $scope)->contains($kind)),
        ]);
    }

    /** Takes a proposal of the register into the file of a company, still proposed and still off. */
    public function adopt(Request $request, int $proposal): RedirectResponse
    {
        $entity = $this->companies->toChange($request->input(TaxCompanies::COMPANY));
        $proposal = OdooTaxRule::query()->withoutGlobalScope(StaffCountryCompanyRowScope::class)
            ->where('legal_entity_id', OdooTaxRule::REGISTER)->where('country', $entity->country)->findOrFail($proposal);

        return redirect()->route('admin.accounting.odoo.taxes.rule', ['rule' => $this->file->adopt(proposal: $proposal, entity: $entity)->id]);
    }

    public function save(OdooTaxRuleRequest $request, int $rule): RedirectResponse
    {
        return $this->told($this->file->change(rule: $this->rule($rule), values: $request->ofTheRule()), 'tax_rule_is_not_edited');
    }

    public function approve(Request $request, int $rule): RedirectResponse
    {
        $missing = $this->file->approve(rule: $this->rule($rule), by: $request->user('admin'));

        return $this->told($missing === [], $missing[0] ?? '');
    }

    public function turn(Request $request, int $rule): RedirectResponse
    {
        $said = $request->validate(['is_on' => ['required', 'boolean']]);

        return $this->told($this->file->switch(rule: $this->rule($rule), isOn: (bool) $said['is_on']), 'tax_rule_is_not_approved');
    }

    public function end(Request $request, int $rule): RedirectResponse
    {
        $said = $request->validate(['ends_on' => ['required', 'date_format:Y-m-d']]);

        return $this->told($this->file->end(rule: $this->rule($rule), lastDay: $said['ends_on']), 'tax_rule_decided_after_that_day');
    }

    public function revise(int $rule): RedirectResponse
    {
        return redirect()->route('admin.accounting.odoo.taxes.rule', ['rule' => $this->file->revise($this->rule($rule))->id]);
    }

    /** Ties the rule to a tax that is there in Odoo. It reads, and makes and changes nothing there. */
    public function tie(Request $request, int $rule): RedirectResponse
    {
        $rule = $this->rule($rule);
        $said = $request->validate(['scope' => ['required', 'integer'], 'tax' => ['required', 'integer', 'min:1'], 'position' => ['nullable', 'integer', 'min:1']]);
        $scope = collect($this->scopesOf($rule))->firstWhere('id', (int) $said['scope']);
        abort_if($scope === null, 404);
        $tie = app(OdooTaxBook::class)->tie(
            scope: $scope,
            rule: $rule,
            taxId: (int) $said['tax'],
            positionId: isset($said['position']) ? (int) $said['position'] : null,
            by: (int) $request->user('admin')->id,
        );

        return $this->told($tie !== null, 'tax_not_found_in_odoo');
    }

    /** Says for every rule of this kind that the books in Odoo have no tax line for it, or takes that back. */
    public function noLine(Request $request, int $rule, KindsWithoutALine $kinds): RedirectResponse
    {
        $rule = $this->rule($rule);
        $said = $request->validate(['scope' => ['required', 'integer'], 'has_none' => ['required', 'boolean']]);
        $scope = collect($this->scopesOf($rule))->firstWhere('id', (int) $said['scope']);
        abort_if($scope === null, 404);

        return $this->told($kinds->say(scope: $scope, rule: $rule, hasNone: (bool) $said['has_none'], by: $request->user('admin')), 'tax_kind_needs_its_tax');
    }

    /** The sets of books in Odoo this company's taxes may go to; none while the engine is not installed or nothing is open. @return list<OdooScope> */
    private function scopesOf(OdooTaxRule $rule): array
    {
        if (!app()->bound(Scopes::class) || !app()->bound(ReadsOdoo::class)) {
            return [];
        }

        return array_values(array_filter(
            app(Scopes::class)->openFor(OdooDomain::Taxes),
            static fn (OdooScope $scope): bool => $scope->legalEntityId === $rule->legal_entity_id,
        ));
    }

    private function rule(int $id): OdooTaxRule
    {
        $rule = OdooTaxRule::query()->where('legal_entity_id', '>', OdooTaxRule::REGISTER)->findOrFail($id);
        abort_unless($this->scope->allows($rule->legal_entity_id), 404);

        return $rule;
    }

    private function told(bool $isDone, string $whyNot): RedirectResponse
    {
        $isDone ? SafeToast::success(translate('tax_saved')) : SafeToast::warning(TaxWords::say($whyNot));

        return back();
    }
}
