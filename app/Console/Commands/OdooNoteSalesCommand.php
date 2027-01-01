<?php

namespace App\Console\Commands;

use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\StockAndOrders\Orders\RecordsSales;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Looks over the sales that moved lately, for what a writer of the shop changed without saying so. What was noted already is not noted twice. */
class OdooNoteSalesCommand extends Command
{
    protected $signature = 'odoo:note-sales {--hours=26 : how far back}';

    protected $description = 'Notes the sales that moved lately, for Odoo';

    private const AT_ONCE = 500;

    public function handle(Installation $installation, RecordsSales $records): int
    {
        if (!$installation->isOn()) {
            return self::SUCCESS;
        }
        $since = now()->subHours(max(1, (int) $this->option('hours')));
        DB::table('orders')->where('updated_at', '>=', $since)->select('id')->lazyById(self::AT_ONCE)->each(static fn (object $order) => $records->orderMoved($order->id));
        if (Schema::hasTable('external_order_mappings')) {
            DB::table('external_order_mappings')->where('external_updated_at', '>=', $since)->select('id')->lazyById(self::AT_ONCE)->each(static fn (object $order) => $records->channelOrderMoved($order->id));
        }

        return self::SUCCESS;
    }
}
