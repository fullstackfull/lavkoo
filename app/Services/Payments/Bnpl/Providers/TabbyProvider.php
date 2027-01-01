<?php

namespace App\Services\Payments\Bnpl\Providers;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Operation;
use App\Models\BnplPaymentAttempt;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\Markets\MarketRegister;
use App\Services\Payments\Bnpl\BnplNotice;
use App\Services\Payments\Bnpl\BnplPaymentIntent;
use App\Services\Payments\Bnpl\BnplProvider;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\Bnpl\BnplPurchaseLine;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\GatewayAnswer;
use App\Services\Storefront\AppLanguageCode;
use App\Services\Storefront\StorefrontCountry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use SensitiveParameter;

/**
 * Tabby, as its own documentation and its own Magento module 7.1.0 describe it (D2-09).
 *
 * **What it calls a payment is what this platform calls a promise.** `CREATED` is a customer still at its page, `AUTHORIZED` is a promise, with or
 * without a part of it taken, and `CLOSED` is one nothing more is owed on: taken whole, taken in part and the rest given up, or given up. So what
 * became of the money is read from its lists of captures and refunds and never from the word alone.
 *
 * Every capture and refund carries this platform's own key as its `reference_id`, which is how Tabby makes two calls one, and how what became of
 * a call that was never answered is found again.
 *
 * It refunds only a payment that is closed: after a partial capture the rest has to be given up first. It says so itself, and its no is recorded as
 * any other.
 *
 * **No payment has been made through this yet.** The merchant account and its test keys are the company's to obtain, and until a purchase, a
 * capture, a cancel and a refund have been seen there, no market confirms it and none offers it ({@see \App\Services\Payments\Bnpl\BnplEligibility}).
 */
final readonly class TabbyProvider implements BnplProvider
{
    public const GATEWAY = 'tabby';

    /** The header the shop's address is registered at Tabby with; its value is the account's own webhook secret. */
    public const NOTIFICATION_HEADER = 'X-Webhook-Secret';

    private const TEST_KEY = 'sk_test';

    /** How its list of payments is read: at most this many to a page, and no further than this many pages. */
    private const PAYMENTS_ON_A_PAGE = 20;

    private const MOST_PAGES = 25;

    /** How far its clock and this one may differ on when a payment was started. */
    private const MINUTES_AROUND_A_START = 15;

    public function __construct(
        private GatewayAccountSecrets $secrets,
        private OpenPaymentPages $pages,
        private ?ProviderConnection $connection = null,
        private ?string $merchantCode = null,
        #[SensitiveParameter] private ?string $notificationSecret = null,
    ) {
    }

    public function gateway(): string
    {
        return self::GATEWAY;
    }

    public function through(PaymentGatewayAccount $account): self
    {
        return $this->speaking(
            region: self::regionOf($account),
            isForTests: $account->environment === GatewayAccountRegistry::ENVIRONMENT_TEST,
            key: $this->secrets->read($account, 'secret_key'),
            merchantCode: $this->secrets->read($account, 'merchant_id'),
            notificationSecret: $this->secrets->webhookSecret($account),
        );
    }

    /** For an account the engine opened: in the region written on it and in no other. */
    public function speakingFor(AccountInUse $account): self
    {
        return $this->speaking(
            region: TabbyRegion::tryFrom((string) $account->region),
            isForTests: $account->isTest(),
            key: $account->secret('secret_key'),
            merchantCode: $account->secret('merchant_id'),
            notificationSecret: $account->secret(GatewayAccountSecrets::WEBHOOK_SECRET),
        );
    }

    /**
     * The region written on the account. One from before it was written is where the country it was filed under always put it, and a country that was
     * added from the panel never said: which platform holds that merchant is not guessed, because a guess would hand the company's key to the wrong one.
     */
    private static function regionOf(PaymentGatewayAccount $account): ?TabbyRegion
    {
        $country = StorefrontCountry::of((string) $account->storefront_country);

        return match (true) {
            $account->region !== null => TabbyRegion::tryFrom((string) $account->region),
            MarketRegister::added($country) => null,
            default => TabbyRegion::ofCountry($country) ?? TabbyRegion::EMIRATES,
        };
    }

    /** Test and live are one address told apart by the key alone, so an account that holds the other one's key would take real money in a trial. */
    public static function isOfThisEnvironment(#[SensitiveParameter] string $key, bool $isForTests): bool
    {
        return str_starts_with($key, self::TEST_KEY) === $isForTests;
    }

    private function speaking(
        ?TabbyRegion $region,
        bool $isForTests,
        #[SensitiveParameter] ?string $key,
        ?string $merchantCode,
        #[SensitiveParameter] ?string $notificationSecret,
    ): self {
        if ($region === null || $key === null || $merchantCode === null || !self::isOfThisEnvironment($key, $isForTests)) {
            throw ProviderUnavailable::accountCannotBeUsed(self::GATEWAY);
        }

        return new self(
            secrets: $this->secrets,
            pages: $this->pages,
            connection: new ProviderConnection(provider: self::GATEWAY, host: $region->api(), credential: $key),
            merchantCode: $merchantCode,
            notificationSecret: $notificationSecret,
        );
    }

    /** What its server answers to these keys, asked for a list that changes nothing. Null where it did not answer. */
    public function statusForTheseKeys(): ?int
    {
        return $this->line()->statusOf('api/v2/payments', ['limit' => 1]);
    }

    public function start(BnplPaymentIntent $intent, string $externalIdentifier): BnplProviderOutcome
    {
        if ($intent->purchase->customer->email === null) {
            return BnplProviderOutcome::failed('the_customer_gave_no_email_address', 'Tabby decides about nobody without an e-mail address.');
        }

        $reply = $this->line()->tell('api/v2/checkout', [
            'payment' => $this->paymentOf($intent, $externalIdentifier),
            'lang' => AppLanguageCode::of(app()->getLocale()) === 'ar' ? 'ar' : 'en',
            'merchant_code' => $this->merchantCode,
            'merchant_urls' => ['success' => $intent->returnUrl, 'cancel' => $intent->returnUrl, 'failure' => $intent->returnUrl],
        ]);
        if ($reply->isRefused) {
            return $this->refusalOf($reply);
        }

        $visit = $reply->says;
        if (strtolower($visit->text('status')) === 'rejected') {
            $why = $visit->text('configuration.products.installments.rejection_reason') ?: 'rejected';

            return BnplProviderOutcome::failed($why, 'Tabby does not offer instalments for this purchase.');
        }

        $reference = $visit->text('payment.id');
        $page = $visit->text('configuration.available_products.installments.0.web_url');
        if ($reference !== '' && $page !== '') {
            $this->pages->remember(self::GATEWAY, $reference, page: $page, visit: $visit->text('id'));
        }

        return new BnplProviderOutcome(
            status: AttemptStatus::Redirected,
            providerReference: $reference ?: null,
            amount: $visit->amount('payment.amount'),
            currency: $visit->text('payment.currency') ?: null,
            redirectUrl: $page ?: null,
        );
    }

    public function read(string $providerReference): BnplProviderOutcome
    {
        return $this->outcomeOf($this->payment($providerReference));
    }

    /**
     * Tabby finds a payment by its own id only, so the payments of the minutes around the start are read until one carries ours. Its list holds the
     * promises that were made and no other payment, and that is enough: the address of a page this platform never received was given to nobody.
     */
    public function find(string $externalIdentifier): BnplProviderOutcome
    {
        $startedAt = $this->startOf($externalIdentifier);
        $around = [
            'created_at__gte' => $startedAt->copy()->subMinutes(self::MINUTES_AROUND_A_START)->toIso8601ZuluString(),
            'created_at__lte' => $startedAt->copy()->addMinutes(self::MINUTES_AROUND_A_START)->toIso8601ZuluString(),
            'limit' => self::PAYMENTS_ON_A_PAGE,
        ];

        for ($page = 0; $page < self::MOST_PAGES; $page++) {
            $payments = $this->line()->ask('api/v2/payments', $around + ['offset' => $page * self::PAYMENTS_ON_A_PAGE])?->entries('payments') ?? [];
            foreach ($payments as $payment) {
                if ($payment->text('order.reference_id') === $externalIdentifier) {
                    return $this->outcomeOf($payment);
                }
            }
            if (count($payments) < self::PAYMENTS_ON_A_PAGE) {
                return BnplProviderOutcome::failed('not_found', 'Tabby has made no promise under this identifier.');
            }
        }

        return new BnplProviderOutcome(status: AttemptStatus::Pending);
    }

    /** An attempt of the engine has no row among the promises until there is a promise. */
    private function startOf(string $externalIdentifier): Carbon
    {
        $ofAPromise = BnplPaymentAttempt::query()->where('external_identifier', $externalIdentifier)->value('created_at');

        $ofAnAttempt = $ofAPromise === null && app(EngineTables::class)->has('payment_attempts')
            ? PaymentAttempt::query()->whereKey($externalIdentifier)->value('sent_at')
            : null;

        return Carbon::parse($ofAPromise ?? $ofAnAttempt);
    }

    public function capture(string $providerReference, string $amount, string $currency, string $idempotencyKey): BnplProviderOutcome
    {
        $reply = $this->line()->tell($this->addressOf($providerReference, 'captures'), ['amount' => $amount, 'reference_id' => $idempotencyKey]);

        return $reply->isRefused ? $this->refusalOf($reply) : $this->movementIn($reply->says, 'captures', $idempotencyKey) ?? $this->notSaidYet();
    }

    public function refund(string $providerReference, string $amount, string $currency, string $idempotencyKey, ?string $reason = null): BnplProviderOutcome
    {
        $reply = $this->line()->tell($this->addressOf($providerReference, 'refunds'), array_filter([
            'amount' => $amount,
            'reference_id' => $idempotencyKey,
            'reason' => $reason,
        ]));

        return $reply->isRefused ? $this->refusalOf($reply) : $this->movementIn($reply->says, 'refunds', $idempotencyKey) ?? $this->notSaidYet();
    }

    /** A promise is closed. A customer who is still at Tabby's page has promised nothing, and is stopped by closing the page. */
    public function cancel(string $providerReference, string $idempotencyKey): BnplProviderOutcome
    {
        $payment = $this->payment($providerReference);
        $status = $this->statusOf($payment);

        if (!in_array($status, ['CREATED', 'AUTHORIZED'], true)) {
            return $this->whatIsLeftOf($payment);
        }
        if ($status === 'AUTHORIZED') {
            $reply = $this->line()->tell($this->addressOf($providerReference, 'close'));

            return $reply->isRefused ? $this->refusalOf($reply) : $this->whatIsLeftOf($reply->says);
        }

        $visit = $this->pages->visitOf(self::GATEWAY, $providerReference);
        if ($visit === null) {
            return BnplProviderOutcome::failed('the_customer_is_still_at_the_page', 'The page closes by itself within minutes of its start, and nothing is promised until then.');
        }

        $reply = $this->line()->tell('api/v2/checkout/' . rawurlencode($visit) . '/cancel');

        return $reply->isRefused ? $this->refusalOf($reply) : new BnplProviderOutcome(status: AttemptStatus::Cancelled);
    }

    public function readOperation(string $providerReference, Operation $operation, string $idempotencyKey): BnplProviderOutcome
    {
        $payment = $this->payment($providerReference);

        return match ($operation) {
            Operation::Capture => $this->movementIn($payment, 'captures', $idempotencyKey),
            Operation::Refund => $this->movementIn($payment, 'refunds', $idempotencyKey),
            Operation::Cancel => $this->whatIsLeftOf($payment),
        } ?? BnplProviderOutcome::failed('not_found', 'Tabby has no record of this request.');
    }

    public function paymentNamedIn(Request $notification): ?BnplNotice
    {
        $says = GatewayAnswer::of($notification->json()->all());
        $ours = $says->text('order.reference_id') ?: null;
        $theirs = $says->text('id') ?: null;

        return $ours === null && $theirs === null ? null : new BnplNotice(externalIdentifier: $ours, providerReference: $theirs);
    }

    /** Tabby signs nothing: it sends back the header its address was registered with. An account that holds no secret vouches for no delivery. */
    public function vouchesFor(Request $notification): bool
    {
        return $this->notificationSecret !== null && hash_equals($this->notificationSecret, (string) $notification->header(self::NOTIFICATION_HEADER));
    }

    /** @return array<string, mixed> */
    private function paymentOf(BnplPaymentIntent $intent, string $externalIdentifier): array
    {
        $customer = $intent->purchase->customer;
        $address = $intent->purchase->deliveryAddress;
        $places = BigDecimal::of($intent->amount)->getScale();
        $items = array_map(fn (BnplPurchaseLine $line): array => $this->itemOf($line, $places), $intent->purchase->lines);
        $goods = BigDecimal::zero();
        $tax = BigDecimal::zero();
        foreach ($intent->purchase->lines as $position => $line) {
            $goods = $goods->plus(BigDecimal::of($items[$position]['unit_price'])->multipliedBy($line->quantity));
            $tax = $tax->plus($line->taxAmount);
        }
        $besides = $intent->besides($goods);

        return [
            'amount' => $intent->amount,
            'currency' => $intent->currency,
            'buyer' => ['phone' => $customer->phone, 'email' => $customer->email, 'name' => $customer->name],
            'shipping_address' => [
                'city' => (string) $address?->city,
                'address' => (string) $address?->line,
                'zip' => (string) $address?->postalCode,
            ],
            'order' => [
                'reference_id' => $externalIdentifier,
                'items' => $items,
                'tax_amount' => $intent->figure($tax),
                'shipping_amount' => $besides['delivery'],
                'discount_amount' => $besides['discount'],
            ],
            'buyer_history' => ['registered_since' => $customer->registeredSince?->format('Y-m-d\TH:i:s\Z')],
        ];
    }

    /**
     * Tabby is shown what a unit costs the customer, its tax included, however the shop states its prices.
     *
     * @return array<string, int|string>
     */
    private function itemOf(BnplPurchaseLine $line, int $places): array
    {
        $taxOnTop = $line->taxIsIncluded ? BigDecimal::zero() : BigDecimal::of($line->taxAmount)->dividedBy($line->quantity, $places, RoundingMode::HALF_UP);

        return [
            'title' => $line->name,
            'reference_id' => $line->reference,
            'category' => (string) $line->category,
            'quantity' => $line->quantity,
            'unit_price' => (string) $taxOnTop->plus($line->unitAmount)->toScale($places, RoundingMode::HALF_UP),
            'tax_amount' => $line->taxAmount,
        ];
    }

    private function payment(string $providerReference): GatewayAnswer
    {
        return $this->line()->ask($this->addressOf($providerReference)) ?? throw ProviderUnavailable::unreadable(self::GATEWAY, 'payment');
    }

    private function addressOf(string $providerReference, string $part = ''): string
    {
        return 'api/v2/payments/' . rawurlencode($providerReference) . ($part === '' ? '' : "/{$part}");
    }

    private function statusOf(GatewayAnswer $payment): string
    {
        return strtoupper($payment->text('status'));
    }

    /** What this payment says about the promise as a whole. */
    private function outcomeOf(GatewayAnswer $payment): BnplProviderOutcome
    {
        $reference = $payment->text('id');
        $taken = $this->takenOf($payment);
        $page = $this->pages->pageOf(self::GATEWAY, $reference);

        $status = match ($this->statusOf($payment)) {
            'CREATED' => $page === null ? AttemptStatus::Pending : AttemptStatus::Redirected,
            'AUTHORIZED' => $taken->isPositive() ? AttemptStatus::PartlyCaptured : AttemptStatus::Authorised,
            'CLOSED' => $this->isTakenWhole($payment) ? AttemptStatus::Captured : AttemptStatus::Cancelled,
            'EXPIRED' => AttemptStatus::Expired,
            'REJECTED' => AttemptStatus::Failed,
            default => throw ProviderUnavailable::unreadable(self::GATEWAY, 'status'),
        };

        return new BnplProviderOutcome(
            status: $status,
            providerReference: $reference ?: null,
            amount: $payment->amount('amount'),
            currency: $payment->text('currency') ?: null,
            redirectUrl: $status === AttemptStatus::Redirected ? $page : null,
            errorCode: $status === AttemptStatus::Failed ? 'rejected' : null,
            errorMessage: $status === AttemptStatus::Failed ? 'Tabby did not approve this customer for this purchase.' : null,
            capturedAmount: $taken->isPositive() ? (string) $taken : null,
        );
    }

    /** What became of a wish to give the promise up: done when nothing more is owed on it, and a no when it was taken whole or still stands. */
    private function whatIsLeftOf(GatewayAnswer $payment): BnplProviderOutcome
    {
        $isOver = in_array($this->statusOf($payment), ['CLOSED', 'EXPIRED', 'REJECTED'], true) && !$this->isTakenWhole($payment);

        return $isOver
            ? new BnplProviderOutcome(status: AttemptStatus::Cancelled)
            : BnplProviderOutcome::failed('nothing_was_given_up', 'Tabby says the payment was taken whole or still stands.');
    }

    private function isTakenWhole(GatewayAnswer $payment): bool
    {
        $promised = $payment->amount('amount');

        return $promised !== null && $this->takenOf($payment)->isGreaterThanOrEqualTo($promised);
    }

    private function takenOf(GatewayAnswer $payment): BigDecimal
    {
        $taken = BigDecimal::zero();
        foreach ($payment->entries('captures') as $capture) {
            $taken = $taken->plus($capture->amount('amount') ?? throw ProviderUnavailable::unreadable(self::GATEWAY, 'amount of a capture'));
        }

        return $taken;
    }

    /** The one capture or refund that carries this key, or null where the payment lists none. */
    private function movementIn(GatewayAnswer $payment, string $list, string $idempotencyKey): ?BnplProviderOutcome
    {
        foreach ($payment->entries($list) as $movement) {
            if ($movement->text('reference_id') === $idempotencyKey) {
                return new BnplProviderOutcome(
                    status: $this->statusOf($payment) === 'CLOSED' ? AttemptStatus::Captured : AttemptStatus::PartlyCaptured,
                    providerReference: $movement->text('id') ?: null,
                    amount: $movement->amount('amount'),
                );
            }
        }

        return null;
    }

    /** It did not refuse, and it does not list what it was asked for either: asked again later, by the key. */
    private function notSaidYet(): BnplProviderOutcome
    {
        return new BnplProviderOutcome(status: AttemptStatus::Pending);
    }

    private function refusalOf(ProviderReply $reply): BnplProviderOutcome
    {
        return $reply->refusal(code: 'errorType', sentence: 'error');
    }

    private function line(): ProviderConnection
    {
        return $this->connection ?? throw ProviderUnavailable::accountCannotBeUsed(self::GATEWAY);
    }
}
