<?php

namespace App\Services\DirectSupply;

use App\Enums\DirectSupply\DirectOrderState;
use App\Enums\DirectSupply\GoodsSource;
use App\Models\DirectOrderLine;
use App\Models\SupplySource;
use App\Services\AuditLogger;
use App\Services\DirectSupply\Support\SupplyRefusal;
use App\Services\OperationalCosts\Sales\SaleDocument;
use App\Services\OperationalCosts\Sales\SaleLine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Says for each line of a sale where its goods come from. One line has one source, and it is not changed once a supplier was asked for it. */
class SourcesOfLines
{
    public const BY_A_PERSON = 'person';
    public const BY_A_PARCEL = 'parcel';

    public function __construct(
        private readonly SupplyAgreements $agreements,
        private readonly AuditLogger $audit,
    ) {
    }

    public function say(SaleDocument $sale, SaleLine $line, GoodsSource $source, ?int $supplierId, ?int $adminId, string $from = self::BY_A_PERSON, ?string $providerCode = null, ?string $note = null): SupplySource
    {
        $agreement = null;
        if ($source === GoodsSource::SupplierDirect) {
            $agreement = $this->agreements->answering(sale: $sale, supplierId: $supplierId, providerCode: $providerCode) ?? throw new SupplyRefusal('no_agreement');
        }

        return DB::transaction(function () use ($sale, $line, $source, $agreement, $adminId, $from, $note): SupplySource {
            $kept = SupplySource::query()->where('line_type', $line->targetType)->where('line_id', $line->targetId)->lockForUpdate()->first();
            $wanted = $source->parties() + [
                'source' => $source->value,
                'supplier_id' => $agreement?->supplier_id,
                'agreement_id' => $agreement?->id,
                'role' => $agreement?->role,
                'commission_percent' => $agreement?->commission_percent,
            ];
            if ($kept !== null && $kept->source === $source->value && $kept->supplier_id === $wanted['supplier_id']) {
                return $kept;
            }
            if ($kept !== null && $this->supplierWasAsked($line)) {
                throw new SupplyRefusal('supplier_was_asked');
            }
            $before = $kept?->only(['source', 'supplier_id', 'role']);
            $kept ??= new SupplySource(['line_type' => $line->targetType, 'line_id' => $line->targetId]);
            $kept->forceFill($wanted + [
                'sale_type' => $sale->subjectType,
                'sale_id' => $sale->subjectId,
                'order_id' => $sale->orderId,
                'external_order_mapping_id' => $sale->mappingId,
                'product_id' => $line->productId,
                'decided_from' => $from,
                'decided_by' => $adminId,
                'note' => $note,
            ])->save();
            $this->audit->record(action: 'direct_supply.source_said', subject: $kept, before: $before, after: $kept->only(['source', 'supplier_id', 'role']), context: ['line' => $line->targetType . ':' . $line->targetId]);

            return $kept;
        }, attempts: 3);
    }

    /** @return Collection<string, SupplySource> by `type:id` of the line */
    public function of(SaleDocument $sale): Collection
    {
        return SupplySource::query()->where('sale_type', $sale->subjectType)->where('sale_id', $sale->subjectId)->with('supplier')->orderBy('id')->get()
            ->keyBy(static fn (SupplySource $source): string => $source->line_type . ':' . $source->line_id);
    }

    private function supplierWasAsked(SaleLine $line): bool
    {
        return DirectOrderLine::query()->where('line_type', $line->targetType)->where('line_id', $line->targetId)
            ->whereHas('directOrder', static fn ($order) => $order->where('state', '!=', DirectOrderState::CalledOff->value))->exists();
    }
}
