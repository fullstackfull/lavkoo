<?php

namespace App\Providers\Odoo;

use App\Models\CancellationReturn;
use App\Models\MyFatoorahRefund;
use App\Models\Order;
use App\Models\OrderEditHistory;
use App\Models\OrderStatusHistory;
use App\Models\PaymentAttemptRefund;
use App\Models\RefundRequest;
use App\Models\RefundTransaction;
use App\Services\Odoo\Documents\Choices\OpenChoices;
use App\Services\Odoo\Documents\Contracts\SaysTheTaxOfALine;
use App\Services\Odoo\Documents\Corrections\TellsCreditNotes;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Dues\TellsDues;
use App\Services\Odoo\Documents\Dues\TellsPayouts;
use App\Services\Odoo\Documents\Entries\TellsEntries;
use App\Services\Odoo\Documents\Hearing\HearsInvoices;
use App\Services\Odoo\Documents\Hearing\HearsPayments;
use App\Services\Odoo\Documents\Invoicing\TaxFromTheDesk;
use App\Services\Odoo\Documents\Invoicing\TellsInvoices;
use App\Services\Odoo\Documents\Matching\OrdersToMatch;
use App\Services\Odoo\Documents\Matching\TillDaysToMatch;
use App\Services\Odoo\Contracts\RunsByTheClock;
use App\Services\Odoo\Documents\OnTheClock;
use App\Services\Odoo\Documents\Payments\TellsPayments;
use App\Services\Odoo\Documents\Payments\TellsRefunds;
use App\Services\Odoo\Documents\Payments\TellsTopUps;
use App\Services\Odoo\Documents\Recording\RecordsMoney;
use App\Services\Odoo\Documents\Register\DocumentEvents;
use App\Services\Odoo\Documents\Register\EventsOfTheOtherParts;
use App\Services\Odoo\Documents\Register\FinancialEventRegister;
use App\Services\Odoo\Documents\Tills\TellsTillDays;
use App\Services\Odoo\Documents\Tills\TellsTillPayments;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: customer invoices, credit notes, payments, refunds, commissions, balances and the register of financial events. */
class DocumentsServiceProvider extends ServiceProvider
{
    /** @var list<class-string> */
    public array $singletons = [OpenChoices::class];

    public function register(): void
    {
        $this->app->tag([OnTheClock::class], RunsByTheClock::TAG);
        $this->app->tag([DocumentEvents::class], 'odoo.financial_events');
        $this->app->tag([TellsInvoices::class, TellsTillDays::class, TellsTillPayments::class, TellsCreditNotes::class, TellsPayments::class, TellsRefunds::class, TellsTopUps::class, TellsDues::class, TellsPayouts::class, TellsEntries::class], 'odoo.tells');
        $this->app->tag([DocumentWrites::class], 'odoo.writes');
        $this->app->tag([HearsInvoices::class, HearsPayments::class], 'odoo.hears');
        $this->app->tag([OrdersToMatch::class, TillDaysToMatch::class], 'odoo.matching');
        $this->app->bindIf(SaysTheTaxOfALine::class, TaxFromTheDesk::class);
        $this->app->bind(FinancialEventRegister::class, static fn (Application $app): FinancialEventRegister => new FinancialEventRegister(
            declared: $app->tagged('odoo.financial_events'),
            proposed: $app->make(EventsOfTheOtherParts::class),
        ));
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/documents.php'));

        $this->noteTheMoney();
    }

    /** The models whose writing moves the money of an order. What is written past them is found by the hourly look. Each answers at once while Odoo is off. */
    private function noteTheMoney(): void
    {
        $note = static fn (int|string|null $orderId) => app(RecordsMoney::class)->orderMoved(orderId: $orderId);
        Order::updated(static fn (Order $order) => $note($order->id));
        foreach ([OrderStatusHistory::class, OrderEditHistory::class, RefundRequest::class, RefundTransaction::class, CancellationReturn::class, MyFatoorahRefund::class] as $row) {
            $row::saved(static fn (Model $written) => $note($written->getAttribute('order_id')));
        }
        PaymentAttemptRefund::saved(static fn (PaymentAttemptRefund $refund) => app(RecordsMoney::class)->paymentMoved(paymentId: $refund->attempt?->payment_request_id));
    }
}
