<?php

namespace App\Services\Advertising\Houses;

use Illuminate\Http\Client\Response;

/** A house the shop advertises with, as its server is told of a sale. */
interface AdHouse
{
    /** The word its row in `analytic_scripts` goes by. */
    public function type(): string;

    /**
     * @param array{id: string, order: string, value: float, currency: string, items: list<array{id: string, quantity: int}>} $sale
     * @param array<string, string|null> $marks what the browser of the buyer carried of the houses
     */
    public function tell(array $sale, array $marks, int $at, string $number, string $key): Response;

    public function hasTakenIt(Response $answer): bool;
}
