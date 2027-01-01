<?php

namespace App\Http\Controllers\Admin\Odoo;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Http\Controllers\Controller;
use App\Models\Odoo\OdooPolicy;
use App\Models\Odoo\OdooScopeRow;
use App\Models\Odoo\OdooShape;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Engine\Capabilities;
use App\Services\Odoo\Engine\Centre;
use App\Services\Odoo\Engine\Health;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\Engine\PreviewRun;
use App\Services\Odoo\Engine\ScopeBook;
use App\Services\Odoo\Engine\ScopeSettings;
use App\Services\Odoo\Engine\Stops;
use App\Services\Odoo\Engine\Words;
use App\Services\Odoo\Engine\WriteRegister;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** One stream between a part of the shop and one company of Odoo: what goes which way, from which day, who decides, and what a first reading would do. */
class StreamController extends Controller
{
    private const SECONDS_OF_A_PREVIEW = 20;

    public function __construct(
        private readonly Centre $centre,
        private readonly ScopeBook $scopes,
        private readonly ScopeSettings $settings,
        private readonly Capabilities $capabilities,
        private readonly Health $health,
        private readonly PreviewRun $preview,
        private readonly Stops $stops,
        private readonly WriteRegister $writes,
    ) {
    }

    public function show(int $stream): View
    {
        $row = OdooScopeRow::query()->with('database')->findOrFail($stream);
        $scope = $this->scopes->byId($row->id);
        $found = $scope === null ? [] : $this->capabilities->of($scope);

        return view('admin-views.odoo.engine.stream', [
            'row' => $row,
            'name' => $this->centre->nameOf($row),
            'companies' => $row->legal_entity_id === null ? $this->centre->companies() : [],
            'health' => $scope === null ? [] : $this->health->of($scope),
            'policies' => OdooPolicy::query()->where('scope_id', $row->id)->get()->keyBy('domain'),
            'capabilities' => collect($found)->groupBy(static fn ($capability): string => $capability->domain->value),
            'domains' => OdooDomain::cases(),
            'directions' => SyncDirection::cases(),
            'operations' => collect($this->writes->all())->where('hasOwnSwitch', true)->groupBy(static fn ($operation): string => $operation->domain->value),
            'fields' => OdooShape::query()->where('account_id', $row->account_id)->where('is_there', true)->pluck('fields', 'model')->map(static fn (?array $fields): array => array_keys($fields ?? [])),
            'stops' => $this->stops->all(),
        ]);
    }

    public function open(Request $request, int $stream): RedirectResponse
    {
        $asked = $request->validate(['is_open' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:190']]);
        $this->settings->setOpen(row: OdooScopeRow::query()->findOrFail($stream), isOpen: (bool) $asked['is_open'], adminId: $this->admin(), reason: $asked['reason']);
        SafeToast::success(translate('saved'));

        return back();
    }

    public function nameCompany(Request $request, int $stream): RedirectResponse
    {
        $asked = $request->validate(['legal_entity_id' => ['required', 'integer', Rule::in(array_column($this->centre->companies(), 'id'))]]);
        $isNamed = $this->settings->nameCompany(row: OdooScopeRow::query()->findOrFail($stream), legalEntityId: (int) $asked['legal_entity_id'], adminId: $this->admin());
        $isNamed ? SafeToast::success(translate('saved')) : SafeToast::warning(translate('odoo_somebody_changed_it_meanwhile'));

        return back();
    }

    public function decide(Request $request, int $stream, OdooDomain $domain): RedirectResponse
    {
        $asked = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'direction' => ['required', Rule::enum(SyncDirection::class)],
            'starts_on' => ['nullable', 'date_format:Y-m-d', 'required_unless:direction,off'],
            'decides' => ['required', Rule::in(['shop', 'odoo', 'ask'])],
            'batch_size' => ['required', 'integer', 'between:1,1000'],
            'every_minutes' => ['required', 'integer', 'between:1,10080'],
            'operations' => ['array'], 'operations.*' => ['string', 'max:80'],
            'fields' => ['array', 'max:200'], 'fields.*.name' => ['nullable', 'string', 'regex:/^[a-z][a-z0-9_.]{0,79}$/'],
            'fields.*.direction' => ['nullable', Rule::enum(SyncDirection::class)], 'fields.*.decides' => ['nullable', Rule::in(['shop', 'odoo', 'ask'])],
        ]);
        $isSaved = $this->settings->decide(scope: $this->scope($stream), domain: $domain, decided: [
            'direction' => $asked['direction'], 'starts_on' => $asked['starts_on'] ?? null, 'decides' => $asked['decides'],
            'batch_size' => (int) $asked['batch_size'], 'every_minutes' => (int) $asked['every_minutes'],
            'operations' => array_values($asked['operations'] ?? []), 'fields' => self::fieldsOf($asked['fields'] ?? []),
        ], version: (int) $asked['version'], adminId: $this->admin());
        $isSaved ? SafeToast::success(translate('saved')) : SafeToast::warning(translate('odoo_somebody_changed_it_meanwhile'));

        return $this->to($stream, $domain);
    }

    public function preview(int $stream, OdooDomain $domain): RedirectResponse
    {
        try {
            $this->preview->run(scope: $this->scope($stream), domain: $domain, seconds: self::SECONDS_OF_A_PREVIEW);
        } catch (OdooStoppedHere $stopped) {
            SafeToast::warning(translate('odoo_it_did_not_happen'), Words::reason($stopped->reason) ?? $stopped->reason);
        }

        return $this->to($stream, $domain);
    }

    public function accept(int $stream, OdooDomain $domain): RedirectResponse
    {
        $this->preview->accept(scope: $this->scope($stream), domain: $domain, adminId: $this->admin())
            ? SafeToast::success(translate('odoo_it_begins'))
            : SafeToast::warning(translate('odoo_look_at_a_preview_first'));

        return $this->to($stream, $domain);
    }

    /**
     * @param array<int, array<string, string|null>> $asked
     * @return array<string, array<string, string>> only what differs from the domain
     */
    private static function fieldsOf(array $asked): array
    {
        $fields = [];
        foreach ($asked as $field) {
            $own = array_filter(['direction' => $field['direction'] ?? null, 'decides' => $field['decides'] ?? null], 'filled');
            if (filled($field['name'] ?? null) && $own !== []) {
                $fields[$field['name']] = $own;
            }
        }

        return $fields;
    }

    private function scope(int $stream): OdooScope
    {
        return $this->scopes->byId($stream) ?? abort(404);
    }

    private function to(int $stream, OdooDomain $domain): RedirectResponse
    {
        return redirect()->to(route('admin.accounting.odoo.shops.streams.show', $stream) . '#' . $domain->value);
    }

    private function admin(): int
    {
        return (int) auth('admin')->id();
    }
}
