<?php

declare(strict_types=1);

namespace Tests\Unit\Marketplace;

use App\Services\Marketplace\VendorLedger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TheRowsOfAnAccountAddUpTest extends TestCase
{
    /** @return array<string, array{array<string, float>, float, float}> */
    public static function accounts(): array
    {
        return [
            'nothing asked for yet' => [['pending' => 40.0, 'available' => 800.0, 'balance' => 840.0, 'reserved' => 0.0, 'withdrawable' => 800.0], 800.0, 0.0],
            'a payout is on its way' => [['pending' => 0.0, 'available' => 800.0, 'balance' => 649.75, 'reserved' => -150.25, 'withdrawable' => 649.75], 800.0, 0.0],
            'the payout was paid' => [['pending' => 0.0, 'available' => 800.0, 'balance' => 649.75, 'reserved' => 0.0, 'withdrawable' => 649.75], 649.75, 0.0],
            'a payout came back' => [['pending' => 0.0, 'available' => 950.25, 'balance' => 800.0, 'reserved' => 0.0, 'withdrawable' => 800.0], 800.0, 0.0],
            'a settlement is being prepared' => [['pending' => 0.0, 'available' => 800.0, 'balance' => 800.0, 'reserved' => 0.0, 'withdrawable' => 200.0], 800.0, 600.0],
            'a settlement was paid' => [['pending' => 0.0, 'available' => 200.0, 'balance' => 800.0, 'reserved' => 0.0, 'withdrawable' => 200.0], 200.0, 0.0],
            'the shop owes' => [['pending' => 0.0, 'available' => -63.64, 'balance' => -63.64, 'reserved' => 0.0, 'withdrawable' => -63.64], -63.64, 0.0],
        ];
    }

    /** @param array<string, float> $held */
    #[DataProvider('accounts')]
    public function test_the_rows_say_what_is_there_now(array $held, float $available, float $settling): void
    {
        $this->assertSame(expected: ['available' => $available, 'settling' => $settling], actual: VendorLedger::rowsOf(held: $held));
    }
}
