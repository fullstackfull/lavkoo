<?php

namespace App\Services\DirectSupply\Support;

use App\Services\OperationalCosts\Sales\SaleDocument;
use App\Services\OperationalCosts\Sales\SaleDocumentReader;
use Illuminate\Support\Facades\DB;

/** The market and the company a sale belongs to, as the order or the account of the channel keeps them; and the sale an order of the shop stands for. */
class WhoseSale
{
    public function __construct(private readonly SaleDocumentReader $sales)
    {
    }

    /** @return array{country: string, company: ?int} */
    public function of(SaleDocument $sale): array
    {
        $row = $sale->subjectType === SaleDocument::SUBJECT_CHANNEL_ORDER
            ? DB::table('sales_channel_accounts')->where('id', $sale->accountId)->first()
            : DB::table('orders')->where('id', $sale->orderId)->first();
        $company = $row->legal_entity_id ?? null;

        return ['country' => (string) ($row->storefront_country ?? ''), 'company' => $company === null || (int) $company === 0 ? null : (int) $company];
    }

    /** An order of the shop that only carries an order of a channel is not a sale of its own: the channel's order is. */
    public function saleOfOrder(int $orderId): ?SaleDocument
    {
        $mappingId = DB::table('external_order_mappings')->where('order_id', $orderId)->value('id');

        return $mappingId === null ? $this->sales->forOrder(orderId: $orderId) : $this->sales->forChannelOrder(mappingId: (int) $mappingId);
    }

    public function read(string $saleType, int $saleId): ?SaleDocument
    {
        return match ($saleType) {
            SaleDocument::SUBJECT_ORDER => $this->saleOfOrder(orderId: $saleId),
            SaleDocument::SUBJECT_CHANNEL_ORDER => $this->sales->forChannelOrder(mappingId: $saleId),
            default => null,
        };
    }
}
