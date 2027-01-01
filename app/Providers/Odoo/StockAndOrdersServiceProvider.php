<?php

namespace App\Providers\Odoo;

use App\Events\OrderChangedStatus;
use App\Models\Order;
use App\Models\OrderEditHistory;
use App\Models\OrderStatusHistory;
use App\Models\ReturnShipment;
use App\Services\Odoo\StockAndOrders\Fulfilment\DeliveriesFromOdoo;
use App\Services\Odoo\StockAndOrders\Fulfilment\TellsDeliveries;
use App\Services\Odoo\StockAndOrders\Matching\EventsOfStockAndOrders;
use App\Services\Odoo\StockAndOrders\Matching\OrdersToMatch;
use App\Services\Odoo\StockAndOrders\Orders\RecordsSales;
use App\Services\Odoo\StockAndOrders\Orders\SalesFromOdoo;
use App\Services\Odoo\StockAndOrders\Orders\TellsSales;
use App\Services\Odoo\StockAndOrders\Returns\RecordsReturns;
use App\Services\Odoo\StockAndOrders\Returns\ReturnsFromOdoo;
use App\Services\Odoo\StockAndOrders\Returns\TellsReturns;
use App\Services\Odoo\StockAndOrders\Stock\MovesFromOdoo;
use App\Services\Odoo\StockAndOrders\Stock\QuantsFromOdoo;
use App\Services\Odoo\StockAndOrders\Stock\StockPlaces;
use App\Services\Odoo\StockAndOrders\Support\StepsDeclared;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: stock, reservations, sales orders, fulfilment and physical returns. */
class StockAndOrdersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(StockPlaces::class);
        $this->app->tag([QuantsFromOdoo::class, MovesFromOdoo::class, SalesFromOdoo::class, DeliveriesFromOdoo::class, ReturnsFromOdoo::class], 'odoo.hears');
        $this->app->tag([TellsSales::class, TellsDeliveries::class, TellsReturns::class], 'odoo.tells');
        $this->app->tag([StepsDeclared::class], 'odoo.writes');
        $this->app->tag([EventsOfStockAndOrders::class], 'odoo.financial_events');
        $this->app->tag([OrdersToMatch::class], 'odoo.matching');
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/stock-and-orders.php'));

        $this->noteTheSales();

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('odoo:read-stock')->everyTenMinutes()->withoutOverlapping(30);
            $schedule->command('odoo:let-holds-go')->everyMinute()->withoutOverlapping(10);
            $schedule->command('odoo:note-sales')->hourlyAt(23)->withoutOverlapping(50);
        });
    }

    /** Every door through which an order moves ends in one of these. Each answers at once while Odoo is off. */
    private function noteTheSales(): void
    {
        $note = static fn (int|string $orderId) => app(RecordsSales::class)->orderMoved(orderId: $orderId);
        Event::listen(OrderChangedStatus::class, static fn (OrderChangedStatus $changed) => $note($changed->orderId));
        Order::updated(static fn (Order $order) => $note($order->id));
        OrderStatusHistory::created(static fn (OrderStatusHistory $history) => $note($history->order_id));
        OrderEditHistory::created(static fn (OrderEditHistory $edit) => $note($edit->order_id));
        ReturnShipment::updated(static function (ReturnShipment $return): void {
            if ($return->wasChanged('status') && in_array($return->status, [ReturnShipment::STATUS_RECEIVED, ReturnShipment::STATUS_RESTOCKED], true)) {
                app(RecordsReturns::class)->received(return: $return);
            }
        });
    }
}
