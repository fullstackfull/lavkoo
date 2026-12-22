<?php

namespace App\Services\Marketplace;

/**
 * The lines of one order, settled so that together they are the order (d:146).
 *
 * The order works its commission out over everything it holds and settles it once; the books hold a sale and a commission per line. Where the books keep
 * whole coins, a line settled by itself wins or loses half a coin and the next line does the same: five lines of 12.345 dinars at 10% were charged 1.235
 * each, 6.175, beside an order, a payment and a wallet that say 6.173.
 *
 * So a line is given what it moves the settled total by. The lines then add up to the total settled once, no line is a whole coin away from its own share, and
 * a line that is charged nothing is given nothing. Where the books keep four decimals each line stands by itself, as it always did.
 */
final class LinesOfOneOrder
{
    private float $sold = 0;

    private float $charged = 0;

    public function __construct(private readonly SellerMoney $money)
    {
    }

    /** @return array{0: float, 1: float} what the books keep of the line's sale and of its commission */
    public function add(float $sale, float $commission, ?string $currency): array
    {
        if (!$this->money->isKeptInWholeCoins($currency)) {
            return [$this->money->kept(amount: $sale, currency: $currency), $this->money->kept(amount: $commission, currency: $currency)];
        }

        return [
            $this->movedBy(total: $this->sold, amount: $sale, currency: $currency),
            $this->movedBy(total: $this->charged, amount: $commission, currency: $currency),
        ];
    }

    private function movedBy(float &$total, float $amount, ?string $currency): float
    {
        $before = $this->money->kept(amount: $total, currency: $currency);
        $total += $amount;

        return $this->money->kept(amount: $this->money->kept(amount: $total, currency: $currency) - $before, currency: $currency);
    }
}
