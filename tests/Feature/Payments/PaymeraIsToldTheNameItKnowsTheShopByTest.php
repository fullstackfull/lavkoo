<?php

namespace Tests\Feature\Payments;

use App\Http\Controllers\Payment_Methods\PaymeraController;
use App\Models\PaymentRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\TestCase;

class PaymeraIsToldTheNameItKnowsTheShopByTest extends TestCase
{
    use BuildsWalletTopUpWorld;

    /** @return array<string, array{?string, string}> */
    public static function names(): array
    {
        return ['nothing was said' => [null, 'deliverysyria'], 'another shop' => ['another-shop', 'another-shop']];
    }

    #[DataProvider('names')]
    public function test_the_name_is_the_shops_own_where_it_has_said_one(?string $own, string $sent): void
    {
        $this->buildWalletTopUpWorld();
        config(['services.paymera.secret_key' => 'made-up'] + ($own === null ? [] : ['services.paymera.platform' => $own]));
        $values = json_encode(['terminal_id' => 'T', 'token' => 'made-up']);
        DB::table('addon_settings')->insert(['id' => 'paymera-of-the-test', 'key_name' => 'paymera', 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1, 'live_values' => $values, 'test_values' => $values]);
        Http::preventStrayRequests();
        Http::fake(fn () => Http::response(['ErrorCode' => 0, 'Data' => ['status' => 'P']]));
        $payment = new PaymentRequest();
        $payment->forceFill(['id' => 'p', 'payment_amount' => 1000, 'currency_code' => 'SYP', 'additional_data' => json_encode(['paymera_payment_id' => '9'])]);

        (new PaymeraController(new PaymentRequest()))->whatBecameOf($payment);

        Http::assertSent(fn (Request $request): bool => $request->header('X-Platform') === [$sent]);
    }
}
