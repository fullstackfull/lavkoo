<?php

namespace Tests\Feature\PaymentEngine\Iraq;

use App\Providers\Payments\IraqGatewaysServiceProvider;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\GatewaysOfThisShop;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class OnlyTheShopsThatNameAGatewayHaveItTest extends TestCase
{
    private const THE_SIX = ['qi_card', 'zaincash', 'fastpay', 'fib', 'asiapay', 'wayl'];

    public function test_this_shop_names_the_six_with_every_connector_or_none_of_them(): void
    {
        $named = is_file(base_path(GatewaysOfThisShop::FILE)) ? self::THE_SIX : [];

        $this->assertSame($named, app(GatewaysOfThisShop::class)->all());
        $this->assertEqualsCanonicalizing(self::THE_SIX, array_keys(IraqGatewaysServiceProvider::CONNECTORS));
        foreach (self::THE_SIX as $gateway) {
            $this->assertSame($named !== [], app(PaymentConnectors::class)->connector($gateway) !== null, $gateway);
        }
    }

    public function test_a_shop_without_the_file_has_none_and_one_that_names_one_has_that_one(): void
    {
        $connectors = ['fib' => self::class, 'wayl' => TestCase::class];
        $this->assertSame([], (new GatewaysOfThisShop(file: '/nowhere/gateways.json'))->connectors($connectors));

        $file = (string) tempnam(sys_get_temp_dir(), 'gateways');
        File::put($file, '{"gateways": ["wayl"]}');
        $this->assertSame([TestCase::class], (new GatewaysOfThisShop(file: $file))->connectors($connectors));
        $this->assertFalse((new GatewaysOfThisShop(file: $file))->has('fib'));

        File::put($file, 'not a list');
        $this->expectException(RuntimeException::class);
        (new GatewaysOfThisShop(file: $file))->all();
    }
}
