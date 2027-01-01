<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\GatewayDescription;
use Tests\Support\Payments\BuildsPaymentEngineWorld;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\TestCase;

abstract class PaymentEngineTestCase extends TestCase
{
    use BuildsPaymentEngineWorld;

    protected function setUp(): void
    {
        parent::setUp();
        CountsWhatWasPaidFor::forget();
        $this->buildThePaymentEngineWorld();
    }

    protected function tearDown(): void
    {
        $this->dropThePaymentEngineWorld();
        parent::tearDown();
    }

    /** Paymob on its own controller, as its description will say it once it takes the account it is handed. */
    protected function paymobAsItStands(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::PAYMOB,
            words: 'paymob',
            standing: GatewayStanding::ADDON,
            capabilities: [PaymentCapability::START, PaymentCapability::SEVERAL_ACCOUNTS],
            methods: [PaymentMethodKind::CARD],
            fields: array_map(static fn (string $name): CredentialField => new CredentialField(name: $name, words: $name), ['hmac', 'secret_key', 'public_key', 'integration_id']),
        );
    }
}
