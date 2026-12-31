<?php

namespace App\Services\Marketplace;

use App\Models\Seller;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/** The rate of one seller instead of the one for all. Every change of it is written down with who made it, when, what stood before and what stands now. */
final class SellerCommission
{
    public const LEAST = 0;

    public const MOST = 100;

    /** What a form that sets the rate may send. Switched off, the rate for all counts and the figure is not read. */
    public const RULES = ['commission_status' => 'nullable|in:0,1', 'commission' => 'nullable|required_if:commission_status,1|numeric|min:' . self::LEAST . '|max:' . self::MOST];

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @param float|null $percentage nothing means that the rate for all sellers counts again */
    public function set(int|string $sellerId, ?float $percentage): void
    {
        DB::transaction(function () use ($sellerId, $percentage): void {
            $seller = Seller::query()->lockForUpdate()->find($sellerId);
            $before = $seller?->getRawOriginal('sales_commission_percentage');
            $before = $before === null ? null : (float) $before;
            if ($seller === null || $before === $percentage) {
                return;
            }

            $seller->update(['sales_commission_percentage' => $percentage]);
            $this->audit->record(
                action: 'commission.seller_rate_updated',
                subject: ['type' => 'seller', 'id' => $seller->id],
                before: ['percentage' => $before],
                after: ['percentage' => $percentage],
                context: ['rate_for_all' => (float) getWebConfig(name: 'sales_commission')],
            );
        });
    }
}
