<?php

namespace Tests\Feature\Security;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\PaymentMode;
use App\Enums\Fulfillment\ProviderCode;
use App\Http\Controllers\Admin\Fulfillment\ProviderFulfillmentController;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Services\Approvals\GuardedAction;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\TellsHowACriticalChangeWaits;

/**
 * l:333, "stock release ... needs dual approval": a shipment a person sends to the warehouse by hand.
 *
 * The change of the storyline sends a cancelled shipment again. The two other steps after which goods leave, letting a held shipment go and sending
 * one the carrier never received, wait in the same way; the steps that only write down what became of a shipment ask nothing new.
 */
class AShipmentSentByHandWaitsForASecondPersonTest extends FulfillmentTestCase
{
    use BuildsAuditLogTable;
    use TellsHowACriticalChangeWaits;

    private const FIRST_ADMIN = 1;

    private const POLICY = 'second_approver_for_stock_releases';

    private int $asker;

    private ProviderFulfillment $shipment;

    private ProviderFulfillment $otherShipment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->letTheAdministratorsIn();
        $this->buildAuditLogTable();
        $this->shipment = $this->aShipment(order: 100, status: FulfillmentStatus::Cancelled);
        $this->otherShipment = $this->aShipment(order: 101, status: FulfillmentStatus::Cancelled);
        $this->asker = $this->anotherMaster();
    }

    /** @return array<string, string> */
    protected function whatItAlwaysAsked(): array
    {
        return ['reason' => self::WHY];
    }

    /** @return array<string, string> */
    protected function theProof(): array
    {
        return $this->theirPassword() + $this->whatItAlwaysAsked();
    }

    /** @return array<string, string> */
    protected function theProofAndTheReason(): array
    {
        return $this->theProof();
    }

    /** @return array<string, string> */
    protected function theProofWithoutAReason(): array
    {
        return $this->theirPassword();
    }

    protected function makeTheChange(array $typed): string
    {
        return $this->step(shipment: $this->shipment, step: 'redispatch', typed: $typed);
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->step(shipment: $this->otherShipment, step: 'redispatch', typed: $typed);
    }

    protected function theChangeIsMade(): bool
    {
        return $this->isSentAgain(shipment: $this->shipment);
    }

    protected function theOtherChangeIsMade(): bool
    {
        return $this->isSentAgain(shipment: $this->otherShipment);
    }

    protected function undoTheChange(): void
    {
        ProviderFulfillmentItem::where('order_id', $this->shipment->order_id)
            ->update(['provider_fulfillment_id' => $this->shipment->id, 'status' => ProviderFulfillmentItem::STATUS_ROUTED]);
    }

    protected function theShopAsksASecondPerson(): void
    {
        $this->theShopSets(self::POLICY, 1);
    }

    protected function theOneWhoAsks(): int
    {
        return $this->asker;
    }

    protected function theSecondPerson(): int
    {
        return self::FIRST_ADMIN;
    }

    /** @return array<string, array{0: string, 1: FulfillmentStatus}> */
    public static function everyStepAfterWhichGoodsLeave(): array
    {
        return [
            'one that was held' => ['release', FulfillmentStatus::Held],
            'one the carrier never received' => ['confirm-not-created', FulfillmentStatus::ReconcilePending],
            'one that was cancelled' => ['redispatch', FulfillmentStatus::Cancelled],
        ];
    }

    #[DataProvider('everyStepAfterWhichGoodsLeave')]
    public function test_every_step_after_which_goods_leave_waits(string $step, FulfillmentStatus $status): void
    {
        $this->askForThePasswordAgain();
        $this->theShopAsksASecondPerson();
        $shipment = $this->aShipment(order: 102, status: $status);
        $take = fn (): array => $this->whatWasStoredBy(statements: $this->statementsOf(fn () => $this->step(shipment: $shipment, step: $step, typed: $this->theProof())));

        $this->assertSame([], $take(), 'the first attempt sends nothing and writes nothing about the shipment');
        $request = $this->theLastRequest();
        $this->assertSame(
            [GuardedAction::StockRelease->workflow(), '#102', 'SA', self::WHY],
            [$request->workflow, $request->payload['about'], $request->country, $request->request_note],
        );

        $this->approvedBy(self::FIRST_ADMIN);
        $this->assertNotSame([], $take(), 'once a second person agreed, the step is taken');
        $this->assertNotNull($request->fresh()->used_at);
    }

    /** Every step the page offers either sends goods and waits, or is named here as one that does not. */
    public function test_the_steps_that_only_write_down_what_became_of_a_shipment_ask_for_neither(): void
    {
        $writeDown = array_values(array_diff(ProviderFulfillmentController::ACTIONS, ProviderFulfillmentController::SENDS_GOODS));
        $this->assertSame(['link', 'mark-delivered', 'mark-cancelled', 'cancel', 'refresh'], $writeDown, 'a new step is either guarded or added here');
        $this->askForThePasswordAgain();
        $this->theShopAsksASecondPerson();
        $shipment = $this->aShipment(order: 102, status: FulfillmentStatus::InTransit);

        $this->step(shipment: $shipment, step: 'mark-delivered', typed: ['reason' => 'The carrier confirmed it']);

        $this->assertSame(FulfillmentStatus::Delivered, $shipment->refresh()->status);
        $this->assertSame(0, $this->howManyRequests());
    }

    private function aShipment(int $order, FulfillmentStatus $status): ProviderFulfillment
    {
        $provider = ProviderCode::TorodPoint;
        DB::table('products')->where('id', $order)->exists() || $this->makeProduct($order, $provider);
        $this->makeOrder($order);
        $this->addLine($order, $order, 1, 60, $provider);
        $shipment = ProviderFulfillment::create([
            'reference' => $order . '-TP1', 'order_id' => $order, 'provider' => $provider->value, 'generation' => 1, 'idempotency_key' => hash('sha256', (string) $order),
            'status' => $status, 'hold_reason' => $status === FulfillmentStatus::Held ? HoldReason::CITY_UNMAPPED : null, 'payment_mode' => PaymentMode::Prepaid,
            'provider_reference' => $status === FulfillmentStatus::InTransit ? 'WH-1' : null,
        ]);
        ProviderFulfillmentItem::where('order_id', $order)->update(['provider_fulfillment_id' => $shipment->id, 'status' => ProviderFulfillmentItem::STATUS_ROUTED]);

        return $shipment;
    }

    /** @param array<string, string> $typed */
    private function step(ProviderFulfillment $shipment, string $step, array $typed): string
    {
        return $this->toldBy($this->signedInAs($this->asker)->post(route('admin.fulfillment-providers.fulfillments.action', ['id' => $shipment->id, 'action' => $step]), $typed));
    }

    private function isSentAgain(ProviderFulfillment $shipment): bool
    {
        return ProviderFulfillmentItem::where('order_id', $shipment->order_id)->value('provider_fulfillment_id') !== $shipment->id;
    }
}
