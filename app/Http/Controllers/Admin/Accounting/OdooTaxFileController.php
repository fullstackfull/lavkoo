<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxRegistrationState;
use App\Enums\Odoo\TaxTreatment;
use App\Enums\SalesChannels\SalesChannel;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\OdooTaxDecision;
use App\Models\OdooTaxGoodsClass;
use App\Models\OdooTaxRegistration;
use App\Models\OdooTaxRule;
use App\Models\OdooTaxSendingSetting;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Odoo\Taxes\SendingRehearsal;
use App\Services\Odoo\Taxes\Sources\GoodsClasses;
use App\Services\Odoo\Taxes\TaxCompanies;
use App\Services\Odoo\Taxes\TaxFile;
use App\Services\Odoo\Taxes\TaxPolicies;
use App\Services\Odoo\Taxes\TaxRuleWatch;
use App\Services\Odoo\Taxes\TaxSwitches;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The tax file of one company: what is on, what it answered, where it is registered, its rules, and what still waits for a person. */
class OdooTaxFileController extends Controller
{
    /** The most waiting reasons and classes a page lists. */
    private const SHOWN = 100;

    /** The most rules drawn on their years; the list under them has all. */
    private const DRAWN = 12;

    public function __construct(
        private readonly TaxCompanies $companies,
        private readonly TaxFile $file,
        private readonly TaxSwitches $switches,
        private readonly TaxPolicies $policies,
    ) {
    }

    public function index(Request $request, TaxRuleWatch $watch): View
    {
        $entity = TaxFile::isReady() ? $this->companies->toShow($request->input(TaxCompanies::COMPANY)) : null;
        if ($entity === null) {
            return view('admin-views.accounting.odoo.taxes.nothing-yet', ['isReady' => TaxFile::isReady()]);
        }

        $rules = OdooTaxRule::query()->where('legal_entity_id', $entity->id)->orderBy('tax_kind')->orderBy('code')->orderByDesc('version')->get();

        return view('admin-views.accounting.odoo.taxes.file', [
            'companies' => $this->companies->all(),
            'entity' => $entity,
            'switches' => collect(TaxSwitches::ALL)->mapWithKeys(fn (string $ability): array => [$ability => $this->switches->isOn($ability, $entity->id)]),
            'answers' => $this->policies->of($entity->id),
            'channels' => $this->marketplaces(),
            'registrations' => OdooTaxRegistration::query()->where('legal_entity_id', $entity->id)->orderByDesc('begins_on')->get(),
            'rules' => $rules,
            'drawn' => $rules->sortBy(static fn (OdooTaxRule $rule): int => $rule->decides() ? 0 : 1)->take(self::DRAWN),
            'lanes' => $rules->keyBy('id')->map(static fn (OdooTaxRule $rule): array => OdooTaxFigures::lane(rule: $rule, firstYear: now()->year - 1)),
            'firstYear' => now()->year - 1,
            'classes' => OdooTaxGoodsClass::query()->where('legal_entity_id', $entity->id)->orderByDesc('id')->limit(self::SHOWN)->get(),
            'watch' => $watch->of($entity->id),
            'waiting' => OdooTaxDecision::query()->standing()->where('legal_entity_id', $entity->id)->where('treatment', TaxTreatment::NotDecided->value)
                ->selectRaw('missing, COUNT(*) AS lines_waiting, COUNT(DISTINCT ref_id) AS documents_waiting')
                ->addSelect('ref_type')->groupBy('missing', 'ref_type')->orderByDesc('lines_waiting')->limit(self::SHOWN)->get(),
            'sending' => OdooTaxSendingSetting::query()->where('legal_entity_id', $entity->id)->where('country', $entity->country)->first(),
        ]);
    }

    public function turn(Request $request): RedirectResponse
    {
        $entity = $this->entity($request);
        $said = $request->validate(['ability' => ['required', Rule::in(TaxSwitches::ALL)], 'is_on' => ['required', 'boolean']]);
        $this->switches->set(ability: $said['ability'], legalEntityId: $entity->id, isOn: (bool) $said['is_on'], country: $entity->country);

        return $this->saved();
    }

    public function answers(Request $request): RedirectResponse
    {
        $entity = $this->entity($request);
        $said = $request->validate([
            'day' => ['nullable', Rule::in(TaxPolicies::DAYS)],
            'side' => ['nullable', Rule::in(TaxPolicies::SIDES)],
            'collector' => ['array'],
            'collector.*' => ['nullable', Rule::in(TaxPolicies::COLLECTORS)],
        ]);
        $collectors = [];
        foreach ($this->marketplaces() as $channel) {
            $collectors['collector:' . $channel] = $said['collector'][$channel] ?? null;
        }
        $this->policies->save(
            legalEntityId: $entity->id,
            answers: ['day' => $said['day'] ?? null, 'side' => $said['side'] ?? null] + $collectors,
            country: $entity->country,
        );

        return $this->saved();
    }

    public function register(Request $request): RedirectResponse
    {
        $entity = $this->entity($request);
        $said = $request->validate([
            'tax_kind' => ['required', Rule::enum(TaxKind::class)],
            'state' => ['required', Rule::enum(TaxRegistrationState::class)],
            'number' => ['nullable', 'string', 'max:64'],
            'begins_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:begins_on'],
            'return_period' => ['nullable', Rule::in(['month', 'quarter', 'year'])],
            'currency' => ['nullable', 'alpha', 'size:3'],
            'evidence' => ['nullable', 'string', 'max:500'],
        ]);
        $this->file->register(entity: $entity, values: $said, by: $request->user('admin'));

        return $this->saved();
    }

    public function classGoods(Request $request): RedirectResponse
    {
        $entity = $this->entity($request);
        $said = $request->validate([
            'goods_kind' => ['required', Rule::in([GoodsClasses::PRODUCT, GoodsClasses::CATEGORY])],
            'subject_id' => ['required', 'integer', 'min:1', Rule::exists($request->input('goods_kind') === GoodsClasses::PRODUCT ? 'products' : 'categories', 'id')],
            'goods_class' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/'],
            'evidence' => ['nullable', 'string', 'max:500'],
        ]);
        $this->file->classGoods(
            entity: $entity,
            subject: $said['goods_kind'],
            subjectId: (int) $said['subject_id'],
            class: $said['goods_class'],
            evidence: $said['evidence'] ?? null,
            by: $request->user('admin'),
        );

        return $this->saved();
    }

    public function sending(Request $request): RedirectResponse
    {
        $entity = $this->entity($request);
        $said = $request->validate([
            'sent_by' => ['required', Rule::in(SendingRehearsal::SENDERS)],
            'duty_begins_on' => ['nullable', 'date_format:Y-m-d'],
            'source_url' => ['nullable', 'url:https', 'max:500'],
            'document_language' => ['nullable', 'alpha', 'size:2'],
            'document_currency' => ['nullable', 'alpha', 'size:3'],
        ]);
        OdooTaxSendingSetting::query()->updateOrCreate(['legal_entity_id' => $entity->id, 'country' => $entity->country], $said);

        return $this->saved();
    }

    /** Tries it out and sends nothing: there is no door to an authority here. */
    public function rehearse(Request $request, SendingRehearsal $rehearsal): RedirectResponse
    {
        $missing = $rehearsal->tryOut($this->entity($request));
        match (true) {
            $missing === null => SafeToast::warning(translate('tax_switch_is_off')),
            $missing === [] => SafeToast::success(translate('tax_sending_nothing_is_missing')),
            default => SafeToast::info(translate('tax_sending_something_is_missing')),
        };

        return back();
    }

    /** @return list<string> */
    private function marketplaces(): array
    {
        return array_values(array_map(
            static fn (SalesChannel $channel): string => $channel->value,
            array_filter(SalesChannel::cases(), static fn (SalesChannel $channel): bool => $channel !== SalesChannel::Storefront),
        ));
    }

    private function entity(Request $request): LegalEntity
    {
        return $this->companies->toChange($request->input(TaxCompanies::COMPANY));
    }

    private function saved(): RedirectResponse
    {
        SafeToast::success(translate('tax_saved'));

        return back();
    }
}
