<?php

namespace Tests\Feature\PaymentEngine\Iraq;

use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentGatewayOffer;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Iraq\AsiaPay\AsiaPayConnector;
use App\Services\Payments\Iraq\Wayl\WaylConnector;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\OpensLocalAccounts;

/** A gateway whose connector is there is off until somebody opens an account, places it and switches it on. */
final class NothingIsShownWhileItIsOffTest extends PaymentEngineTestCase
{
    use OpensLocalAccounts;

    /** @param class-string<PaymentConnector> $connector @param array<string, string> $secrets */
    #[DataProvider('gateways')]
    public function test_it_is_offered_to_nobody_until_it_is_switched_on_and_then_it_is_one_choice(string $connector, array $secrets): void
    {
        $this->connectors(app($connector));
        $gateway = $connector::KEY;
        $this->assertSame([], $this->offeredFor(company: null));

        $account = $this->aLocalShop(market: 'IQ', currency: 'IQD', gateway: $gateway, merchant: 'M-1', secrets: $secrets, methods: [PaymentMethodKind::HOSTED_PAGE]);
        $this->assertSame([$gateway], $this->offeredFor(company: $account->legal_entity_id));

        PaymentGatewayOffer::query()->where('gateway', $gateway)->update(['is_on' => false]);
        $this->assertSame([], $this->offeredFor(company: $account->legal_entity_id));
    }

    public static function gateways(): array
    {
        return [
            'AsiaPay' => [AsiaPayConnector::class, ['merchant_code' => 'M-1', 'app_id' => 'a', 'app_key' => 'k', 'app_secret' => 's', 'private_key' => 'p']],
            'Wayl' => [WaylConnector::class, ['api_key' => 'k', 'webhook_secret' => 'a-made-up-secret']],
        ];
    }

    /** @return list<string> */
    private function offeredFor(?int $company): array
    {
        return $this->offered($this->decide($this->aContext(market: 'IQ', company: $company, currency: 'IQD', amount: '25000')));
    }
}
