<?php

namespace App\Services\Payments\Bnpl\Connectors;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplPurchaseReader;
use App\Services\Payments\Bnpl\Providers\TabbyProvider;
use App\Services\Payments\Bnpl\Providers\TabbyRegion;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\GatewayAnswer;
use Illuminate\Http\Request;

/** Tabby to the engine. The region is the merchant account's, and every call about a payment is made in it ({@see TabbyRegion}). */
final class TabbyConnector extends PromiseConnector
{
    public const KEY = 'tabby';

    private const PLACES = 2;

    public function __construct(BnplMode $mode, BnplPurchaseReader $purchases, private readonly TabbyProvider $tabby)
    {
        parent::__construct(mode: $mode, purchases: $purchases);
    }

    public function describe(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::KEY,
            words: 'tabby',
            standing: GatewayStanding::CONNECTED,
            capabilities: [
                PaymentCapability::READ_STATE,
                PaymentCapability::FIND_BY_OUR_REFERENCE,
                PaymentCapability::NOTIFICATION,
                PaymentCapability::CAPTURE,
                PaymentCapability::CANCEL,
                PaymentCapability::CHECK_WITHOUT_WRITING,
                PaymentCapability::SEVERAL_ACCOUNTS,
                ...($this->isOpen() ? [PaymentCapability::START] : []),
            ],
            methods: [PaymentMethodKind::PAY_LATER],
            fields: [
                new CredentialField(name: 'secret_key', words: 'secret_key', help: 'tabby_gives_each_region_keys_of_its_own'),
                new CredentialField(name: 'merchant_id', words: 'tabby_merchant_code', isSecret: false, help: 'tabby_gives_a_merchant_code_for_each_country_and_shop'),
                new CredentialField(name: 'public_key', words: 'public_key', isSecret: false, isRequired: false, help: 'without_it_no_plan_is_shown_under_a_price'),
                new CredentialField(name: GatewayAccountSecrets::WEBHOOK_SECRET, words: 'paying_later_notification_secret', isRequired: false, help: 'paying_later_without_it_no_notification_is_believed'),
            ],
            regions: TabbyRegion::hosts(),
            currencies: array_fill_keys(
                array_map(static fn (TabbyRegion $region): string => $region->currency(), TabbyRegion::cases()),
                ['places' => self::PLACES, 'step' => 1],
            ),
            documentation: 'https://docs.tabby.ai',
            limit: 'paying_later_gives_money_back_at_the_order',
        );
    }

    /** What is said in it is read again at Tabby. It numbers no delivery, so the same words twice are the same news. */
    public function noticeOf(Request $notification): ?Notice
    {
        $named = $this->tabby->paymentNamedIn($notification);

        return $named === null ? null : new Notice(
            event: strtolower(GatewayAnswer::of($notification->json()->all())->text('status')) ?: 'payment',
            eventId: hash('sha256', $notification->getContent()),
            providerReference: $named->providerReference,
            ourReference: $named->externalIdentifier,
        );
    }

    protected function adapterOf(AccountInUse $account): TabbyProvider
    {
        return $this->tabby->speakingFor($account);
    }

    protected function statusForTheKeysOf(AccountInUse $account): ?int
    {
        return $this->adapterOf(account: $account)->statusForTheseKeys();
    }

    protected function gapIn(AccountInUse $account): ?string
    {
        $secretKey = (string) $account->secret('secret_key');
        $publicKey = (string) $account->secret('public_key');

        return match (true) {
            TabbyRegion::tryFrom((string) $account->region) === null => 'region_unknown',
            $secretKey === '' || blank($account->secret('merchant_id')) => 'keys_missing',
            !TabbyProvider::isOfThisEnvironment($secretKey, $account->isTest()) => 'keys_of_another_environment',
            $publicKey !== '' && str_starts_with($publicKey, 'pk_test') !== $account->isTest() => 'keys_of_another_environment',
            default => null,
        };
    }

    /** What its documents say of a merchant of one region is that it sells in that country, in that money. Nothing says that it may sell in the other. */
    protected function whyNotOf(AccountInUse $account, string $orderCountry, string $currency): ?string
    {
        $region = TabbyRegion::tryFrom((string) $account->region);

        return match (true) {
            $region?->value !== $orderCountry => 'order_of_another_country',
            $region->currency() !== $currency => 'another_currency',
            default => null,
        };
    }
}
