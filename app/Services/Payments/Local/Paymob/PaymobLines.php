<?php

namespace App\Services\Payments\Local\Paymob;

use App\Services\Payments\Bnpl\BnplPurchaseLine;
use App\Services\Payments\Engine\Data\ExactAmount;
use Illuminate\Support\Str;

/**
 * The lines of a payment, which Paymob requires to come to its amount.
 *
 * Every line is sent as one piece at the price of all its pieces, with their number in its name: the documentation does not say whether Paymob multiplies
 * by `quantity` before it adds up, and this way both readings come to the same. What the goods and their tax leave over is delivery and other charges.
 * Where they come to more than is paid, a coupon or free delivery took it off: Paymob names no line below zero, so it is taken off the goods, each by its
 * share, and the last coins go to the lines that lost most by the division.
 */
final class PaymobLines
{
    private const NAME_LENGTH = 50;

    /** @return list<array{name: string, amount: int, description: string, quantity: int}> */
    public static function ofOnePayment(string $name, ExactAmount $amount): array
    {
        return [self::line(name: $name, units: $amount->units, description: $name)];
    }

    /**
     * @param list<BnplPurchaseLine> $lines
     * @param string $tax what the customer reads for the tax
     * @param string $rest what they read for delivery and whatever else is left over
     *
     * @return list<array{name: string, amount: int, description: string, quantity: int}>
     */
    public static function ofABasket(array $lines, ExactAmount $amount, string $tax, string $rest): array
    {
        $units = static fn (string $figure): int => ExactAmount::of(amount: $figure, currency: $amount->currency, places: PaymobConnector::PLACES)->units;
        $goods = array_map(static fn (BnplPurchaseLine $line): int => $units($line->unitAmount) * $line->quantity, $lines);
        $taxUnits = array_sum(array_map(static fn (BnplPurchaseLine $line): int => $line->taxIsIncluded ? 0 : $units($line->taxAmount), $lines));
        $leftOver = $amount->units - array_sum($goods) - $taxUnits;

        if ($leftOver < 0) {
            [$goods, $taxUnits] = self::takenOff(goods: $goods, tax: $taxUnits, off: -$leftOver);
        }

        $sent = [];
        foreach ($lines as $position => $line) {
            $sent[] = self::line(name: $line->name . ($line->quantity > 1 ? ' × ' . $line->quantity : ''), units: $goods[$position], description: $line->reference);
        }
        $sent[] = self::line(name: $tax, units: $taxUnits, description: $tax);
        $sent[] = self::line(name: $rest, units: max(0, $leftOver), description: $rest);

        return array_values(array_filter($sent, static fn (array $line): bool => $line['amount'] > 0));
    }

    /**
     * @param list<int> $goods
     *
     * @return array{0: list<int>, 1: int}
     */
    private static function takenOff(array $goods, int $tax, int $off): array
    {
        $all = array_sum($goods);

        // More than the goods cost: nothing is left of them, and the rest comes off the tax.
        if ($off >= $all) {
            return [array_fill(0, count($goods), 0), $tax - ($off - $all)];
        }

        $shares = array_map(static fn (int $line): int => intdiv($line * $off, $all), $goods);
        $lost = array_map(static fn (int $line): int => ($line * $off) % $all, $goods);
        arsort($lost);

        foreach (array_slice(array_keys($lost), 0, $off - array_sum($shares)) as $position) {
            $shares[$position]++;
        }

        return [array_map(static fn (int $line, int $share): int => $line - $share, $goods, $shares), $tax];
    }

    /** @return array{name: string, amount: int, description: string, quantity: int} */
    private static function line(string $name, int $units, string $description): array
    {
        return ['name' => Str::limit($name, self::NAME_LENGTH, ''), 'amount' => $units, 'description' => Str::limit($description !== '' ? $description : $name, 255, ''), 'quantity' => 1];
    }
}
