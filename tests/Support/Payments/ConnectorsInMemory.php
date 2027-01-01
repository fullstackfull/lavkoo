<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\GatewayDescription;

final class ConnectorsInMemory implements PaymentConnectors
{
    public function all(): array
    {
        $two = ['places' => 2, 'step' => 1];

        return collect([
            new GatewayDescription(
                key: 'ziina', words: 'ziina', standing: GatewayStanding::CONNECTED,
                capabilities: [PaymentCapability::START, PaymentCapability::READ_STATE, PaymentCapability::NOTIFICATION, PaymentCapability::REFUND, PaymentCapability::CHECK_WITHOUT_WRITING],
                methods: [PaymentMethodKind::HOSTED_PAGE, PaymentMethodKind::CARD, PaymentMethodKind::APPLE_PAY],
                fields: [new CredentialField(name: 'access_token', words: 'Api_Key'), new CredentialField(name: 'webhook_secret', words: 'webhook_secret', isRequired: false)],
                currencies: ['AED' => $two, 'SAR' => $two, 'KWD' => ['places' => 3, 'step' => 10], 'BHD' => ['places' => 3, 'step' => 10], 'OMR' => ['places' => 3, 'step' => 10], 'QAR' => $two],
                documentation: 'https://docs.ziina.com', limit: 'ziina_keeps_only_one_address_for_notifications',
            ),
            new GatewayDescription(
                key: 'paymob_accept', words: 'paymob', standing: GatewayStanding::CONNECTED, aliases: ['paymob'],
                capabilities: [PaymentCapability::START, PaymentCapability::READ_STATE],
                methods: [PaymentMethodKind::HOSTED_PAGE, PaymentMethodKind::CARD],
                fields: [
                    new CredentialField(name: 'secret_key', words: 'secret_key'), new CredentialField(name: 'public_key', words: 'public_key', isSecret: false),
                    new CredentialField(name: 'integration_id', words: 'integration_id', isSecret: false), new CredentialField(name: 'hmac', words: 'hmac'),
                ],
                regions: ['uae' => 'https://uae.provider.test', 'ksa' => 'https://ksa.provider.test'], currencies: ['AED' => $two, 'SAR' => $two],
            ),
            new GatewayDescription(
                key: 'stripe', words: 'stripe', standing: GatewayStanding::ADDON, capabilities: [PaymentCapability::START], methods: [PaymentMethodKind::CARD],
                fields: [new CredentialField(name: 'api_key', words: 'Api_Key')],
            ),
            new GatewayDescription(key: 'cash_on_delivery', words: 'cash_on_delivery', standing: GatewayStanding::MANUAL, methods: [PaymentMethodKind::CASH_ON_DELIVERY]),
            new GatewayDescription(key: 'hyper_pay', words: 'hyper_pay', standing: GatewayStanding::NAME_ONLY),
        ])->keyBy('key')->all();
    }

    public function describe(string $key): ?GatewayDescription
    {
        return $this->all()[$key === 'paymob' ? 'paymob_accept' : $key] ?? null;
    }

    public function connector(string $key): ?PaymentConnector
    {
        return null;
    }
}
