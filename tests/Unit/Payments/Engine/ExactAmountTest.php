<?php

namespace Tests\Unit\Payments\Engine;

use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ExactAmount;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ExactAmountTest extends TestCase
{
    /** @return array<string, array{string, string, int, int, int}> */
    public static function takenAsTheyAre(): array
    {
        return [
            'dirhams' => ['99.95', 'AED', 2, 1, 9995],
            'pounds of Egypt' => ['125.50', 'EGP', 2, 1, 12550],
            'dinars where the last place is a nought' => ['1.230', 'KWD', 3, 10, 1230],
            'dinars in thousandths' => ['1.234', 'KWD', 3, 1, 1234],
            'pounds of Syria in whole units' => ['125000.00', 'SYP', 0, 1, 125000],
            'an amount a float cannot hold' => ['4503599627370.97', 'AED', 2, 1, 450359962737097],
        ];
    }

    #[DataProvider('takenAsTheyAre')]
    public function testAnAmountTheProviderCountsIsToldAsItIs(string $amount, string $currency, int $places, int $step, int $units): void
    {
        $this->assertSame($units, ExactAmount::of(amount: $amount, currency: $currency, places: $places, step: $step)->units);
    }

    /** @return array<string, array{string, string, int, int}> */
    public static function refused(): array
    {
        return [
            'dinars Ziina has no unit for' => ['1.234', 'KWD', 3, 10],
            'part of a pound on a terminal of whole ones' => ['12.75', 'SYP', 0, 1],
            'a third place in dirhams' => ['10.005', 'AED', 2, 1],
        ];
    }

    #[DataProvider('refused')]
    public function testAnAmountItCannotCountIsRefusedAndNotRounded(string $amount, string $currency, int $places, int $step): void
    {
        $this->expectException(AmountNotExact::class);

        ExactAmount::of(amount: $amount, currency: $currency, places: $places, step: $step);
    }

    public function testAnAccountWithOpenKeysIsNeitherPrintedNorStored(): void
    {
        $account = new AccountInUse(id: 1, gateway: 'x', environment: 'test', region: null, externalMerchant: null, credentials: ['key' => 'made-up-words']);

        $this->assertStringNotContainsString('made-up-words', print_r($account, true));
        $this->assertSame('made-up-words', $account->secret('key'));
        $this->expectException(\LogicException::class);

        serialize($account);
    }
}
