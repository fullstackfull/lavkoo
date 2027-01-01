<?php

namespace App\Services\Fulfillment\Centre;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowFarDocumented;
use App\Enums\Fulfillment\OperationMode;
use App\Enums\Fulfillment\ProviderCode;
use App\Enums\Fulfillment\SwitchOfAnAccount;
use App\Models\CarrierAccount;
use App\Models\CarrierAccountOperation;
use App\Models\CarrierAccountRoad;
use App\Models\CarrierAccountRole;
use App\Models\CarrierPlace;
use App\Models\LegalEntity;
use App\Models\OperationalCostContract;
use App\Models\ProviderSyncState;
use App\Services\Fulfillment\Decision\Accounts\DecisionRecords;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Decision\Data\DocumentedRoad;
use App\Services\Fulfillment\Decision\Data\DocumentedRole;
use App\Services\Fulfillment\Report\StorageOfAMonth;
use App\Services\Fulfillment\Report\StorageOfAnAccount;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use App\Services\OperationalCosts\Calculation\ServiceCostCalculator;
use App\Services\OperationalCosts\Data\ServiceContext;
use App\Services\Settings\TablesOfTheShop;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** What the three pages of one account show. It reads what is kept here and asks no company. */
final readonly class PageOfAnAccount
{
    public function __construct(private CompaniesOfTheShop $companies, private LogisticsRights $rights, private ServiceCostCalculator $prices, private TablesOfTheShop $tables, private StorageOfAnAccount $storage)
    {
    }

    /** The address of the card of an account; one that stood before is set up on the page it always had. */
    public static function address(StandingOfAnAccount $standing): string
    {
        $carrier = ProviderCode::tryFrom($standing->account->provider);

        return match (true) {
            !$standing->stoodBefore => route('admin.fulfillment-providers.who-ships.account', [$standing->account->provider, $standing->account->id]),
            $carrier === null => route('admin.fulfillment-providers.oto.show', $standing->account->id),
            default => route('admin.fulfillment-providers.show', array_filter([$carrier->slug(), 'account' => $standing->config?->country])),
        };
    }

    /** @return array<string, mixed> what stands at the head of each of the three pages */
    public function head(StandingOfAnAccount $standing): array
    {
        $roles = $this->rolesGiven($standing);

        return ['standing' => $standing, 'stands' => $this->companies->standsHow($standing, $roles->contains('is_chosen', true))];
    }

    /** @return array<string, mixed> */
    public function card(StandingOfAnAccount $standing): array
    {
        $provider = $standing->account->provider;

        return [
            'keys' => $this->keys($standing),
            'steps' => $this->steps($standing),
            'companies' => LegalEntity::query()->orderBy('country')->orderBy('legal_name')->get(['id', 'country', 'legal_name']),
            'branch' => $standing->describes?->branch($standing->row->branch),
            'missing' => array_values(array_unique([...($standing->describes?->missing ?? []), ...($standing->describes?->branch($standing->row->branch)?->missing ?? [])])),
            'places' => Schema::hasTable('carrier_places')
                ? CarrierPlace::query()->with('warehouse')->where('provider', $provider)->where('account_key', (string) $standing->account->id)->orderBy('name')->get()
                : collect(),
            'readings' => $this->readingsOf($standing),
            'history' => HistoryOfAnAccount::of($standing->account),
        ] + $this->pricesOf($standing) + ['storage' => $this->storageOf($standing)];
    }

    /** @return Collection<int, array{month: CarbonInterface, storage: StorageOfAMonth}>|null the storage billed in this month and the one before; null for who may not read costs */
    private function storageOf(StandingOfAnAccount $standing): ?Collection
    {
        if (!$this->rights->mayReadCosts(country: $standing->row->storefront_country) || !$this->tables->has('carrier_money_lines')) {
            return null;
        }

        return collect([now()->startOfMonth(), now()->startOfMonth()->subMonth()])
            ->map(fn (CarbonInterface $month): array => ['month' => $month, 'storage' => $this->storage->in($standing->account->provider, (string) $standing->account->id, $month)])
            ->filter(static fn (array $one): bool => $one['storage']->billed !== [])->values();
    }

    /** @return array{mayReadCosts: bool, prices: OperationalCostContract|null, codeOfThePrices: string} the contract its parcels are priced by today: its own, or the one of its company */
    private function pricesOf(StandingOfAnAccount $standing): array
    {
        $account = $standing->account;
        $mayRead = $this->tables->has('operational_cost_contracts') && $this->rights->mayReadCosts(country: $standing->row->storefront_country);

        return [
            'mayReadCosts' => $mayRead,
            'prices' => $mayRead ? $this->prices->contractOf(providerCode: $account->provider, context: new ServiceContext(serviceDate: now(), currency: ''), accountId: $account->id) : null,
            'codeOfThePrices' => $account->provider . '.' . $account->id,
        ];
    }

    /** What was read is written down under a country, so two accounts in one country share the rows and neither may call them its own. */
    private function readingsOf(StandingOfAnAccount $standing): Collection
    {
        $inThisCountry = ['provider' => $standing->account->provider, 'country' => $standing->row->country];

        return CarrierAccount::query()->where($inThisCountry)->count() === 1
            ? RowsOfAnAccount::narrow(ProviderSyncState::query()->where('provider', $standing->account->provider), $standing->row->country)->orderBy('capability')->get()
            : collect();
    }

    /** @return array<string, bool> the keys the connector of this company asks for, and whether each is stored. The key itself is on no page. */
    public function keys(StandingOfAnAccount $standing): array
    {
        $names = (array) config('fulfillment.providers.' . $standing->account->provider . '.secret_keys', []);

        return array_combine($names, array_map(static fn (string $name): bool => $standing->config?->hasSecret($name) === true, $names));
    }

    /** @return list<array{key: string, isDone: bool}> what stands between an account and its first parcel, in the order it is done in */
    public function steps(StandingOfAnAccount $standing): array
    {
        $roads = $this->roadsWritten($standing);
        $steps = [
            'the_keys_are_stored' => !in_array(false, $this->keys($standing), true),
            'the_contract_was_seen' => $standing->row?->contract_proved_at !== null,
            'the_account_answered' => $standing->row?->check_passed === true,
            'it_was_given_work' => $this->rolesGiven($standing)->contains('is_chosen', true),
            'a_road_is_open' => $roads->contains(static fn (CarrierAccountRoad $road): bool => $standing->road($road->from_country, $road->to_country, $road->service ?: null)->isOpen),
            'it_is_switched_on' => $standing->config?->enabled === true,
        ];

        return array_map(static fn (string $key, bool $isDone): array => ['key' => $key, 'isDone' => $isDone], array_keys($steps), $steps);
    }

    /** @return array<string, mixed> */
    public function work(StandingOfAnAccount $standing, ?string $service): array
    {
        $kept = $this->writtenIn(CarrierAccountOperation::class, $standing);
        $written = $this->rolesGiven($standing)->where('service', (string) $service)->keyBy(static fn (CarrierAccountRole $row): string => $row->role instanceof CarrierRole ? $row->role->value : (string) $row->role);

        return [
            'service' => $service,
            'services' => $standing->describes?->services ?? [],
            'roles' => array_map(static fn (CarrierRole $role): array => [
                'role' => $role,
                'row' => $written->get($role->value),
                'isGiven' => $standing->whyNotInRole($role, $service) === [],
                'why' => $standing->whyRoleCannotBeChosen($role, $service),
                'evidence' => $standing->describes?->role($role, $service)?->evidence,
            ], CarrierRole::cases()),
            'heaps' => array_map(fn (SwitchOfAnAccount $heap): array => [
                'heap' => $heap,
                'operations' => array_map(fn (CarrierOperation $operation): array => $this->operation($standing, $operation, $service, $kept->where('operation', $operation)), $heap->operations()),
            ], SwitchOfAnAccount::cases()),
        ];
    }

    /**
     * @param Collection<int, CarrierAccountOperation> $kept
     * @return array{operation: CarrierOperation, mode: OperationMode, modes: list<OperationMode>, state: HowFarDocumented|null, missing: list<string>}
     */
    private function operation(StandingOfAnAccount $standing, CarrierOperation $operation, ?string $service, Collection $kept): array
    {
        $documented = $standing->describes?->operation($operation, $service);
        $isWritten = $standing->describes === null || $documented?->state === HowFarDocumented::Documented;

        // What was set is shown while the account is off or stopped as well; what it comes to then is said at the head of the page.
        $set = $kept->firstWhere('service', (string) $service) ?? $kept->firstWhere('service', '');

        return [
            'operation' => $operation,
            'mode' => $set?->mode ?? $standing->modeOf($operation, $service),
            'modes' => array_values(array_filter($operation->modes(), static fn (OperationMode $mode): bool => $isWritten || in_array($mode, [OperationMode::Closed, OperationMode::Simulated], true))),
            'state' => $standing->describes === null ? null : ($documented->state ?? HowFarDocumented::NotOffered),
            'missing' => $documented->missing ?? [],
        ];
    }

    /** @return array<string, mixed> */
    public function roads(StandingOfAnAccount $standing, ?string $service): array
    {
        $written = $this->roadsWritten($standing);
        $branch = $standing->row?->branch;
        $documented = collect($standing->describes?->roads ?? [])->where('branch', $branch)->map(static fn (DocumentedRoad $road): array => [$road->from, $road->to]);
        $roads = $written->map(static fn (CarrierAccountRoad $road): array => [$road->from_country, $road->to_country])->concat($documented)
            ->unique(static fn (array $road): string => implode(':', $road))->sortBy(static fn (array $road): string => implode(':', $road))->values();

        return [
            'service' => $service,
            'services' => $standing->describes?->services ?? [],
            'roads' => $roads->map(static fn (array $road): array => [
                'answer' => $standing->road($road[0], $road[1], $service),
                'row' => $written->first(static fn (CarrierAccountRoad $row): bool => $row->from_country === $road[0] && $row->to_country === $road[1] && (string) $row->service === (string) $service),
                'documented' => $branch === null ? null : $standing->describes?->road($branch, $road[0], $road[1], $service),
            ])->all(),
        ];
    }

    /** @return Collection<int, CarrierAccountRole> */
    private function rolesGiven(StandingOfAnAccount $standing): Collection
    {
        return $this->writtenIn(CarrierAccountRole::class, $standing);
    }

    /** @return Collection<int, CarrierAccountRoad> */
    private function roadsWritten(StandingOfAnAccount $standing): Collection
    {
        return $this->writtenIn(CarrierAccountRoad::class, $standing);
    }

    /** @param class-string<CarrierAccountOperation|CarrierAccountRoad|CarrierAccountRole> $model */
    private function writtenIn(string $model, StandingOfAnAccount $standing): Collection
    {
        return DecisionRecords::began() ? $model::query()->where('provider', $standing->account->provider)->where('account_id', $standing->account->id)->get() : collect();
    }
}
