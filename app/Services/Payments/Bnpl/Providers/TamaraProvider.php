<?php

namespace App\Services\Payments\Bnpl\Providers;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Operation;
use App\Models\BnplAttemptOperation;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Bnpl\BnplCustomer;
use App\Services\Payments\Bnpl\BnplDeliveryAddress;
use App\Services\Payments\Bnpl\BnplNotice;
use App\Services\Payments\Bnpl\BnplPaymentIntent;
use App\Services\Payments\Bnpl\BnplProvider;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\Bnpl\BnplPurchaseLine;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\GatewayAnswer;
use App\Services\Storefront\AppLanguageCode;
use Brick\Math\BigDecimal;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use SensitiveParameter;

/**
 * Tamara, as its own documentation and its own PHP library 3.0.3 describe it (D2-09).
 *
 * **A customer's yes is not the promise yet.** Tamara calls the order `approved` and waits for the shop to accept it, and drops it after three days if
 * nobody does. So whoever reads such an order accepts it first and reads it again, and only `authorised` is a promise.
 *
 * It gives up only a promise nothing was taken of: after a partial capture the rest of it can be taken or left to lapse, and not handed back. It says
 * so itself, and its no is recorded as any other.
 *
 * **A capture carries no key of this platform's.** Tamara lists what it did under references of its own, so what became of a call that was never
 * answered is found by what is missing here: a movement of that amount whose reference no operation of this payment has recorded.
 *
 * **No payment has been made through this yet.** The merchant account and its sandbox token are the company's to obtain, and until a purchase, a
 * capture, a cancel and a refund have been seen there, no market confirms it and none offers it ({@see \App\Services\Payments\Bnpl\BnplEligibility}).
 */
final readonly class TamaraProvider implements BnplProvider
{
    public const GATEWAY = 'tamara';

    private const HOSTS = [
        GatewayAccountRegistry::ENVIRONMENT_LIVE => 'https://api.tamara.co/',
        GatewayAccountRegistry::ENVIRONMENT_TEST => 'https://api-sandbox.tamara.co/',
    ];

    /** Tamara takes no capture without the name of a courier, and the money of an order is not taken by whoever knows which one carries it. */
    private const COURIER_NOT_NAMED = 'N/A';

    private const ORDER_NOBODY_MADE = 'a-look-at-the-connection';

    /** How far Tamara's clock and this one may differ on whether a signature is still in force. */
    private const SECONDS_BETWEEN_CLOCKS = 60;

    public function __construct(
        private GatewayAccountSecrets $secrets,
        private OpenPaymentPages $pages,
        private ?ProviderConnection $connection = null,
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
            host: self::HOSTS[(string) $account->environment] ?? null,
            token: $this->secrets->read($account, 'api_key'),
            notificationSecret: $this->secrets->webhookSecret($account),
        );
    }

    /** For an account the engine opened, in its own environment. */
    public function speakingFor(AccountInUse $account): self
    {
        return $this->speaking(
            host: self::HOSTS[$account->environment] ?? null,
            token: $account->secret('api_key'),
            notificationSecret: $account->secret(GatewayAccountSecrets::WEBHOOK_SECRET),
        );
    }

    private function speaking(?string $host, #[SensitiveParameter] ?string $token, #[SensitiveParameter] ?string $notificationSecret): self
    {
        if ($token === null || $host === null) {
            throw ProviderUnavailable::accountCannotBeUsed(self::GATEWAY);
        }

        return new self(
            secrets: $this->secrets,
            pages: $this->pages,
            connection: new ProviderConnection(provider: self::GATEWAY, host: $host, credential: $token),
            notificationSecret: $notificationSecret,
        );
    }

    /** What its server answers to this token, asked for an order nobody made. Null where it did not answer. */
    public function statusForTheseKeys(): ?int
    {
        return $this->line()->statusOf('merchants/orders/reference-id/' . self::ORDER_NOBODY_MADE);
    }

    public function start(BnplPaymentIntent $intent, string $externalIdentifier): BnplProviderOutcome
    {
        $reply = $this->line()->tell('checkout', $this->orderFor($intent, $externalIdentifier));
        if ($reply->isRefused) {
            return $this->refusalOf($reply);
        }

        $reference = $reply->says->text('order_id');
        $page = $reply->says->text('checkout_url');
        if ($reference !== '' && $page !== '') {
            $this->pages->remember(self::GATEWAY, $reference, page: $page, visit: $reply->says->text('checkout_id'));
        }

        return new BnplProviderOutcome(status: AttemptStatus::Redirected, providerReference: $reference ?: null, redirectUrl: $page ?: null);
    }

    public function read(string $providerReference): BnplProviderOutcome
    {
        return $this->accepted($this->order($providerReference));
    }

    public function find(string $externalIdentifier): BnplProviderOutcome
    {
        $order = $this->line()->ask('merchants/orders/reference-id/' . rawurlencode($externalIdentifier));

        return $order === null
            ? BnplProviderOutcome::failed('not_found', 'Tamara has no order under this identifier.')
            : $this->accepted($order);
    }

    public function capture(string $providerReference, string $amount, string $currency, string $idempotencyKey): BnplProviderOutcome
    {
        $reply = $this->line()->tell('payments/capture', [
            'order_id' => $providerReference,
            'total_amount' => $this->money($amount, $currency),
            'shipping_info' => ['shipped_at' => now()->toIso8601ZuluString(), 'shipping_company' => self::COURIER_NOT_NAMED],
        ]);

        return $reply->isRefused ? $this->refusalOf($reply) : $this->done($reply->says->text('capture_id'));
    }

    public function refund(string $providerReference, string $amount, string $currency, string $idempotencyKey, ?string $reason = null): BnplProviderOutcome
    {
        $reply = $this->line()->tell('payments/simplified-refund/' . rawurlencode($providerReference), [
            'total_amount' => $this->money($amount, $currency),
            'comment' => $reason ?: 'Refund',
            'merchant_refund_id' => $idempotencyKey,
        ]);

        return $reply->isRefused ? $this->refusalOf($reply) : $this->done($reply->says->text('refund_id'));
    }

    /** A promise is cancelled. A customer who is still at Tamara's page has promised nothing, and is stopped by closing the page. */
    public function cancel(string $providerReference, string $idempotencyKey): BnplProviderOutcome
    {
        $order = $this->order($providerReference);

        return match ($this->statusOf($order)) {
            'new', 'approved' => $this->closeThePageOf($providerReference),
            'authorised', 'updated' => $this->giveUp($order),
            default => $this->whatIsLeftOf($order),
        };
    }

    public function readOperation(string $providerReference, Operation $operation, string $idempotencyKey): BnplProviderOutcome
    {
        $order = $this->order($providerReference);

        return match ($operation) {
            Operation::Capture => $this->movementNobodyRecorded($order, 'captures', 'capture_id', $operation, $idempotencyKey),
            Operation::Refund => $this->movementNobodyRecorded($order, 'refunds', 'refund_id', $operation, $idempotencyKey),
            Operation::Cancel => $this->whatIsLeftOf($order),
        };
    }

    public function paymentNamedIn(Request $notification): ?BnplNotice
    {
        $says = GatewayAnswer::of($notification->json()->all());
        $ours = $says->text('order_reference_id') ?: null;
        $theirs = $says->text('order_id') ?: null;

        return $ours === null && $theirs === null ? null : new BnplNotice(externalIdentifier: $ours, providerReference: $theirs);
    }

    /**
     * Tamara signs a token of its own with the secret of the account and sends it along, in the header or in the address.
     *
     * Checked here and not by the library the application has for such tokens, because that one refuses every secret shorter than 32 bytes and the
     * length of this one is Tamara's to choose. The algorithm is named here and never taken from the token. An account that holds no secret vouches
     * for no delivery.
     */
    public function vouchesFor(Request $notification): bool
    {
        $token = $notification->bearerToken() ?? $notification->query('tamaraToken');
        $parts = is_string($token) ? explode('.', $token) : [];
        if ($this->notificationSecret === null || count($parts) !== 3) {
            return false;
        }

        [$header, $claims, $signature] = $parts;
        $expected = hash_hmac('sha256', "{$header}.{$claims}", $this->notificationSecret, true);

        return hash_equals($expected, $this->bytesOf($signature))
            && $this->fieldsOf($header)->text('alg') === 'HS256'
            && $this->isInForce($this->fieldsOf($claims));
    }

    /** @return array<string, mixed> */
    private function orderFor(BnplPaymentIntent $intent, string $externalIdentifier): array
    {
        $customer = $intent->purchase->customer;
        $address = $intent->purchase->deliveryAddress;
        $goods = BigDecimal::zero();
        $taxOnTop = BigDecimal::zero();
        foreach ($intent->purchase->lines as $line) {
            $goods = $goods->plus($this->totalOf($line));
            $taxOnTop = $taxOnTop->plus($this->taxOnTopOf($line));
        }
        $besides = $intent->besides($goods->plus($taxOnTop));
        $page = $intent->returnUrl;

        return [
            'order_reference_id' => $externalIdentifier,
            'order_number' => $externalIdentifier,
            'description' => "Order {$externalIdentifier}",
            'country_code' => $intent->orderCountry ?? $intent->storefrontCountry,
            'locale' => AppLanguageCode::of(app()->getLocale()) === 'ar' ? 'ar_SA' : 'en_US',
            'total_amount' => $this->money($intent->amount, $intent->currency),
            'tax_amount' => $this->money((string) $taxOnTop, $intent->currency),
            'shipping_amount' => $this->money($besides['delivery'], $intent->currency),
            'discount' => ['name' => 'Discount', 'amount' => $this->money($besides['discount'], $intent->currency)],
            'items' => array_map(fn (BnplPurchaseLine $line): array => $this->itemOf($line, $intent->currency), $intent->purchase->lines),
            'consumer' => $this->nameOf($customer) + array_filter(['phone_number' => $customer->phone, 'email' => $customer->email]),
            ...($address === null ? [] : ['shipping_address' => $this->addressFor($address, $customer, $intent->orderCountry ?? $intent->storefrontCountry)]),
            'merchant_url' => [
                'success' => $page,
                'failure' => $page,
                'cancel' => $page,
                'notification' => $intent->notifyAt ?? route('payments.bnpl.notification', ['provider' => self::GATEWAY]),
            ],
            'platform' => (string) config('app.name'),
            'is_mobile' => $intent->isMadeInTheApp,
            'risk_assessment' => array_filter([
                'is_guest_user' => $customer->registeredSince === null,
                'account_creation_date' => $customer->registeredSince?->format('d-m-Y'),
            ], static fn (bool|string|null $fact): bool => $fact !== null),
        ];
    }

    /** @return array<string, mixed> */
    private function itemOf(BnplPurchaseLine $line, string $currency): array
    {
        return [
            'reference_id' => $line->reference,
            'sku' => $line->reference,
            'type' => $line->isDelivered ? 'Physical' : 'Digital',
            'name' => $line->name,
            'quantity' => $line->quantity,
            'unit_price' => $this->money($line->unitAmount, $currency),
            'total_amount' => $this->money((string) $this->totalOf($line), $currency),
            'tax_amount' => $this->money((string) $this->taxOnTopOf($line), $currency),
        ];
    }

    private function totalOf(BnplPurchaseLine $line): BigDecimal
    {
        return BigDecimal::of($line->unitAmount)->multipliedBy($line->quantity);
    }

    /** Tamara adds the tax it is shown to the price of the goods, so a tax that is already inside the price is not shown beside it. */
    private function taxOnTopOf(BnplPurchaseLine $line): BigDecimal
    {
        return $line->taxIsIncluded ? BigDecimal::zero() : BigDecimal::of($line->taxAmount);
    }

    /** @return array{first_name: string, last_name: string} Tamara asks for two names, and a customer who gave the shop one has it for both */
    private function nameOf(BnplCustomer $customer): array
    {
        $names = preg_split('/\s+/u', trim($customer->name), 2) ?: [$customer->name];

        return ['first_name' => $names[0], 'last_name' => $names[1] ?? $names[0]];
    }

    /** @return array<string, string> */
    private function addressFor(BnplDeliveryAddress $address, BnplCustomer $customer, string $market): array
    {
        return $this->nameOf($customer) + array_filter([
            'line1' => $address->line,
            'region' => $address->region,
            'city' => $address->city,
            'postal_code' => $address->postalCode,
            'country_code' => $address->country ?? $market,
            'phone_number' => $customer->phone,
        ]);
    }

    /** @return array{amount: float, currency: string} */
    private function money(string $amount, string $currency): array
    {
        return ['amount' => (float) $amount, 'currency' => $currency];
    }

    private function order(string $providerReference): GatewayAnswer
    {
        return $this->line()->ask('merchants/orders/' . rawurlencode($providerReference)) ?? throw ProviderUnavailable::unreadable(self::GATEWAY, 'order');
    }

    private function statusOf(GatewayAnswer $order): string
    {
        return strtolower($order->text('status'));
    }

    /** What this order says once a customer's yes has been accepted, where that is what it was waiting for. */
    private function accepted(GatewayAnswer $order): BnplProviderOutcome
    {
        if ($this->statusOf($order) !== 'approved') {
            return $this->outcomeOf($order);
        }

        $reference = $order->text('order_id');
        try {
            $lapsesAt = $this->line()->tell('orders/' . rawurlencode($reference) . '/authorise')->says->text('order_expiry_time');
        } catch (ProviderUnavailable) {
            // The customer's return and Tamara's own notification may accept it at the same moment, and the second is told no. The order knows.
            $lapsesAt = '';
        }

        return $this->outcomeOf($this->order($reference), $lapsesAt === '' ? null : Carbon::parse($lapsesAt)->toDateTimeImmutable());
    }

    /** What this order says about the promise as a whole. */
    private function outcomeOf(GatewayAnswer $order, ?DateTimeImmutable $lapsesAt = null): BnplProviderOutcome
    {
        $reference = $order->text('order_id');
        $promised = $this->promisedOf($order);
        $taken = BigDecimal::of($order->amount('captured_amount.amount') ?? '0');
        $page = $this->pages->pageOf(self::GATEWAY, $reference);

        $status = match ($this->statusOf($order)) {
            'new' => $page === null ? AttemptStatus::Pending : AttemptStatus::Redirected,
            'approved' => AttemptStatus::Pending,
            'authorised', 'updated' => AttemptStatus::Authorised,
            'partially_captured' => AttemptStatus::PartlyCaptured,
            'fully_captured' => AttemptStatus::Captured,
            'partially_refunded', 'fully_refunded' => $taken->isLessThan($promised) ? AttemptStatus::PartlyCaptured : AttemptStatus::Captured,
            'canceled' => AttemptStatus::Cancelled,
            'expired' => AttemptStatus::Expired,
            'declined' => AttemptStatus::Failed,
            default => throw ProviderUnavailable::unreadable(self::GATEWAY, 'status'),
        };

        return new BnplProviderOutcome(
            status: $status,
            providerReference: $reference ?: null,
            amount: (string) $promised,
            currency: $order->text('total_amount.currency') ?: null,
            redirectUrl: $status === AttemptStatus::Redirected ? $page : null,
            errorCode: $status === AttemptStatus::Failed ? 'declined' : null,
            errorMessage: $status === AttemptStatus::Failed ? 'Tamara did not approve this customer for this purchase.' : null,
            expiresAt: $lapsesAt,
            capturedAmount: $taken->isPositive() ? (string) $taken : null,
        );
    }

    /** What the order was for, less what was cancelled of it at Tamara. */
    private function promisedOf(GatewayAnswer $order): BigDecimal
    {
        return BigDecimal::of($order->amount('total_amount.amount') ?? throw ProviderUnavailable::unreadable(self::GATEWAY, 'amount'))
            ->minus($order->amount('canceled_amount.amount') ?? '0');
    }

    private function giveUp(GatewayAnswer $order): BnplProviderOutcome
    {
        $reply = $this->line()->tell('orders/' . rawurlencode($order->text('order_id')) . '/cancel', [
            'total_amount' => $this->money((string) $this->promisedOf($order), $order->text('total_amount.currency')),
        ]);

        return $reply->isRefused
            ? $this->refusalOf($reply)
            : new BnplProviderOutcome(status: AttemptStatus::Cancelled, providerReference: $reply->says->text('cancel_id') ?: null);
    }

    private function closeThePageOf(string $providerReference): BnplProviderOutcome
    {
        $visit = $this->pages->visitOf(self::GATEWAY, $providerReference);
        if ($visit === null) {
            return BnplProviderOutcome::failed('the_customer_is_still_at_the_page', 'The page closes by itself some time after its start, and nothing is promised until then.');
        }

        $reply = $this->line()->tell('checkout/' . rawurlencode($visit) . '/void', ['order_id' => $providerReference]);

        return match (true) {
            $reply->isRefused => $this->refusalOf($reply),
            $reply->says->text('order_was_voided') === '1' => new BnplProviderOutcome(status: AttemptStatus::Cancelled),
            default => new BnplProviderOutcome(status: AttemptStatus::Pending),
        };
    }

    /** What became of a wish to give the promise up: done when nothing was taken and nothing more is owed, and a no when it still stands. */
    private function whatIsLeftOf(GatewayAnswer $order): BnplProviderOutcome
    {
        return in_array($this->statusOf($order), ['canceled', 'expired', 'declined'], true)
            ? new BnplProviderOutcome(status: AttemptStatus::Cancelled)
            : BnplProviderOutcome::failed('nothing_was_given_up', 'Tamara gives up only a promise nothing was taken of, and says that this one stands.');
    }

    /** The movement Tamara lists that no operation of this payment has recorded, of the amount this one asked for. */
    private function movementNobodyRecorded(GatewayAnswer $order, string $list, string $reference, Operation $operation, string $idempotencyKey): BnplProviderOutcome
    {
        $asked = BnplAttemptOperation::query()
            ->whereHas('attempt', static fn (Builder $attempts): Builder => $attempts->where('provider_reference', $order->text('order_id')))
            ->where('operation', $operation->value)
            ->get();
        $amount = (string) $asked->firstWhere('idempotency_key', $idempotencyKey)?->getRawOriginal('amount');
        $recorded = $asked->pluck('provider_reference')->filter()->all();

        foreach ($order->entries("transactions.{$list}") as $movement) {
            $isOfThisAmount = $amount !== '' && BigDecimal::of($movement->amount('total_amount.amount') ?? '0')->isEqualTo($amount);
            if ($isOfThisAmount && !in_array($movement->text($reference), $recorded, true)) {
                return $this->done($movement->text($reference));
            }
        }

        return BnplProviderOutcome::failed('not_found', 'Tamara lists no such movement that is not recorded here already.');
    }

    /** A capture leaves money taken, and so does a refund of a part of it. The figure is the one that was asked for: Tamara names no other. */
    private function done(string $reference): BnplProviderOutcome
    {
        return new BnplProviderOutcome(status: AttemptStatus::PartlyCaptured, providerReference: $reference ?: null);
    }

    private function refusalOf(ProviderReply $reply): BnplProviderOutcome
    {
        return $reply->refusal(code: 'errors.0.error_code', sentence: 'message');
    }

    private function isInForce(GatewayAnswer $claims): bool
    {
        $now = now()->getTimestamp();
        $until = $claims->text('exp');
        $from = $claims->text('nbf');

        return ($until === '' || (int) $until + self::SECONDS_BETWEEN_CLOCKS > $now) && ($from === '' || (int) $from - self::SECONDS_BETWEEN_CLOCKS <= $now);
    }

    private function fieldsOf(string $part): GatewayAnswer
    {
        return GatewayAnswer::of(json_decode($this->bytesOf($part), true));
    }

    private function bytesOf(string $part): string
    {
        return (string) base64_decode(strtr($part, '-_', '+/'), true);
    }

    private function line(): ProviderConnection
    {
        return $this->connection ?? throw ProviderUnavailable::accountCannotBeUsed(self::GATEWAY);
    }
}
