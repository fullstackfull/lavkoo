<?php

namespace App\Services\Payments\Bnpl\Connectors;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplPurchaseReader;
use App\Services\Payments\Bnpl\Providers\TamaraCountry;
use App\Services\Payments\Bnpl\Providers\TamaraProvider;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\GatewayAnswer;
use Illuminate\Http\Request;

/** Tamara to the engine. One host for each environment and none for a country: the country is said of the order, and has to be one whose money is paid in. */
final class TamaraConnector extends PromiseConnector
{
    /** An order nobody made is answered 404, and only to somebody whose token is known. */
    public const KEY = 'tamara';

    protected const ANSWERS_TO_ITS_OWN = [200, 404];

    public function __construct(BnplMode $mode, BnplPurchaseReader $purchases, private readonly TamaraProvider $tamara)
    {
        parent::__construct(mode: $mode, purchases: $purchases);
    }

    public function describe(): GatewayDescription
    {
        $currencies = [];
        foreach (TamaraCountry::cases() as $country) {
            $currencies[$country->currency()] = ['places' => $country->places(), 'step' => 1];
        }

        return new GatewayDescription(
            key: self::KEY,
            words: 'tamara',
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
                new CredentialField(name: 'api_key', words: 'tamara_api_token', help: 'tamara_gives_the_sandbox_and_the_live_shop_tokens_of_their_own'),
                new CredentialField(name: 'public_key', words: 'public_key', isSecret: false, isRequired: false, help: 'without_it_no_plan_is_shown_under_a_price'),
                new CredentialField(name: GatewayAccountSecrets::WEBHOOK_SECRET, words: 'tamara_notification_token', isRequired: false, help: 'paying_later_without_it_no_notification_is_believed'),
            ],
            currencies: $currencies,
            documentation: 'https://docs.tamara.co',
            limit: 'paying_later_gives_money_back_at_the_order',
        );
    }

    /** What is said in it is read again at Tamara. It numbers no delivery, so the same words twice are the same news. */
    public function noticeOf(Request $notification): ?Notice
    {
        $named = $this->tamara->paymentNamedIn($notification);

        return $named === null ? null : new Notice(
            event: strtolower(GatewayAnswer::of($notification->json()->all())->text('event_type')) ?: 'order',
            eventId: hash('sha256', $notification->getContent()),
            providerReference: $named->providerReference,
            ourReference: $named->externalIdentifier,
        );
    }

    protected function adapterOf(AccountInUse $account): TamaraProvider
    {
        return $this->tamara->speakingFor($account);
    }

    protected function statusForTheKeysOf(AccountInUse $account): ?int
    {
        return $this->adapterOf(account: $account)->statusForTheseKeys();
    }

    protected function gapIn(AccountInUse $account): ?string
    {
        return blank($account->secret('api_key')) ? 'keys_missing' : null;
    }

    protected function whyNotOf(AccountInUse $account, string $orderCountry, string $currency): ?string
    {
        $country = TamaraCountry::tryFrom($orderCountry);

        return match (true) {
            $country === null => 'country_not_documented',
            $country->currency() !== $currency => 'another_currency',
            default => null,
        };
    }
}
