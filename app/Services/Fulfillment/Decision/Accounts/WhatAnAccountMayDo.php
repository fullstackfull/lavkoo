<?php

namespace App\Services\Fulfillment\Decision\Accounts;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowFarDocumented;
use App\Enums\Fulfillment\OperationMode;
use App\Models\CarrierAccountOperation;
use App\Models\CarrierAccountRoad;
use App\Models\CarrierAccountRole;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\ProviderRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Where the owner gives an account its roles, sets how far an operation goes, and opens or closes a road. Every change is written down with who made it.
 *
 * What a document says and what a contract proves are written by themselves and choose nothing. What cannot be is refused with its reason, and is never kept
 * as a wish.
 */
final readonly class WhatAnAccountMayDo
{
    private const ROAD_FACTS = [
        'terms_say', 'terms_source', 'terms_version', 'terms_read_on', 'is_proved', 'proof', 'proved_on', 'proved_by', 'valid_from', 'valid_until',
        'cash_terms_say', 'cash_is_proved', 'cash_proof', 'cash_currency', 'most_cash',
    ];

    public function __construct(private ProviderRegistry $registry, private StandingOfAccounts $standing, private DecisionRecords $records, private AuditLogger $audit)
    {
    }

    /** @throws NotAllowed where the company does not offer the role or its contract does not have it */
    public function giveRole(AccountOfACompany $account, CarrierRole $role, bool $isGiven, ?string $service = null, ?int $by = null): void
    {
        $this->mustKnowService($account, $service);
        $why = $isGiven ? $this->standing->of($account)->whyRoleCannotBeChosen($role, $service) : null;
        if ($why !== null) {
            throw new NotAllowed([$why]);
        }
        $this->write(CarrierAccountRole::class, $account, $service, ['role' => $role->value], ['is_chosen' => $isGiven, 'chosen_by' => $by], 'integration.carrier_role_chosen');
    }

    /** What the contract of the account says of a role, with where the proof is kept. */
    public function proveRole(AccountOfACompany $account, CarrierRole $role, bool $isProved, string $proof, string $on, ?string $service = null, ?int $by = null): void
    {
        $this->mustKnowService($account, $service);
        $this->write(
            CarrierAccountRole::class, $account, $service, ['role' => $role->value],
            ['is_proved' => $isProved, 'proof' => $proof, 'proved_on' => $on, 'proved_by' => $by], 'integration.carrier_role_proved',
        );
    }

    /** @throws NotAllowed where the operation is written in no document of the company, or cannot be set to this */
    public function setMode(AccountOfACompany $account, CarrierOperation $operation, OperationMode $mode, ?string $service = null, ?int $by = null): void
    {
        $this->mustKnowService($account, $service);
        if (!in_array($mode, $operation->modes(), true)) {
            throw new NotAllowed([new Reason(key: 'this_operation_cannot_be_set_to_this', with: ['operation' => translate($operation->labelKey())], repairKey: 'choose_another_mode')]);
        }
        $describes = $this->registry->describe($account->provider);
        $documented = $describes?->operation($operation, $service);
        // A rehearsal leaves nothing, so it may be tried before the documents are there.
        $isReal = !in_array($mode, [OperationMode::Closed, OperationMode::Simulated], true);
        if ($isReal && $describes !== null && $documented?->state !== HowFarDocumented::Documented) {
            throw new NotAllowed([new Reason(key: 'no_document_of_the_company_describes_this_operation', with: ['operation' => translate($operation->labelKey())], repairKey: 'ask_the_company_for_its_documents')]);
        }
        $this->write(CarrierAccountOperation::class, $account, $service, ['operation' => $operation->value], ['mode' => $mode->value, 'updated_by' => $by], 'integration.carrier_operation_set');
    }

    /**
     * What is known of a road: what the terms say with their source, what was proved on the account, its days, and the same of cash. It opens nothing.
     *
     * @param array<string, mixed> $facts of `ROAD_FACTS`
     */
    public function writeRoad(AccountOfACompany $account, string $from, string $to, array $facts, ?string $service = null): void
    {
        $unknown = array_diff(array_keys($facts), self::ROAD_FACTS);
        if ($unknown !== []) {
            throw new InvalidArgumentException('A road has no such fact: ' . implode(', ', $unknown));
        }
        $this->onRoad($account, $from, $to, $service, $facts, 'integration.carrier_road_written');
    }

    /** The owner opens or closes a road. Opened, it still waits for the other two facts; closed, nothing opens it again but the owner. */
    public function chooseRoad(AccountOfACompany $account, string $from, string $to, bool $isOpen, ?string $service = null, ?int $by = null): void
    {
        $this->onRoad($account, $from, $to, $service, ['is_chosen' => $isOpen, 'chosen_by' => $by], 'integration.carrier_road_chosen');
    }

    public function chooseCash(AccountOfACompany $account, string $from, string $to, bool $isOpen, ?string $service = null, ?int $by = null): void
    {
        $this->onRoad($account, $from, $to, $service, ['cash_is_chosen' => $isOpen, 'chosen_by' => $by], 'integration.carrier_cash_chosen');
    }

    /** @param array<string, mixed> $facts */
    private function onRoad(AccountOfACompany $account, string $from, string $to, ?string $service, array $facts, string $action): void
    {
        $this->mustKnowService($account, $service);
        [$from, $to] = array_map(static fn (string $country): string => strtoupper(trim($country)), [$from, $to]);
        if (preg_match('/^[A-Z]{2}:[A-Z]{2}$/', $from . ':' . $to) !== 1) {
            throw new InvalidArgumentException('A road is two countries, each by its two letters. "Everywhere" is not a road of an account.');
        }
        $this->write(CarrierAccountRoad::class, $account, $service, ['from_country' => $from, 'to_country' => $to], $facts, $action);
    }

    /**
     * @param class-string<Model> $model
     * @param array<string, string> $which
     * @param array<string, mixed> $said
     */
    private function write(string $model, AccountOfACompany $account, ?string $service, array $which, array $said, string $action): void
    {
        $this->records->begin();
        $which += ['provider' => $account->provider, 'account_id' => $account->id, 'service' => (string) $service];

        DB::transaction(function () use ($model, $which, $said, $action): void {
            $row = $model::query()->where($which)->lockForUpdate()->first();
            $before = $row?->only(array_keys($said)) ?? [];
            // Two people at once meet on the unique key, and the second of them writes over a row that is there.
            $row = $model::query()->updateOrCreate($which, $said);
            $this->audit->record(action: $action, subject: ['type' => $row->getTable(), 'id' => $row->getKey()], before: $before, after: $which + $said);
        });
    }

    private function mustKnowService(AccountOfACompany $account, ?string $service): void
    {
        $describes = $this->registry->describe($account->provider);
        if ($service !== null && $describes !== null && !$describes->knowsService($service)) {
            throw new InvalidArgumentException("'{$account->provider}' has no service '{$service}'.");
        }
    }
}
