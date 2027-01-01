<?php

namespace App\Services\Payments\Gateways;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Markets\WorldCurrency;
use App\Services\MyFatoorah\GatewayConfigRepository;
use App\Services\Payments\Bnpl\Providers\TabbyProvider;
use App\Services\Payments\Bnpl\Providers\TamaraProvider;
use App\Services\Payments\Engine\Contracts\DescribesGateways;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\PaymentGatewayCatalog;
use Illuminate\Support\Str;

/**
 * Every way to pay this shop had before the engine, and what its code can really do: a capability is written here only where a file of the shop does it, and
 * docs/payments/gateways.md names that file. What a provider offers and nobody built is no capability.
 *
 * A gateway that has a connector of its own is described by that connector, and the engine reads the connector's description first. All others run on a
 * controller of their own, which the engine calls an add-on. It hands one a payment where the description declares START and SEVERAL_ACCOUNTS: the page
 * that starts a payment is in this shop, and it takes the money through the account the payment was stamped with. An add-on whose code is absent declares
 * nothing, so it starts nothing.
 */
final class GatewaysThatStood implements DescribesGateways
{
    public const LIMIT_REFUND_AT_THE_PROVIDER = 'gateway_limit_refund_at_the_provider';

    public const LIMIT_CANNOT_BE_ASKED = 'gateway_limit_cannot_be_asked';

    public const LIMIT_REFUND_CONFIRMED_BY_HAND = 'gateway_limit_refund_confirmed_by_hand';

    public const LIMIT_ONE_SET_OF_KEYS = 'gateway_limit_one_set_of_keys';

    public const LIMIT_ADDON = 'gateway_limit_addon';

    public const LIMIT_NAME_ONLY = 'gateway_limit_name_only';

    /** The reference is made and kept here before the provider is called, or is the payment's own number, so a start whose answer was lost is found again. */
    private const FOUND_BY_OUR_REFERENCE = ['paystack', 'flutterwave', 'ssl_commerz', 'paytm', 'liqpay', 'mercadopago', 'paymob_accept'];

    /** Their server writes to this shop by itself, and what it writes is checked with the key of the account. */
    private const WRITES_TO_US = ['paytabs', 'liqpay', 'senang_pay'];

    private const CANNOT_BE_ASKED = ['senang_pay'];

    /** These run on the shop's own settings row, and the part that owns them brings their accounts. */
    private const ON_ONE_SET_OF_KEYS = [
        'paymera' => ['terminal_id', 'username', 'token', '?secret_key', '?terminal_currency'],
        'mtn_cash' => ['serial', 'api_url', 'terminal_id', 'activation_code'],
    ];

    /** Gateways whose code is an add-on no checkout of the shop holds, with the fields their form asks for. */
    public const ADDONS = [
        'xendit' => ['api_key'],
        'amazon_pay' => ['pass_phrase', 'access_code', 'merchant_identifier'],
        'iyzi_pay' => ['api_key', 'secret_key', 'base_url'],
        'hyper_pay' => ['entity_id', 'access_code'],
        'foloosi' => ['merchant_key'],
        'ccavenue' => ['merchant_id', 'working_key', 'access_code'],
        'pvit' => ['mc_tel_merchant', 'access_token', 'mc_merchant_code'],
        'moncash' => ['client_id', 'secret_key'],
        'thawani' => ['public_key', 'private_key'],
        'tap' => ['secret_key'],
        'viva_wallet' => ['client_id', 'client_secret', 'source_code'],
        'hubtel' => ['account_number', 'api_id', 'api_key'],
        'maxicash' => ['merchantId', 'merchantPassword'],
        'esewa' => ['merchantCode'],
        'swish' => ['number'],
        'momo' => ['api_key', 'api_user', 'subscription_key'],
        'payfast' => ['merchant_id', 'secured_key'],
        'worldpay' => ['OrgUnitId', 'jwt_issuer', 'mac', 'merchantCode', 'xml_password'],
        'sixcash' => ['public_key', 'secret_key', 'merchant_number', 'base_url'],
        'phonepe' => [],
        'cashfree' => [],
        'instamojo' => [],
        'mercadopago_pix' => [],
    ];

    /** A currency is written down for them and nothing else: no page starts a payment with one. */
    private const NAMES = ['cinetpay'];

    /** Words that are no key, by the name of the field. */
    private const WORDS_OF_A_FIELD = [
        'OrgUnitId' => 'org_unit_id',
        'merchantCode' => 'merchant_code',
        'merchantId' => 'merchant_id',
        'merchantPassword' => 'merchant_password',
    ];

    private const NO_SECRETS = [
        'public_key', 'published_key', 'integration_id', 'merchant_id', 'merchantId', 'merchantCode', 'merchant_identifier', 'merchant_number', 'number',
        'terminal_id', 'terminal_currency', 'api_url', 'serial', 'entity_id', 'OrgUnitId', 'source_code', 'account_number', 'mc_tel_merchant', 'mc_merchant_code',
    ];

    public function __construct(private readonly PaymentGatewayCatalog $catalog = new PaymentGatewayCatalog())
    {
    }

    /** @return iterable<GatewayDescription> */
    public function gateways(): iterable
    {
        foreach (GatewayAccountSecrets::gatewaysWithFieldsOfTheirOwn() as $gateway) {
            yield match ($gateway) {
                GatewayConfigRepository::KEY => $this->myFatoorah(),
                TabbyProvider::GATEWAY, TamaraProvider::GATEWAY => $this->payLater(gateway: $gateway),
                default => $this->onItsOwnController(gateway: $gateway),
            };
        }
        foreach (self::ON_ONE_SET_OF_KEYS as $gateway => $fields) {
            yield $this->described(
                gateway: $gateway,
                standing: GatewayStanding::ADDON,
                capabilities: [PaymentCapability::START, PaymentCapability::READ_STATE],
                methods: [$gateway === 'mtn_cash' ? PaymentMethodKind::MOBILE_WALLET : PaymentMethodKind::HOSTED_PAGE],
                fields: $this->fields(names: $fields),
                limit: self::LIMIT_ONE_SET_OF_KEYS,
            );
        }
        foreach (self::ADDONS as $gateway => $fields) {
            yield $this->described(gateway: $gateway, standing: GatewayStanding::ADDON, fields: $this->fields(names: $fields), limit: self::LIMIT_ADDON);
        }
        foreach (self::NAMES as $gateway) {
            yield $this->described(gateway: $gateway, standing: GatewayStanding::NAME_ONLY, limit: self::LIMIT_NAME_ONLY);
        }
        yield new GatewayDescription(key: 'cash_on_delivery', words: 'cash_on_delivery', standing: GatewayStanding::MANUAL, methods: [PaymentMethodKind::CASH_ON_DELIVERY]);
        yield new GatewayDescription(key: 'offline_payment', words: 'offline_payment', standing: GatewayStanding::MANUAL, methods: [PaymentMethodKind::MANUAL_TRANSFER]);
        yield new GatewayDescription(key: 'pay_by_wallet', words: 'pay_by_wallet', standing: GatewayStanding::INTERNAL, methods: [PaymentMethodKind::SHOP_WALLET]);
    }

    private function onItsOwnController(string $gateway): GatewayDescription
    {
        $canBeAsked = !in_array($gateway, self::CANNOT_BE_ASKED, true);

        return $this->described(
            gateway: $gateway,
            standing: GatewayStanding::ADDON,
            capabilities: array_values(array_filter([
                PaymentCapability::START,
                $canBeAsked ? PaymentCapability::READ_STATE : null,
                in_array($gateway, self::FOUND_BY_OUR_REFERENCE, true) ? PaymentCapability::FIND_BY_OUR_REFERENCE : null,
                in_array($gateway, self::WRITES_TO_US, true) ? PaymentCapability::NOTIFICATION : null,
                PaymentCapability::SEVERAL_ACCOUNTS,
            ])),
            methods: [$gateway === 'mercadopago' ? PaymentMethodKind::CARD : PaymentMethodKind::HOSTED_PAGE],
            fields: $this->fieldsOfAnAccount(gateway: $gateway),
            limit: $canBeAsked ? self::LIMIT_REFUND_AT_THE_PROVIDER : self::LIMIT_CANNOT_BE_ASKED,
        );
    }

    private function myFatoorah(): GatewayDescription
    {
        return $this->described(
            gateway: GatewayConfigRepository::KEY,
            standing: GatewayStanding::ADDON,
            capabilities: [
                PaymentCapability::START, PaymentCapability::READ_STATE, PaymentCapability::NOTIFICATION, PaymentCapability::REFUND,
                PaymentCapability::PARTIAL_REFUND, PaymentCapability::CHECK_WITHOUT_WRITING, PaymentCapability::SEVERAL_ACCOUNTS,
            ],
            methods: [PaymentMethodKind::HOSTED_PAGE],
            fields: [...$this->fieldsOfAnAccount(gateway: GatewayConfigRepository::KEY), $this->webhookSecret()],
            limit: self::LIMIT_REFUND_CONFIRMED_BY_HAND,
            words: 'MyFatoorah',
        );
    }

    private function payLater(string $gateway): GatewayDescription
    {
        return $this->described(
            gateway: $gateway,
            standing: GatewayStanding::ADDON,
            capabilities: [
                PaymentCapability::START, PaymentCapability::READ_STATE, PaymentCapability::FIND_BY_OUR_REFERENCE, PaymentCapability::NOTIFICATION,
                PaymentCapability::CAPTURE, PaymentCapability::CANCEL, PaymentCapability::REFUND, PaymentCapability::PARTIAL_REFUND,
                PaymentCapability::READ_REFUND, PaymentCapability::SEVERAL_ACCOUNTS,
            ],
            methods: [PaymentMethodKind::PAY_LATER],
            fields: [...$this->fieldsOfAnAccount(gateway: $gateway), $this->webhookSecret()],
        );
    }

    /**
     * @param list<PaymentCapability> $capabilities
     * @param list<PaymentMethodKind> $methods
     * @param list<CredentialField> $fields
     */
    private function described(
        string $gateway,
        GatewayStanding $standing,
        array $capabilities = [],
        array $methods = [],
        array $fields = [],
        ?string $limit = null,
        ?string $words = null,
    ): GatewayDescription {
        return new GatewayDescription(
            key: $gateway,
            words: $words ?? $gateway,
            standing: $standing,
            aliases: array_keys(PaymentGatewayCatalog::ALIASES, $gateway, true),
            capabilities: $capabilities,
            methods: $methods,
            fields: $fields,
            currencies: $this->currenciesOf(gateway: $gateway),
            limit: $limit,
        );
    }

    /** @return list<CredentialField> */
    private function fieldsOfAnAccount(string $gateway): array
    {
        $needed = GatewayAccountSecrets::neededForAPayment(gateway: $gateway);

        return array_map(
            fn (string $name): CredentialField => $this->field(name: $name, isRequired: in_array($name, $needed, true)),
            GatewayAccountSecrets::fieldsOf(gateway: $gateway),
        );
    }

    /**
     * @param list<string> $names one the gateway does without begins with a question mark
     * @return list<CredentialField>
     */
    private function fields(array $names): array
    {
        return array_map(fn (string $name): CredentialField => $this->field(name: ltrim($name, '?'), isRequired: !str_starts_with($name, '?')), $names);
    }

    private function field(string $name, bool $isRequired): CredentialField
    {
        $isADetail = $name !== 'password' && in_array($name, GatewayAccountSecrets::DETAILS, true);

        return new CredentialField(
            name: $name,
            words: self::WORDS_OF_A_FIELD[$name] ?? Str::lower($name),
            isSecret: !$isADetail && !in_array($name, self::NO_SECRETS, true),
            isRequired: $isRequired,
        );
    }

    private function webhookSecret(): CredentialField
    {
        return new CredentialField(name: GatewayAccountSecrets::WEBHOOK_SECRET, words: 'webhook_secret');
    }

    /** @return array<string, array{places: int, step: int}>|null */
    private function currenciesOf(string $gateway): ?array
    {
        $declared = $this->catalog->declaredCurrencies()[$gateway] ?? [];
        $currencies = [];
        foreach (array_keys($declared) as $currency) {
            $currencies[$currency] = ['places' => WorldCurrency::decimalsOf(code: (string) $currency) ?? 2, 'step' => 1];
        }

        return $currencies === [] ? null : $currencies;
    }
}
