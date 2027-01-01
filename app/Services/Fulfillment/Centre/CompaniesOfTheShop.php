<?php

namespace App\Services\Fulfillment\Centre;

use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowAnAccountStands;
use App\Models\CarrierAccountRole;
use App\Services\Fulfillment\Decision\Accounts\DecisionRecords;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Support\Collection;

/** Every company this installation knows with the accounts of it, for a page that only shows them. Nobody outside is asked. */
final readonly class CompaniesOfTheShop
{
    public function __construct(
        private ProviderRegistry $registry,
        private ProviderConnectionManager $connections,
        private StandingOfAccounts $standing,
        private StaffCountryScope $scope,
    ) {
    }

    /** @return list<array{code: string, label: string, role: string, branches: array, accounts: list<array>}> by their names, which is no order of use */
    public function all(): array
    {
        $accounts = $this->accounts();
        $roles = $this->rolesOf($accounts);

        return collect(array_keys((array) config('fulfillment.providers', [])))
            ->map(fn (string|int $code): ?array => $this->company((string) $code, $accounts->get((string) $code, collect()), $roles))
            ->filter()
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()->all();
    }

    public function standsHow(StandingOfAnAccount $standing, bool $hasARole): HowAnAccountStands
    {
        return match (true) {
            $standing->row?->isStopped() === true => HowAnAccountStands::Stopped,
            !$standing->stoodBefore && !$hasARole => HowAnAccountStands::Unassigned,
            $standing->config?->enabled !== true => HowAnAccountStands::SwitchedOff,
            $standing->row?->isWithinItsContract() === false => HowAnAccountStands::ContractOver,
            $standing->stoodBefore && !$hasARole => HowAnAccountStands::AsBefore,
            default => HowAnAccountStands::AtWork,
        };
    }

    /** @param Collection<int, StandingOfAnAccount> $accounts @param Collection<string, Collection<int, string>> $roles */
    private function company(string $code, Collection $accounts, Collection $roles): ?array
    {
        $identity = $this->registry->declared($code);
        if ($identity === null) {
            return null;
        }
        $describes = $this->registry->describe($code);

        return [
            'code' => $code, 'label' => $identity->label(), 'role' => (string) config("fulfillment.providers.{$code}.role", ''), 'branches' => $describes?->branches ?? [],
            'accounts' => $accounts->map(function (StandingOfAnAccount $standing) use ($roles): array {
                $given = $roles->get($standing->account->key(), collect())->all();

                return ['standing' => $standing, 'market' => MarketOfAnAccount::of($standing), 'stands' => $this->standsHow($standing, $given !== []), 'roles' => $given];
            })->values()->all(),
        ];
    }

    /** @return Collection<string, Collection<int, StandingOfAnAccount>> by company, without those of a market that is not the employee's */
    private function accounts(): Collection
    {
        $named = [];
        foreach (array_keys((array) config('fulfillment.providers', [])) as $code) {
            $identity = $this->registry->declared((string) $code);
            foreach ($identity === null ? [] : $this->connections->accounts($identity) as $config) {
                if ($this->isSetUp($config)) {
                    $named[] = StandingOfAccounts::named($config);
                }
            }
        }

        return collect($this->standing->ofMany($named))
            ->filter(fn (StandingOfAnAccount $standing): bool => $this->mayBeSeen(MarketOfAnAccount::of($standing)))
            ->groupBy(static fn (StandingOfAnAccount $standing): string => $standing->account->provider);
    }

    /** A company that stood before answers for the whole platform even while nobody has set it up. Such an answer is no account. */
    private function isSetUp(ProviderConfig $config): bool
    {
        return $config->accountId !== null;
    }

    private function mayBeSeen(?string $market): bool
    {
        return !$this->scope->restricts() || ($market !== null && $this->scope->allows(country: $market));
    }

    /** @param Collection<string, Collection<int, StandingOfAnAccount>> $accounts @return Collection<string, Collection<int, string>> the roles the owner gave, by account */
    private function rolesOf(Collection $accounts): Collection
    {
        if ($accounts->isEmpty() || !DecisionRecords::began()) {
            return collect();
        }

        return CarrierAccountRole::query()->whereIn('provider', $accounts->keys()->all())->where('is_chosen', true)->get(['provider', 'account_id', 'role'])
            ->groupBy(static fn (CarrierAccountRole $row): string => $row->provider . ':' . $row->account_id)
            ->map(static fn (Collection $rows): Collection => $rows->pluck('role')->map(static fn (mixed $role): string => $role instanceof CarrierRole ? $role->value : (string) $role)->unique()
                ->filter(static fn (string $role): bool => CarrierRole::tryFrom($role) !== null)->map(static fn (string $role): string => CarrierRole::from($role)->labelKey())->values());
    }
}
