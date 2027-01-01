<?php

namespace App\Services\Fulfillment\Decision\Accounts;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowFarDocumented;
use App\Enums\Fulfillment\OperationMode;
use App\Models\CarrierAccount;
use App\Models\CarrierAccountOperation;
use App\Models\CarrierAccountRoad;
use App\Models\CarrierAccountRole;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\ConnectorDescription;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Decision\Data\RoadAnswer;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderRouteSupport;
use Illuminate\Support\Collection;

/**
 * What one account may do at this moment: its roles, how far each operation goes, and its roads. Read once and asked as often as needed.
 *
 * An account that stood before ({@see self::$stoodBefore}) goes on by how it was set up wherever nothing is written here about it; what the owner closed here
 * stays closed and is never looked up in the configuration again. A new account has only what is written here, and an empty list of it means none.
 */
final readonly class StandingOfAnAccount
{
    public bool $stoodBefore;

    /**
     * @param CarrierAccount|null $row null for an account that stood before
     * @param ProviderConfig|null $config null where the account is gone
     * @param Collection<int, CarrierAccountRole> $roles
     * @param Collection<int, CarrierAccountOperation> $operations
     * @param Collection<int, CarrierAccountRoad> $roads
     */
    public function __construct(
        public AccountOfACompany $account,
        public ?CarrierAccount $row,
        public ?ProviderConfig $config,
        public ?ConnectorDescription $describes,
        private Collection $roles,
        private Collection $operations,
        private Collection $roads,
    ) {
        $this->stoodBefore = $account->id < CarrierAccount::FIRST_NUMBER;
    }

    public function name(): string
    {
        return $this->row?->name ?? $this->config?->provider->label() ?? $this->account->provider;
    }

    /** @return list<Reason> why nothing new may be booked on the account as a whole */
    public function whyItCannotBook(): array
    {
        if ($this->config === null) {
            return [$this->reason('this_account_is_gone', 'choose_another_account')];
        }

        return array_values(array_filter([
            $this->config->enabled ? null : $this->reason('this_account_is_switched_off', 'switch_the_account_on'),
            $this->row?->isStopped() ? $this->reason('new_bookings_of_this_account_are_stopped', 'let_the_account_go_on') : null,
            $this->row === null || $this->row->isWithinItsContract() ? null : $this->reason('the_contract_of_this_account_does_not_cover_today', 'write_down_the_new_contract'),
        ]));
    }

    /** @return list<Reason> why the account does not have this role, empty where it has */
    public function whyNotInRole(CarrierRole $role, ?string $service): array
    {
        $proved = $this->fact($this->roles->where('role', $role->value), 'is_proved', $service);
        $chosen = $this->fact($this->roles->where('role', $role->value), 'is_chosen', $service);
        if ($this->stoodBefore && $chosen === null && $proved !== false) {
            return [];
        }

        return array_values(array_filter([
            $this->whyRoleCannotBeChosen($role, $service),
            $chosen === true ? null : $this->reason('the_owner_did_not_give_this_account_this_role', 'give_the_account_the_role', ['role' => translate($role->labelKey())]),
        ]));
    }

    /** Why the owner cannot even choose the role: the company does not offer it, or nobody has the document that says how. */
    public function whyRoleCannotBeChosen(CarrierRole $role, ?string $service): ?Reason
    {
        $proved = $this->fact($this->roles->where('role', $role->value), 'is_proved', $service);
        $documented = $this->describes?->role($role, $service);
        $with = ['role' => translate($role->labelKey())];

        return match (true) {
            $proved === false => $this->reason('the_contract_of_this_account_does_not_have_this_role', 'ask_the_company_for_a_contract_with_this_role', $with),
            $proved === true => null,
            $documented === null && $this->stoodBefore && $this->describes === null => null,
            $documented === null, $documented->state === HowFarDocumented::NotOffered => $this->reason('this_company_does_not_offer_this_role', 'choose_another_company_for_this_role', $with),
            $documented->state === HowFarDocumented::WaitsForDocuments => $this->reason('how_this_role_works_waits_for_documents_of_the_company', 'ask_the_company_for_its_documents', $with),
            default => null,
        };
    }

    /**
     * Is it proved that this account pays out the cash it collects, and did the owner give it that work? A proof taken back is a no. Asked without a service,
     * every service that offers cash has to have it.
     */
    public function isVerifiedForCash(?string $service): bool
    {
        if (filled($service)) {
            return $this->isCashProvedAndGiven($service);
        }
        $offering = collect($this->describes?->services)->pluck('code')
            ->filter(fn (string $code): bool => ($this->describes->role(CarrierRole::CashAtTheDoor, $code)?->state ?? HowFarDocumented::NotOffered) !== HowFarDocumented::NotOffered);

        return $this->isCashProvedAndGiven(null) || ($offering->isNotEmpty() && $offering->every($this->isCashProvedAndGiven(...)));
    }

    private function isCashProvedAndGiven(?string $service): bool
    {
        $isProved = $this->fact($this->roles->where('role', CarrierRole::CashAtTheDoor->value), 'is_proved', $service) === true;

        return $isProved && $this->whyNotInRole(CarrierRole::CashAtTheDoor, $service) === [];
    }

    /** How far this operation may go. What nobody set is closed, and so is what the company's documents do not describe. */
    public function modeOf(CarrierOperation $operation, ?string $service = null): OperationMode
    {
        $rows = $this->operations->where('operation', $operation);
        $row = $rows->firstWhere('service', $service ?? '') ?? $rows->firstWhere('service', '');

        return match (true) {
            $this->config === null => OperationMode::Closed,
            // An account is looked at before it is switched on, and for nothing else.
            !$this->config->enabled && $operation !== CarrierOperation::CheckAccount => OperationMode::Closed,
            $operation->makesABooking() && $this->row?->isStopped() === true => OperationMode::Closed,
            $row !== null => $row->mode,
            $this->stoodBefore => $this->modeAsBefore($operation),
            default => OperationMode::Closed,
        };
    }

    /** The road of this account and service with its three facts, and whether it is open today. */
    public function road(?string $from, ?string $to, ?string $service = null): RoadAnswer
    {
        $from = strtoupper(trim((string) $from));
        $to = strtoupper(trim((string) $to));
        if ($from === '' || $to === '') {
            return new RoadAnswer(
                from: $from, to: $to, termsSay: null, proved: null, chosen: null, isOpen: false, takesCash: false,
                reasons: [$this->reason($from === '' ? 'it_is_not_known_from_which_country_the_goods_leave' : 'it_is_not_known_to_which_country_the_parcel_goes', $from === '' ? 'write_down_where_the_goods_lie' : 'complete_the_address')],
            );
        }

        $rows = $this->roads->where('from_country', $from)->where('to_country', $to);
        $documented = $this->row === null ? null : $this->describes?->road($this->row->branch, $from, $to, $service);
        $terms = $this->fact($rows, 'terms_say', $service) ?? ($documented === null ? null : true);
        $proved = $this->fact($rows, 'is_proved', $service);
        $chosen = $this->fact($rows, 'is_chosen', $service);
        $road = $from . ' → ' . $to;

        $isAsBefore = $this->stoodBefore && $chosen === null && $terms !== false && $proved !== false;
        $reasons = match (true) {
            !$isAsBefore => $this->whyTheRoadIsShut($terms, $proved, $chosen, $this->isWithinItsDays($rows, $service), $road),
            ProviderRouteSupport::serves($this->account->provider, $from, $to) => [],
            default => [$this->reason('this_account_does_not_serve_this_road', 'open_the_road_for_the_account', ['road' => $road])],
        };
        $cashReasons = $reasons !== [] ? $reasons : $this->whyNoCash($rows, $service, $documented?->cash, $from, $to, $road);

        return new RoadAnswer(
            from: $from, to: $to, termsSay: $terms, proved: $proved, chosen: $chosen, isOpen: $reasons === [], takesCash: $cashReasons === [], isAsBefore: $isAsBefore,
            mostCash: $this->value($rows, 'most_cash', $service), cashCurrency: $this->value($rows, 'cash_currency', $service) ?? $this->row?->cash_currency,
            reasons: $reasons, cashReasons: $cashReasons,
        );
    }

    /** @return list<Reason> */
    private function whyTheRoadIsShut(?bool $terms, ?bool $proved, ?bool $chosen, bool $isWithinItsDays, string $road): array
    {
        $with = ['road' => $road];

        return array_values(array_filter([
            $terms === true ? null : $this->reason($terms === false ? 'the_terms_of_the_company_do_not_have_this_road' : 'no_document_of_the_company_names_this_road', 'write_down_the_document_that_names_the_road', $with),
            $proved === true ? null : $this->reason($proved === false ? 'this_road_was_refused_on_this_account' : 'this_road_is_not_proved_on_this_account', 'prove_the_road_on_the_account', $with),
            $chosen === true ? null : $this->reason($chosen === false ? 'the_owner_closed_this_road' : 'the_owner_did_not_open_this_road', 'open_the_road_for_the_account', $with),
            $isWithinItsDays ? null : $this->reason('the_days_this_road_was_agreed_for_are_over_or_not_begun', 'write_down_the_new_days_of_the_road', $with),
        ]));
    }

    /** @param Collection<int, CarrierAccountRoad> $rows @return list<Reason> */
    private function whyNoCash(Collection $rows, ?string $service, ?bool $documented, string $from, string $to, string $road): array
    {
        $terms = $this->fact($rows, 'cash_terms_say', $service) ?? $documented;
        $proved = $this->fact($rows, 'cash_is_proved', $service);
        $chosen = $this->fact($rows, 'cash_is_chosen', $service);
        $isOpen = $this->stoodBefore && $chosen === null && $proved !== false && $terms !== false
            ? ProviderRouteSupport::collectsCashOn($this->account->provider, $from, $to)
            : $terms === true && $proved === true && $chosen === true;

        if (!$isOpen) {
            return [$this->reason('this_account_collects_no_cash_on_this_road', 'open_cash_on_this_road_or_offer_another_way_to_pay', ['road' => $road])];
        }

        return $this->stoodBefore || $this->isVerifiedForCash($service) ? [] : [$this->reason('it_is_not_proved_that_this_account_pays_out_its_cash', 'prove_cash_at_the_door_and_give_it_to_the_account')];
    }

    /** @param Collection<int, CarrierAccountRoad> $rows */
    private function isWithinItsDays(Collection $rows, ?string $service): bool
    {
        return $this->speaking($rows, $service)->every(static fn (CarrierAccountRoad $row): bool => !$row->valid_from?->isFuture() && !$row->valid_until?->copy()->endOfDay()->isPast());
    }

    /**
     * One fact, said of the service or of the whole account. A "no" of either stands: what is closed for the account is closed for each of its services.
     *
     * @param Collection<int, CarrierAccountRoad|CarrierAccountRole> $rows
     */
    private function fact(Collection $rows, string $fact, ?string $service): ?bool
    {
        $said = $this->speaking($rows, $service)->pluck($fact)->filter(static fn (?bool $value): bool => $value !== null);

        return $said->isEmpty() ? null : !$said->containsStrict(false);
    }

    /** @param Collection<int, CarrierAccountRoad> $rows */
    private function value(Collection $rows, string $column, ?string $service): ?string
    {
        $said = $this->speaking($rows, $service)->sortByDesc('service')->pluck($column)->first(static fn (mixed $value): bool => $value !== null);

        return $said === null ? null : (string) $said;
    }

    /** @return Collection<int, CarrierAccountRoad|CarrierAccountRole> the rows of the whole account and, beside them, those of this service */
    private function speaking(Collection $rows, ?string $service): Collection
    {
        return $rows->whereIn('service', array_unique(['', (string) $service]));
    }

    private function modeAsBefore(CarrierOperation $operation): OperationMode
    {
        return match (true) {
            !$operation->isWrite() => OperationMode::ReadOnly,
            !$operation->makesABooking() => OperationMode::ByItself,
            !$this->config->bool('dispatch_enabled') => OperationMode::Closed,
            $this->config->bool('dry_run', true) => OperationMode::Simulated,
            $this->config->bool('auto_dispatch') => OperationMode::ByItself,
            default => OperationMode::AfterApproval,
        };
    }

    /** @param array<string, string> $with */
    private function reason(string $key, string $repair, array $with = []): Reason
    {
        return new Reason(key: $key, with: ['account' => $this->name()] + $with, repairKey: $repair);
    }
}
