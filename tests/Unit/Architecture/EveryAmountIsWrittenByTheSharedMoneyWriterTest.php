<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MoneyWritingCensus;
use Tests\TestCase;

/**
 * An amount is written with the decimals of its currency, by the helpers of app/Utils/currency.php and nothing else (F-045, the owner's decision of 2026-12-26).
 *
 * A place that writes one itself is caught here: an echo of an amount that calls no writer, a number_format() with a typed count of decimals, a script that
 * counts them or puts a dollar before a figure. What is not money, or is not read by a person, is in the reviewed list with its reason.
 */
final class EveryAmountIsWrittenByTheSharedMoneyWriterTest extends TestCase
{
    private const REVIEWED = __DIR__ . '/../../Fixtures/money/amounts-written-without-the-shared-writer.php';

    /** @return array<string, array{string, string}> */
    public static function censuses(): array
    {
        return [
            'an echo of a view' => ['echoes', 'echoesWithoutAWriter'],
            'a number_format() with typed decimals' => ['decimals', 'fixedDecimals'],
            'a script' => ['scripts', 'scripts'],
        ];
    }

    #[DataProvider('censuses')]
    public function test_every_place_that_writes_a_figure_itself_has_been_reviewed(string $list, string $census): void
    {
        $reviewed = $this->reviewed(list: $list);
        $found = $this->flat((new MoneyWritingCensus(base_path()))->{$census}());

        self::assertNotSame([], $found);
        self::assertSame([], $this->without($found, $reviewed), 'Write an amount with setCurrencySymbol(), webCurrencyConverter(), amountWithCode(), amountWithoutCode() or amountForAFile(). '
            . 'If it is not an amount of money, add it to the reviewed list with its reason.');
        self::assertSame([], $this->without($reviewed, $found), 'These places are gone: take them off the reviewed list.');
    }

    /** @return array<string, array{string, string, string}> */
    public static function offenders(): array
    {
        return [
            'a bare price' => ['resources/views/a.blade.php', '<b>{{ $product->unit_price }}</b>', 'echoesWithoutAWriter'],
            'a total of two decimals' => ['resources/views/a.blade.php', '<b>{{ number_format($order->order_amount, 2) }}</b>', 'fixedDecimals'],
            'a fee in a mail' => ['resources/themes/a.blade.php', "{!! \$data['delivery_fee'] !!}", 'echoesWithoutAWriter'],
            'a placeholder' => ['resources/views/a.blade.php', '<input placeholder="{{ $minimumAmount }}">', 'echoesWithoutAWriter'],
            'a closure that calls no writer' => ['resources/views/a.blade.php', '@php($money = fn ($x) => round($x)) {{ $money($row["amount"]) }}', 'echoesWithoutAWriter'],
            'a class' => ['app/A.php', '<?php return number_format((float) $sum, decimals: 2);', 'fixedDecimals'],
            'a script of a panel' => ['public/assets/back-end/js/a.js', 'price.toFixed(2)', 'scripts'],
            'a dollar' => ['public/assets/back-end/js/a.js', "'\$' + total", 'scripts'],
            'an axis of a chart' => ['public/assets/new/back-end/js/a.js', 'currencySymbol + value', 'scripts'],
        ];
    }

    #[DataProvider('offenders')]
    public function test_the_census_sees(string $file, string $source, string $census): void
    {
        self::assertCount(1, $this->flat($this->censusOf($file, $source)->{$census}()));
    }

    /** @return array<string, array{string}> */
    public static function writtenRight(): array
    {
        return [
            'the writer of the panels' => ['{{ setCurrencySymbol(amount: usdToDefaultCurrency(amount: $product->unit_price)) }}'],
            'the writer of the website' => ['{{ webCurrencyConverter(amount: $product->unit_price) }}'],
            'an amount beside its code' => ['{{ amountWithCode(amount: $row->net_amount, currencyCode: $row->currency) }}'],
            'a closure that calls one' => ['@php($money = fn ($x) => amountWithoutCode(amount: $x)) {{ $money($row["amount"]) }}'],
            'the value of a box' => ['<input value="{{ $prefill->price }}">'],
            'what is not an amount' => ['{{ $order->order_amount_note }} {{ $payout->reference }} {{ number_format($count) }}'],
            'a comment' => ['{{-- {{ $product->unit_price }} --}}'],
        ];
    }

    #[DataProvider('writtenRight')]
    public function test_the_census_leaves_alone(string $source): void
    {
        $census = $this->censusOf('resources/views/a.blade.php', $source);

        self::assertSame([], $census->echoesWithoutAWriter() + $census->fixedDecimals() + $census->scripts());
    }

    private function censusOf(string $file, string $source): MoneyWritingCensus
    {
        $root = sys_get_temp_dir() . '/money-census-' . bin2hex(random_bytes(6));
        mkdir(dirname($root . '/' . $file), recursive: true);
        file_put_contents($root . '/' . $file, $source);
        $this->beforeApplicationDestroyed(static fn () => app('files')->deleteDirectory($root));

        return new MoneyWritingCensus($root);
    }

    /** @return list<string> */
    private function reviewed(string $list): array
    {
        return $this->flat(array_merge_recursive(...array_values((require self::REVIEWED)[$list])));
    }

    /**
     * @param array<string, list<string>> $places
     * @return list<string>
     */
    private function flat(array $places): array
    {
        $flat = [];

        foreach ($places as $file => $expressions) {
            foreach ($expressions as $expression) {
                $flat[] = $file . ' :: ' . $expression;
            }
        }

        return $flat;
    }

    /**
     * The first list without the second, one for one: the same words twice in one file are two places.
     *
     * @param list<string> $places
     * @param list<string> $taken
     * @return list<string>
     */
    private function without(array $places, array $taken): array
    {
        foreach ($taken as $place) {
            $at = array_search($place, $places, true);

            if ($at !== false) {
                unset($places[$at]);
            }
        }

        return array_values($places);
    }
}
