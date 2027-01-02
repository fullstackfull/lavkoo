<?php

namespace App\Services\Refund;

use App\Services\OperationalCosts\Support\Money;

/** Whether money may be sent back through the gateway beside what the orders have on record as given another way ({@see MoneyGivenAnotherWay::judge()}). */
final readonly class MaySendBack
{
    /** The name it has in the session while the form is drawn again. */
    public const SHOWN = 'money_given_another_way';

    /**
     * @param string|null $refusal why not, as a key to translate, or null where it may
     * @param list<RecordedAnotherWay> $recorded what stands in the way, or nothing where it may go
     * @param list<RecordedAnotherWay> $corrected the records a person said were never handed over, and which have to be marked when the money is sent
     */
    public function __construct(public string $paymentId, public ?string $refusal = null, public array $recorded = [], public array $corrected = [], public ?NotHandedOver $said = null)
    {
    }

    public function isCorrectable(): bool
    {
        return $this->refusal !== MoneyGivenAnotherWay::IN_THE_WALLET;
    }

    /**
     * What the form shows when it is drawn again. It is kept in the session, so it is plain.
     *
     * @return array{payment: string, records: list<array{name: string, order: int, way: string, amount: float}>}
     */
    public function toShow(): array
    {
        return ['payment' => $this->paymentId, 'records' => array_map(static fn (RecordedAnotherWay $record): array => [
            'name' => $record->name, 'order' => $record->orderId, 'way' => $record->way, 'amount' => $record->amount->toFloat(),
        ], array_values(array_filter($this->recorded, static fn (RecordedAnotherWay $record): bool => !$record->isInTheWallet)))];
    }

    /** What the corrected records stood for, in the money of the payment: it is there to be sent again. */
    public function setFree(): Money
    {
        return Money::sum(array_map(static fn (RecordedAnotherWay $record): Money => $record->amount, $this->corrected));
    }
}
