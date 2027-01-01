<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\OtoAccount;
use App\Models\OtoAccountBinding;
use App\Models\OtoChoiceRule;
use App\Models\OtoGoodsKind;
use App\Models\OtoParcel;
use App\Models\OtoPickupPlace;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\Oto\OtoAccountCheck;
use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\Providers\Oto\OtoEnvironment;
use App\Services\Fulfillment\Providers\Oto\OtoOffer;
use App\Services\Fulfillment\Providers\Oto\OtoPanel;
use App\Services\Fulfillment\Providers\Oto\OtoPickupPlaces;
use App\Services\Fulfillment\Providers\Oto\OtoPlaces;
use App\Services\Fulfillment\Providers\Oto\OtoRefusal;
use App\Services\Fulfillment\Providers\Oto\OtoRules;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use App\Services\Fulfillment\Providers\Oto\OtoSwitch;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\SafeToast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The accounts of OTO and what each of them is set to do. No page here ever shows a stored secret, and none is read from OTO by opening a page. */
class OtoAccountController extends Controller
{
    private const MOST_LABELS = 25;
    private const SECRETS = [OtoAccounts::REFRESH_TOKEN, OtoAccounts::WEBHOOK_SECRET, OtoAccounts::WEBHOOK_AUTHORIZATION];

    public function __construct(
        private readonly OtoAccounts $accounts,
        private readonly OtoPanel $panel,
        private readonly OtoRules $rules,
    ) {
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
        $this->middleware(static function (Request $request, callable $next): mixed {
            return OtoSchema::ready() ? $next($request) : response()->view('admin-views.fulfillment.not-migrated');
        });
    }

    public function index(): View
    {
        return view('admin-views.fulfillment.oto.index', ['accounts' => OtoAccount::orderByDesc('enabled')->orderBy('id')->get(), 'attention' => $this->panel->attention(), 'takesParcels' => OtoPanel::takesParcels()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $asked = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'environment' => ['required', Rule::enum(OtoEnvironment::class)],
            'country' => ['required', 'string', 'size:2', 'alpha'],
        ]);
        $account = $this->accounts->open(name: $asked['name'], environment: OtoEnvironment::from($asked['environment']), country: strtoupper($asked['country']));

        return redirect()->route('admin.fulfillment-providers.oto.show', $account->id);
    }

    public function show(Request $request, int $account, string $tab = OtoPanel::CONNECTION): View|RedirectResponse
    {
        $found = OtoAccount::with('bindings')->findOrFail($account);
        $desk = OtoPanel::deskOf($found->id, $tab);
        if ($desk !== null) {
            return redirect()->to($desk);
        }

        return view('admin-views.fulfillment.oto.account', ['account' => $found, 'tab' => $tab, 'tabs' => OtoPanel::tabsOf(account: $found->id, open: $tab)] + $this->panel->tab(account: $found, tab: $tab, asked: $request->only(['q'])));
    }

    public function update(Request $request, int $account): RedirectResponse
    {
        $asked = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'enabled' => ['nullable', 'boolean'],
            'switches' => ['nullable', 'array'],
            // Named `secrets[...]`, which a refused form never copies into the session (bootstrap/app.php).
            'secrets' => ['nullable', 'array:' . implode(',', self::SECRETS)],
            'secrets.*' => ['nullable', 'string', 'max:4000'],
            'forget' => ['nullable', 'array'],
            'forget.*' => [Rule::in(self::SECRETS)],
            'dry_run' => ['nullable', 'boolean'],
            'auto_dispatch' => ['nullable', 'boolean'],
            'cod_supported' => ['nullable', 'boolean'],
            'cod_verified' => ['nullable', 'boolean'],
            'dispatch_order_statuses' => ['nullable', 'array'],
            'dispatch_order_statuses.*' => ['in:pending,confirmed,processing'],
            'booking_way' => ['required', Rule::in([OtoParcel::TWO_STEPS, OtoParcel::WITH_THE_ORDER])],
            'order_prefix' => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9-]*$/'],
            'price_minutes' => ['required', 'integer', 'between:1,1440'],
            'volume_divisor' => ['required', 'integer', 'between:1000,10000'],
            'contracts' => ['required', 'array'],
            'contracts.*' => [Rule::in([OtoOffer::OF_OTO, OtoOffer::OWN])],
            'bindings' => ['nullable', 'array'],
            'bindings.*' => ['nullable'],
        ]);
        $ticked = static fn (string $field): bool => (bool) ($asked[$field] ?? false);
        $this->accounts->save(
            id: $account,
            name: $asked['name'],
            enabled: $ticked('enabled'),
            settings: [
                'switches' => array_map(static fn (string $switch): bool => (bool) ($asked['switches'][$switch] ?? false), array_combine(OtoSwitch::values(), OtoSwitch::values())),
                'dry_run' => $ticked('dry_run'), 'auto_dispatch' => $ticked('auto_dispatch'), 'cod_supported' => $ticked('cod_supported'), 'cod_verified' => $ticked('cod_verified'),
                'dispatch_order_statuses' => array_values($asked['dispatch_order_statuses'] ?? []), 'booking_way' => $asked['booking_way'], 'order_prefix' => (string) ($asked['order_prefix'] ?? ''),
                'price_minutes' => (int) $asked['price_minutes'], 'volume_divisor' => (int) $asked['volume_divisor'], 'contracts' => array_values($asked['contracts']),
            ],
            secrets: $asked['secrets'] ?? [],
            forget: array_values($asked['forget'] ?? []),
        );
        $this->accounts->bind(id: $account, bindings: collect(OtoAccountBinding::KINDS)->mapWithKeys(static fn (string $kind): array => [$kind => self::words($asked['bindings'][$kind] ?? null)])->all());
        SafeToast::success(translate('settings_saved'));

        return back();
    }

    public function check(int $account, OtoAccountCheck $check): RedirectResponse
    {
        $result = $check->check($this->configOf($account));
        $result->ok ? SafeToast::success($result->message) : SafeToast::warning('', $result->message);

        return back();
    }

    public function readPlaces(int $account, OtoPickupPlaces $places): RedirectResponse
    {
        return $this->telling(fn (): string => translate('oto_places_were_read') . ' ' . $places->read($this->configOf($account)));
    }

    public function savePlaces(Request $request, int $account): RedirectResponse
    {
        $asked = $request->validate([
            'places' => ['required', 'array'],
            'places.*.is_used' => ['nullable', 'boolean'],
            'places.*.source_mode' => ['required', Rule::in(OtoPickupPlace::SOURCE_MODES)],
            'places.*.inventory_location_id' => ['nullable', 'integer', 'exists:inventory_locations,id'],
        ]);

        return $this->telling(function () use ($account, $asked): string {
            $this->rules->savePlaces(OtoAccount::findOrFail($account), $asked['places']);

            return translate('settings_saved');
        });
    }

    public function readCities(Request $request, int $account, OtoPlaces $places): RedirectResponse
    {
        $country = strtoupper($request->validate(['country' => ['required', 'string', 'size:2', 'alpha']])['country']);

        return $this->telling(fn (): string => translate('oto_cities_were_read') . ' ' . $places->read($this->configOf($account), $country)['listed']);
    }

    public function addRule(Request $request, int $account): RedirectResponse
    {
        $asked = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'shop_id' => ['nullable', 'integer', 'min:1'],
            'market' => ['nullable', 'string', 'size:2', 'alpha'],
            'pickup_location_code' => ['nullable', 'string', 'max:100'],
            'destination_country' => ['nullable', 'string', 'size:2', 'alpha'],
            'rank_by' => ['required', Rule::in(OtoChoiceRule::RANKS)],
            'carriers' => ['required', 'string', 'max:2000'],
            'direct_carriers' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->telling(function () use ($account, $asked): string {
            $this->rules->add(OtoAccount::findOrFail($account), [
                'title' => $asked['title'], 'shop_id' => isset($asked['shop_id']) ? (int) $asked['shop_id'] : null, 'market' => isset($asked['market']) ? strtoupper($asked['market']) : null,
                'pickup_location_code' => $asked['pickup_location_code'] ?? null, 'destination_country' => isset($asked['destination_country']) ? strtoupper($asked['destination_country']) : null,
                'rank_by' => $asked['rank_by'], 'carriers' => self::carriersIn($asked['carriers']), 'direct_carriers' => self::carriersIn($asked['direct_carriers'] ?? null),
            ]);

            return translate('settings_saved');
        });
    }

    public function removeRule(int $account, int $rule): RedirectResponse
    {
        return $this->telling(function () use ($account, $rule): string {
            $this->rules->remove(OtoAccount::findOrFail($account), $rule);

            return translate('settings_saved');
        });
    }

    public function saveGoods(Request $request, int $account): RedirectResponse
    {
        $asked = $request->validate([
            'categories' => ['nullable', 'array:' . implode(',', OtoGoodsKind::KINDS)],
            'categories.*.*' => ['integer', 'min:1'],
            'carriers' => ['nullable', 'array:' . implode(',', OtoGoodsKind::KINDS)],
            'carriers.*' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->telling(function () use ($account, $asked): string {
            $this->rules->saveGoods(
                account: OtoAccount::findOrFail($account),
                categories: array_map(static fn (array $ids): array => array_map(intval(...), $ids), $asked['categories'] ?? []),
                carriers: array_map(self::carriersIn(...), $asked['carriers'] ?? []),
            );

            return translate('settings_saved');
        });
    }

    /** The labels of several parcels, one address each. OTO gives the addresses anew every time; none is kept, and no parcel is made by printing. */
    public function labels(Request $request, int $account, ShipmentAccounts $shipments): Response
    {
        $asked = $request->validate(['parcels' => ['required', 'array', 'max:' . self::MOST_LABELS], 'parcels.*' => ['integer']]);
        $labels = OtoParcel::with('fulfillment')->where('oto_account_id', $account)->whereIn('provider_fulfillment_id', $asked['parcels'])->get()->map(static function (OtoParcel $parcel) use ($shipments): array {
            try {
                return ['shipment' => $parcel->fulfillment, 'href' => $shipments->adapterFor($parcel->fulfillment)->labelUrl($parcel->fulfillment), 'said' => null];
            } catch (ProviderUnavailableException $refusal) {
                return ['shipment' => $parcel->fulfillment, 'href' => null, 'said' => $refusal->getMessage()];
            }
        });

        return response()->view('admin-views.fulfillment.oto.labels', ['labels' => $labels, 'accountId' => $account])->header('Cache-Control', 'no-store, private');
    }

    private function configOf(int $account): ProviderConfig
    {
        return $this->accounts->account($account) ?? abort(404);
    }

    /** @param callable(): string $work */
    private function telling(callable $work): RedirectResponse
    {
        try {
            SafeToast::success($work());
        } catch (OtoRefusal|ProviderUnavailableException $refusal) {
            SafeToast::warning('', $refusal->getMessage());
        }

        return back();
    }

    /** @return list<string> */
    private static function words(mixed $written): array
    {
        $words = is_array($written) ? $written : preg_split('/[,،\n]+/u', (string) $written);

        return array_values(array_unique(array_filter(array_map(static fn (mixed $word): string => trim((string) $word), $words), static fn (string $word): bool => $word !== '')));
    }

    /** @return list<string> as OTO's offers are compared: in small letters */
    private static function carriersIn(?string $written): array
    {
        return array_values(array_unique(array_map(mb_strtolower(...), self::words($written))));
    }
}
