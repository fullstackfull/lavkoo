<?php

namespace App\Console\Commands;

use App\Models\OdooSetAside;
use App\Models\ReturnShipment;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\StockAndOrders\Orders\LinesInOdoo;
use App\Services\Odoo\StockAndOrders\Orders\RecordsSales;
use App\Services\Odoo\StockAndOrders\Returns\RecordsReturns;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Looks over the sales that moved and the returns that came in lately, for what a writer of the shop changed without saying so. What was noted already is not noted twice. */
class OdooNoteSalesCommand extends Command
{
    protected $signature = 'odoo:note-sales {--hours=26 : how far back}';

    protected $description = 'Notes the sales that moved lately, for Odoo';

    private const AT_ONCE = 500;

    public function handle(Installation $installation, RecordsSales $records, RecordsReturns $returns): int
    {
        if (!$installation->isOn()) {
            return self::SUCCESS;
        }
        $since = now()->subHours(max(1, (int) $this->option('hours')));
        DB::table('orders')->where('updated_at', '>=', $since)->select('id')->lazyById(self::AT_ONCE)->each(static fn (object $order) => $records->orderMoved($order->id));
        if (Schema::hasTable('external_order_mappings')) {
            DB::table('external_order_mappings')->where('external_updated_at', '>=', $since)->select('id')->lazyById(self::AT_ONCE)->each(static fn (object $order) => $records->channelOrderMoved($order->id));
        }
        if (Schema::hasTable('return_shipments')) {
            ReturnShipment::withoutGlobalScopes()->whereIn('status', [ReturnShipment::STATUS_RECEIVED, ReturnShipment::STATUS_RESTOCKED])->where('updated_at', '>=', $since)
                ->lazyById(self::AT_ONCE)->each(static fn (ReturnShipment $return) => $returns->received(return: $return));
        }

        // Sent before its lines had names of their own: looked at once. Where a person has to name them there: once an hour, until it is done.
        $this->salesWithoutLines()->lazyById(self::AT_ONCE)->each(static fn (object $sale) => $records->linesWait(new LocalRef(type: $sale->local_type, id: $sale->local_id)));
        foreach (OdooSetAside::query()->where(['state' => OdooSetAside::OPEN, 'reason' => LinesInOdoo::NOT_MATCHED])->pluck('subject') as $subject) {
            [$type, $id] = explode(':', $subject, 2);
            $records->linesWait(new LocalRef(type: $type, id: $id), look: now()->utc()->format('ymdH'));
        }

        return self::SUCCESS;
    }

    private function salesWithoutLines(): Builder
    {
        return DB::table('odoo_links')->where('model', Refs::SALE)->select('id', 'local_type', 'local_id')->whereNotExists(
            static fn (Builder $line) => $line->from('odoo_links as line')->where('line.model', Refs::SALE_LINE)
                ->whereColumn('line.scope_id', 'odoo_links.scope_id')->whereColumn('line.local_type', 'odoo_links.local_type')->whereColumn('line.local_id', 'odoo_links.local_id'),
        );
    }
}
