<?php

namespace App\Services\Payments\Bnpl\Connectors;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Fulfillment\Support\MarketPhone;
use App\Services\Payments\Bnpl\BnplPurchase;
use App\Services\Payments\Bnpl\BnplPurchaseLine;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Storefront\AppLanguageCode;
use Brick\Math\BigDecimal;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Madfu of Saudi Arabia, as madfuapis.readme.io describes it (read 2027-01-01).
 *
 * **Three things wait for a document.** Its answer about an order is a number and a word and names no amount, no currency and no reference, so the engine
 * shows "Paid" to a person and settles nothing by it (`fixesTheAmount` is for a provider that promised the amount in writing). Its notification carries no signature, so none is believed. And no page of it writes the currency. Its calculator
 * of fees is about the fee of a refund and is not a plan of instalments, so nothing of it is shown under a price.
 */
final class MadfuConnector extends InstalmentConnector
{
    public const KEY = 'madfu';

    public const PROTOCOL = 'checkout';

    private const API_KEY = 'api_key';

    private const APP_CODE = 'app_code';

    private const PLATFORM = 'platform_type_id';

    private const AUTHORIZATION = 'authorization';

    private const USER = 'username';

    private const PASSWORD = 'api_password';

    private const KEYS = [self::API_KEY, self::APP_CODE, self::PLATFORM, self::AUTHORIZATION, self::USER, self::PASSWORD];

    /** An order is opened on the servers of its checkout, and everything else is asked of the others. */
    private const API = ['test' => 'https://api.staging.madfu.com.sa', 'live' => 'https://api.madfu.com.sa'];

    private const CHECKOUT = ['test' => 'https://checkout-staging.madfu.com.sa', 'live' => 'https://checkout.madfu.com.sa'];

    /** A request carries no currency, so no other can be meant. */
    public const CURRENCY = 'SAR';

    private const DONE = '200';

    private const STATES = [
        '124' => PaymentState::WAITING,
        '125' => PaymentState::COLLECTED,
        '135' => PaymentState::EXPIRED,
        '136' => PaymentState::EXPIRED,
        '140' => PaymentState::IN_REVIEW,
        '141' => PaymentState::IN_REVIEW,
        '142' => PaymentState::IN_REVIEW,
        '143' => PaymentState::IN_REVIEW,
    ];

    public function describe(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::KEY,
            words: 'madfu',
            standing: GatewayStanding::CONNECTED,
            capabilities: [
                PaymentCapability::START,
                PaymentCapability::READ_STATE,
                PaymentCapability::FIND_BY_OUR_REFERENCE,
                PaymentCapability::CHECK_WITHOUT_WRITING,
                PaymentCapability::SEVERAL_ACCOUNTS,
            ],
            methods: [PaymentMethodKind::PAY_LATER],
            fields: [
                new CredentialField(name: self::API_KEY, words: 'api_key', help: 'madfu_sends_these_when_the_shop_is_accepted'),
                new CredentialField(name: self::APP_CODE, words: 'madfu_app_code', help: 'madfu_sends_these_when_the_shop_is_accepted'),
                new CredentialField(name: self::PLATFORM, words: 'madfu_platform_number', isSecret: false, help: 'madfu_sends_these_when_the_shop_is_accepted'),
                new CredentialField(name: self::AUTHORIZATION, words: 'madfu_authorization', help: 'madfu_sends_these_when_the_shop_is_accepted'),
                new CredentialField(name: self::USER, words: 'madfu_user_name', isSecret: false, help: 'madfu_sends_these_when_the_shop_is_accepted'),
                new CredentialField(name: self::PASSWORD, words: 'madfu_password', help: 'madfu_sends_these_when_the_shop_is_accepted'),
            ],
            currencies: [self::CURRENCY => ['places' => 2, 'step' => 1]],
            documentation: 'https://madfuapis.readme.io',
            limit: 'madfu_limits_in_words',
            protocols: [self::PROTOCOL],
            provesItsCountries: true,
        );
    }

    /** Documented, and asked only once its answers can prove that there was money to give back. */
    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        return new RefundAnswer(state: RefundState::REFUSED, said: 'given_back_in_the_portal_of_madfu');
    }

    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        return false;
    }

    public function noticeOf(Request $notification): ?Notice
    {
        return null;
    }

    protected function gapIn(AccountInUse $account): ?string
    {
        return self::areFilled($account, self::KEYS) ? null : 'keys_missing';
    }

    protected function send(AccountInUse $account, Attempt $attempt, ExactAmount $amount, BnplPurchase $purchase, string $returnTo, string $notifyAt): ProviderAnswer
    {
        $country = $purchase->deliveryAddress?->country ?? $attempt->route->market;
        $phone = MarketPhone::nationalNumberAfterItsCode(country: $country, raw: $purchase->customer->phone);
        if ($phone === null) {
            return self::notSent('customer_phone_missing');
        }
        $session = $this->session(account: $account);
        if (!$session->isGood()) {
            return self::notSent('keys_' . $session->said());
        }

        $tax = array_reduce($purchase->lines, static fn (BigDecimal $sum, BnplPurchaseLine $line): BigDecimal => $sum->plus($line->taxAmount), BigDecimal::zero());
        $reply = $this->call($account, self::CHECKOUT, $session, static fn (PendingRequest $madfu): Response => $madfu->post('/Merchants/Checkout/CreateOrder', [
            'Order' => [
                'Taxes' => (float) (string) $tax,
                'Amount' => (float) $amount->amount,
                'ActualValue' => (float) $amount->amount,
                'MerchantReference' => $attempt->id,
            ],
            'OrderDetails' => array_map(static fn (BnplPurchaseLine $line): array => [
                'productName' => $line->name,
                'SKU' => $line->reference,
                'count' => $line->quantity,
                'totalAmount' => (float) (string) BigDecimal::of($line->unitAmount)->multipliedBy($line->quantity),
            ], $purchase->lines),
            'GuestOrderData' => [
                'Lang' => AppLanguageCode::of(app()->getLocale()) === 'ar' ? 'ar' : 'en',
                'CustomerName' => $purchase->customer->name,
                'CustomerMobile' => ltrim($phone, '0'),
            ],
            'MerchantUrls' => ['Success' => $returnTo, 'Failure' => $returnTo, 'Cancel' => $returnTo],
        ]));
        if (!$reply->isGood()) {
            return self::notStarted($reply);
        }
        $page = self::page($reply->text('checkoutLink'));
        $isThisOne = $reply->text('MerchantReference') === $attempt->id;

        return new ProviderAnswer(
            state: $page === null || !$isThisOne ? PaymentState::UNKNOWN : PaymentState::WAITING,
            reference: $isThisOne ? $reply->text('orderId') : null,
            redirectTo: $isThisOne ? $page : null,
            said: $isThisOne ? null : 'another_attempt',
        );
    }

    protected function ask(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $session = $this->session(account: $account);
        $reply = $session->isGood()
            ? $this->call($account, self::API, $session, static fn (PendingRequest $madfu): Response => $madfu->get(
                '/Merchants/Order/OrderGet_OnlinePayment',
                $attempt->providerReference === null ? ['merchantReference' => $attempt->id] : ['orderId' => $attempt->providerReference],
            ))
            : $session;
        $number = (string) $reply->text('statusCode');

        return new ProviderAnswer(
            state: $reply->isGood() ? self::STATES[$number] ?? PaymentState::UNKNOWN : PaymentState::UNKNOWN,
            reference: $attempt->providerReference,
            said: match (true) {
                !$reply->isGood() => $reply->said(),
                $number === '125' => 'madfu_says_paid_and_names_no_amount',
                default => 'madfu_' . $number,
            },
        );
    }

    /** Its 200 alone says nothing: the number and the word inside do. */
    protected function endsIt(AccountInUse $account, Attempt $attempt): bool
    {
        $session = $this->session(account: $account);
        if (!$session->isGood()) {
            return false;
        }
        $reply = $this->call($account, self::API, $session, static fn (PendingRequest $madfu): Response => $madfu->post('/Merchants/Order/CancelOrder_OnlinePayment', [
            'merchantReference' => $attempt->id,
        ]));

        return $reply->isGood() && $reply->text('statusCode') === self::DONE && ($reply->body['status'] ?? null) === true;
    }

    /** A session is opened and closed by nobody: it is what the documents give to know whether the keys are right. */
    protected function knowsTheKeysOf(AccountInUse $account): ProviderReply
    {
        return $this->session(account: $account);
    }

    /** Two steps before every question: a word for this visit, and with it a word for this merchant. Neither is kept. */
    private function session(AccountInUse $account): ProviderReply
    {
        $visit = $this->call($account, self::API, null, static fn (PendingRequest $madfu): Response => $madfu->post('/merchants/token/init', [
            'uuid' => (string) Str::uuid(),
            'systemInfo' => 'web',
        ]));
        $merchant = $visit->isGood() && filled($visit->text('token'))
            ? $this->call($account, self::API, $visit, static fn (PendingRequest $madfu): Response => $madfu->post('/Merchants/sign-in', [
                'userName' => $account->secret(self::USER),
                'password' => $account->secret(self::PASSWORD),
            ]))
            : $visit;

        return $merchant->isGood() && blank($merchant->text('token')) ? new ProviderReply(status: null) : $merchant;
    }

    /**
     * @param array{test: string, live: string} $servers
     * @param callable(PendingRequest): Response $call
     */
    private function call(AccountInUse $account, array $servers, ?ProviderReply $session, callable $call): ProviderReply
    {
        return ProviderCall::to(host: $servers[$account->isTest() ? 'test' : 'live'], headers: [
            'APIKey' => (string) $account->secret(self::API_KEY),
            'AppCode' => (string) $account->secret(self::APP_CODE),
            'PlatformTypeId' => (string) $account->secret(self::PLATFORM),
            'Authorization' => (string) $account->secret(self::AUTHORIZATION),
            ...($session === null ? [] : ['Token' => (string) $session->text('token')]),
        ], call: $call);
    }
}
