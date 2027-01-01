<?php

namespace App\Console\Commands;

use App\Enums\Odoo\TaxTreatment;
use App\Models\ExternalOrderMapping;
use App\Models\LegalEntity;
use App\Models\OdooTaxDecision;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Services\Odoo\Taxes\Sources\ChannelOrderTaxes;
use App\Services\Odoo\Taxes\Sources\OrderTaxes;
use App\Services\Odoo\Taxes\Sources\RefundTaxes;
use App\Services\Odoo\Taxes\TaxFile;
use App\Services\Odoo\Taxes\TaxSwitches;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/** Decides the tax of the sales and refunds of a period for the companies that have it on. Run twice, it adds nothing; it calls nobody and changes no document. */
class OdooTaxesDecideCommand extends Command
{
    private const DOCUMENTS_PER_READ = 200;

    protected $signature = 'odoo:taxes:decide
        {--from= : the first day a document was made on (default: seven days ago)}
        {--to= : the last day (default: today)}
        {--entity= : only this company}';

    protected $description = 'Decide the tax of the sales and refunds of a period, for the companies that have it switched on. Changes no document and calls nobody.';

    public function handle(TaxSwitches $switches, OrderTaxes $orders, ChannelOrderTaxes $sales, RefundTaxes $refunds): int
    {
        if (!TaxFile::isReady()) {
            $this->line('The tables of the taxes have not been migrated yet; nothing to do.');

            return self::SUCCESS;
        }
        $companies = LegalEntity::query()
            ->when($this->option('entity'), static fn ($query, $entity) => $query->whereKey((int) $entity))
            ->pluck('id')
            ->filter(static fn (int $id): bool => $switches->isOn(TaxSwitches::DECIDE, $id));
        if ($companies->isEmpty()) {
            $this->line('No company has the tax decision switched on; nothing to do.');

            return self::SUCCESS;
        }

        $period = [
            CarbonImmutable::parse($this->option('from') ?: now()->subDays(7)->toDateString())->startOfDay(),
            CarbonImmutable::parse($this->option('to') ?: now()->toDateString())->endOfDay(),
        ];
        $kept = ['decided' => 0, 'open' => 0];
        $tally = static function (Collection $rows) use (&$kept): void {
            $open = $rows->filter(static fn (OdooTaxDecision $row): bool => $row->treatment === TaxTreatment::NotDecided)->count();
            $kept['open'] += $open;
            $kept['decided'] += $rows->count() - $open;
        };

        Order::query()->with('details')->whereIn('legal_entity_id', $companies)->whereBetween('created_at', $period)
            ->chunkById(self::DOCUMENTS_PER_READ, static fn (Collection $chunk) => $chunk->each(static fn (Order $order) => $tally($orders->decide($order))));
        ExternalOrderMapping::query()->whereBetween('purchased_at', $period)
            ->whereIn('account_id', static fn ($query) => $query->select('id')->from('sales_channel_accounts')->whereIn('legal_entity_id', $companies))
            ->chunkById(self::DOCUMENTS_PER_READ, static fn (Collection $chunk) => $chunk->each(static fn (ExternalOrderMapping $sale) => $tally($sales->decide($sale))));
        RefundRequest::query()->where('status', 'refunded')->whereBetween('updated_at', $period)
            ->whereIn('order_id', static fn ($query) => $query->select('id')->from('orders')->whereIn('legal_entity_id', $companies))
            ->chunkById(self::DOCUMENTS_PER_READ, static fn (Collection $chunk) => $chunk->each(static fn (RefundRequest $refund) => $tally($refunds->correct($refund))));

        $this->line("{$kept['decided']} decided, {$kept['open']} open.");

        return self::SUCCESS;
    }
}
