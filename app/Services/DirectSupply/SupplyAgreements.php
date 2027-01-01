<?php

namespace App\Services\DirectSupply;

use App\Enums\DirectSupply\SupplyRole;
use App\Models\Admin;
use App\Models\Supplier;
use App\Models\SupplyAgreement;
use App\Services\AuditLogger;
use App\Services\DirectSupply\Support\SupplyRefusal;
use App\Services\DirectSupply\Support\SupplySwitches;
use App\Services\DirectSupply\Support\WhoseSale;
use App\Services\OperationalCosts\Sales\SaleDocument;
use App\Services\OperationalCosts\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Whether the shop buys and sells the goods of a supplier or only mediates, by contract, channel and time.
 *
 * An agreement speaks once a person approved it, and is never edited after that: another one takes its place from a day on. The one that says most about a sale answers for it;
 * where two say as much, neither does, and the sale waits for a person. The other side of an agreement is a supplier of the shop, never the page of a creator.
 */
class SupplyAgreements
{
    public const DRAFT = 'draft';
    public const APPROVED = 'approved';
    public const WITHDRAWN = 'withdrawn';

    public const SENT_BY = ['shop', 'odoo'];

    private const ANY_COMPANY = 0;

    /** What an agreement may narrow itself to, and the value that means "any". */
    private const NARROWS = ['provider_code' => '', 'sales_channel' => '', 'account_id' => 0, 'storefront_country' => '', 'legal_entity_id' => self::ANY_COMPANY];

    public function __construct(
        private readonly WhoseSale $whose,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @param array<string, mixed> $data */
    public function draft(array $data, ?int $adminId): SupplyAgreement
    {
        $role = SupplyRole::tryFrom((string) ($data['role'] ?? '')) ?? throw new SupplyRefusal('role_unknown');
        $supplier = Supplier::query()->ownedBy(null)->find((int) ($data['supplier_id'] ?? 0)) ?? throw new SupplyRefusal('supplier_unknown');
        $commission = Money::ofNullable($data['commission_percent'] ?? null);
        if ($role === SupplyRole::Mediates && ($commission === null || $commission->isNegative() || $commission->compareTo(100) > 0)) {
            throw new SupplyRefusal('commission_missing');
        }
        $sentBy = (string) ($data['request_sent_by'] ?? 'shop');
        if (!in_array($sentBy, self::SENT_BY, true) || ($sentBy === 'odoo' && !SupplySwitches::isOn(SupplySwitches::ODOO_SENDS))) {
            throw new SupplyRefusal('odoo_may_not_send');
        }
        $startsOn = CarbonImmutable::parse((string) $data['starts_on']);
        $endsOn = blank($data['ends_on'] ?? null) ? null : CarbonImmutable::parse((string) $data['ends_on']);
        if ($endsOn !== null && $endsOn->lt($startsOn)) {
            throw new SupplyRefusal('ends_before_it_starts');
        }

        $agreement = SupplyAgreement::create([
            'supplier_id' => $supplier->id,
            'provider_code' => trim((string) ($data['provider_code'] ?? '')),
            'sales_channel' => trim((string) ($data['sales_channel'] ?? '')),
            'account_id' => (int) ($data['account_id'] ?? 0),
            'storefront_country' => strtoupper(trim((string) ($data['storefront_country'] ?? ''))),
            'legal_entity_id' => (int) ($data['legal_entity_id'] ?? 0),
            'contract_ref' => $data['contract_ref'] ?? null,
            'role' => $role->value,
            'commission_percent' => $role === SupplyRole::Mediates ? $commission->toScale(4) : null,
            'request_sent_by' => $sentBy,
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $endsOn?->toDateString(),
            'status' => self::DRAFT,
            'note' => $data['note'] ?? null,
            'created_by' => $adminId,
        ]);
        $this->audit->record(action: 'direct_supply.agreement_drafted', subject: $agreement, context: ['agreement_id' => $agreement->id, 'supplier_id' => $supplier->id, 'role' => $role->value]);

        return $agreement;
    }

    public function approve(SupplyAgreement $agreement, ?int $adminId): SupplyAgreement
    {
        return DB::transaction(function () use ($agreement, $adminId): SupplyAgreement {
            // Every agreement of the supplier is held while one of them is approved, so that two people cannot approve two that contradict each other.
            Supplier::query()->whereKey($agreement->supplier_id)->lockForUpdate()->first();
            $held = SupplyAgreement::query()->lockForUpdate()->findOrFail($agreement->id);
            if ($held->status === self::APPROVED) {
                return $held;
            }
            if ($held->status !== self::DRAFT) {
                throw new SupplyRefusal('agreement_was_withdrawn');
            }
            if ($held->created_by !== null && $held->created_by === $adminId && Admin::query()->where('status', 1)->where('id', '!=', $adminId)->exists()) {
                throw new SupplyRefusal('another_person_approves');
            }
            if ($this->standsBeside($held)) {
                throw new SupplyRefusal('agreements_overlap');
            }
            $held->forceFill(['status' => self::APPROVED, 'approved_by' => $adminId, 'approved_at' => now()])->save();
            $this->audit->record(action: 'direct_supply.agreement_approved', subject: $held, context: ['agreement_id' => $held->id, 'by' => $adminId]);

            return $held;
        }, attempts: 3);
    }

    /** From now on it answers for no new sale. What was sold under it keeps the role it was sold under. */
    public function withdraw(SupplyAgreement $agreement, ?int $adminId): SupplyAgreement
    {
        if ($agreement->status !== self::WITHDRAWN) {
            $agreement->forceFill(['status' => self::WITHDRAWN, 'withdrawn_by' => $adminId, 'withdrawn_at' => now()])->save();
            $this->audit->record(action: 'direct_supply.agreement_withdrawn', subject: $agreement, context: ['agreement_id' => $agreement->id, 'by' => $adminId]);
        }

        return $agreement;
    }

    /** The agreement a sale stands under. Null where there is none; refused where two answer alike. */
    public function answering(SaleDocument $sale, ?int $supplierId = null, ?string $providerCode = null): ?SupplyAgreement
    {
        $whose = $this->whose->of(sale: $sale);
        $asked = [
            'sales_channel' => $sale->salesChannel,
            'account_id' => (int) $sale->accountId,
            'storefront_country' => $whose['country'],
            'legal_entity_id' => (int) $whose['company'],
        ];
        $agreements = $this->inForceOn($sale->occurredAt)
            ->when($supplierId !== null, static fn (Collection $rows): Collection => $rows->where('supplier_id', $supplierId))
            ->when($providerCode !== null, static fn (Collection $rows): Collection => $rows->where('provider_code', $providerCode))
            ->filter(static fn (SupplyAgreement $agreement): bool => collect($asked)->every(
                static fn (string|int $value, string $key): bool => $agreement->{$key} === self::NARROWS[$key] || $agreement->{$key} === $value,
            ));
        if ($agreements->isEmpty()) {
            return null;
        }
        $most = $agreements->max(fn (SupplyAgreement $agreement): int => $this->saysHowMuch($agreement));
        $answering = $agreements->filter(fn (SupplyAgreement $agreement): bool => $this->saysHowMuch($agreement) === $most);
        if ($answering->count() > 1) {
            throw new SupplyRefusal('two_agreements_answer');
        }

        return $answering->first();
    }

    /** @return Collection<int, SupplyAgreement> */
    private function inForceOn(CarbonInterface $day): Collection
    {
        return SupplyAgreement::query()->where('status', self::APPROVED)->whereDate('starts_on', '<=', $day->toDateString())
            ->where(static fn ($open) => $open->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day->toDateString()))->orderBy('id')->get();
    }

    private function saysHowMuch(SupplyAgreement $agreement): int
    {
        return count(array_filter(array_keys(self::NARROWS), static fn (string $key): bool => $agreement->{$key} !== self::NARROWS[$key]));
    }

    private function standsBeside(SupplyAgreement $agreement): bool
    {
        return SupplyAgreement::query()->where('status', self::APPROVED)->where('id', '!=', $agreement->id)
            ->where('supplier_id', $agreement->supplier_id)->where($agreement->only(array_keys(self::NARROWS)))
            ->when($agreement->ends_on !== null, static fn ($query) => $query->whereDate('starts_on', '<=', $agreement->ends_on->toDateString()))
            ->where(static fn ($open) => $open->whereNull('ends_on')->orWhereDate('ends_on', '>=', $agreement->starts_on->toDateString()))->exists();
    }
}
