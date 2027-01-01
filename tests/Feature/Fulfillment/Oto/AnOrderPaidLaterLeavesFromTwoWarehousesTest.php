<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Enums\OperationalCosts\CostComponent;
use App\Models\BnplAttemptOperation;
use App\Models\InventoryReservation;
use App\Models\OperationalCostEntry;
use App\Models\Order;
use App\Models\ProviderFulfillmentItem;
use App\Services\Fulfillment\CodPolicy;
use App\Services\Fulfillment\Depots\CountsToldToACarrier;
use App\Services\Fulfillment\Depots\MoneyOfACarrier;
use App\Services\Fulfillment\Depots\PromisesAtAPlace;
use App\Services\Fulfillment\Depots\StockInPlaces;
use App\Services\OperationalCosts\Invoices\InvoiceResult;
use App\Services\OperationalCosts\Invoices\InvoiceService;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\DrivesABnplPayment;

/**
 * One order paid in instalments, prepared in two warehouses, one line of it sent back. Every act is done twice, as a second click, a repeated notice and
 * a second reading would do it, and each figure is there once: what the provider of the instalments takes and gives back, its commission, the two ways
 * there, the one way back, and the units each place has promised.
 */
class AnOrderPaidLaterLeavesFromTwoWarehousesTest extends CarrierDeskTestCase
{
    use DrivesABnplPayment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildBnplSchema();
        Schema::hasColumn('orders', 'transaction_ref') || Schema::table('orders', static fn (Blueprint $table) => $table->string('transaction_ref')->nullable());
        $this->buyNowPayLaterIsPrepared();
        $this->aProvider()->willAnswer($this->done());
    }

    public function test_every_figure_of_it_is_there_once(): void
    {
        $order = $this->orderPaidLater(amount: '100.000');
        $this->switchOn(['writes_stock', 'reads_stock', 'reads_money', 'books_costs'], with: ['money_currency' => 'SAR']);
        $parcels = $places = [];
        foreach ([1 => 'RUH', 2 => 'JED'] as $product => $code) {
            $this->matchedProduct($product);
            $places[$product] = $this->place($code);
            app(CountsToldToACarrier::class)->tell($places[$product], $product, '', 10, by: 1);
            $parcels[$product] = $this->parcel('OT-' . $product, [$product => 2], orderId: $order->id);
        }

        $plan = app(CodPolicy::class)->plan($order, ProviderFulfillmentItem::query()->where('order_id', $order->id)->get());
        $this->assertFalse($plan->isCod);
        $this->assertSame([self::OTO => 0.0], $plan->codByProvider);

        foreach ([1, 2] as $again) {
            foreach ($parcels as $product => $parcel) {
                app(PromisesAtAPlace::class)->promiseParcel($places[$product], $parcel);
            }
        }
        $this->assertSame(4, (int) InventoryReservation::query()->sum('quantity'));

        $desk = app(BnplOrderDesk::class);
        [$taken, $givenBack] = [(string) Str::uuid(), (string) Str::uuid()];
        foreach ([1, 2] as $again) {
            $desk->capture($desk->open($order->refresh()), '100.000', $taken, by: 1);
        }
        foreach ([1, 2] as $again) {
            $desk->refund($desk->open($order->refresh()), '50.000', 'one line came back', $givenBack, by: 1);
        }
        $this->assertSame([['capture', 100.0], ['refund', 50.0]], BnplAttemptOperation::query()->orderBy('id')->get()->map(static fn ($done): array => [$done->operation->value ?? $done->operation, (float) $done->amount])->all());

        DB::table('return_shipments')->insert(['order_id' => $order->id, 'order_details_id' => $parcels[2]->items()->sole()->order_detail_id, 'product_id' => 2, 'qty' => 2, 'status' => 'received', 'received_at' => now(), 'created_at' => now()]);
        $this->assertSame(0, app(StockInPlaces::class)->of($places[1], 1)->unfit);
        $this->assertSame(2, app(StockInPlaces::class)->of($places[2], 2)->unfit);

        $this->charged('OT-1', 20, 'forward');
        $this->charged('OT-2', 22, 'forward');
        $this->charged('OT-2', 15, 'reverse');
        foreach ([1, 2, 3] as $again) {
            app(MoneyOfACarrier::class)->read(self::OTO, '', ...$this->days());
        }
        $this->assertSame([InvoiceResult::CREATED, InvoiceResult::DUPLICATE], [$this->commission('7.500'), $this->commission('7.500')]);

        $this->assertSame([
            [CostComponent::Shipping->value, $parcels[1]->id, 20.0], [CostComponent::Shipping->value, $parcels[2]->id, 22.0], [CostComponent::ReturnFee->value, $parcels[2]->id, 15.0], [CostComponent::PaymentGateway->value, null, 7.5],
        ], OperationalCostEntry::query()->where('is_effective', true)->orderBy('id')->get()
            ->map(static fn (OperationalCostEntry $entry): array => [$entry->cost_component->value ?? $entry->cost_component, $entry->subject_type === 'shipment' ? (int) $entry->subject_id : null, (float) $entry->amount])->all());
        $this->assertSame('100.000', number_format((float) $order->refresh()->order_amount, 3, '.', ''));
    }

    private function orderPaidLater(string $amount): Order
    {
        $promise = $this->anAuthorisedAttempt($amount, 'SAR', ['released_at' => now(), 'hook_completed_at' => now(), 'hook_attempts' => 1]);
        DB::table('payment_requests')->where('id', $promise->payment_request_id)->update(['payment_amount' => $amount, 'currency_code' => 'SAR', 'is_paid' => 1, 'transaction_id' => $promise->provider_reference]);
        DB::table('orders')->insert(['id' => 300, 'customer_id' => 1, 'order_status' => 'confirmed', 'payment_status' => 'paid', 'payment_method' => $promise->provider, 'transaction_ref' => $promise->provider_reference, 'order_amount' => $amount, 'created_at' => now(), 'updated_at' => now()]);

        return Order::withoutGlobalScopes()->findOrFail(300);
    }

    private function charged(string $order, float $amount, string $way): void
    {
        $this->oto->lists['']['credit'][] = ['ID' => count($this->oto->lists['']['credit'] ?? []) + 1, 'orderID' => $order, 'transactionType' => 'dcFee', 'chargingType' => 'charge', 'shipmentType' => $way, 'status' => 'booked', 'amount' => $amount, 'transactionDate' => '2026-12-10 10:00:00'];
    }

    private function commission(string $amount): string
    {
        $told = app(InvoiceService::class)->create([
            'kind' => 'service', 'party_type' => 'payment_gateway', 'provider_code' => 'tabby', 'party_name' => 'The provider of the instalments', 'invoice_number' => 'FEES-12',
            'invoice_date' => '2026-12-31', 'currency' => 'SAR', 'total' => $amount,
        ], [['cost_component' => CostComponent::PaymentGateway->value, 'amount' => $amount]], adminId: 1);
        $told->result === InvoiceResult::CREATED && app(InvoiceService::class)->approve($told->invoice, 1);

        return $told->result;
    }
}
