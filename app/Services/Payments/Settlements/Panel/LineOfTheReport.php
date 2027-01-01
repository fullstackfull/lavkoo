<?php

namespace App\Services\Payments\Settlements\Panel;

use App\Services\OperationalCosts\Support\Money;

/** One line of the report. `attempts` and `waiting` are null where the engine cannot say them for what was asked. */
final readonly class LineOfTheReport
{
    /**
     * @param array<string, Money> $waitingFor what the undecided attempts ask for, by currency
     * @param array<string, array<string, Money|int>> $money by the currency it is settled in
     */
    public function __construct(
        public string $key,
        public ?int $attempts,
        public ?int $waiting,
        public array $waitingFor,
        public int $payments,
        public int $orders,
        public array $money,
    ) {
    }
}
