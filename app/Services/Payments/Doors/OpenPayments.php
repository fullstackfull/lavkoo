<?php

namespace App\Services\Payments\Doors;

use App\Enums\Payments\PaymentState;
use App\Models\PaymentRequest;
use App\Services\Payments\BasketAPaymentStartedWith;
use App\Services\Payments\Doors\Shown\PageOfAPayment;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Storefront\MarketOfAPayment;
use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Str;

/**
 * The payments of a customer that are still undecided, so that nobody is invited to pay twice for one thing.
 *
 * The attempt is asked and not the row of the payment: a row that is not paid says nothing of whether it still may be. Nothing is read while the new way
 * of choosing is in force in no market of the shop.
 */
final readonly class OpenPayments
{
    /** Attempts that ended stand among the rows as well, so more than the last one is looked at, and not a customer's whole past. */
    private const LOOKED_AT = 10;

    public function __construct(private Container $container, private WaysToPayHere $ways, private PageOfAPayment $page)
    {
    }

    /** @param Closure(): iterable<int|string> $lines the rows of the basket that is about to be paid, read only where a payment is open */
    public function forTheBasket(int|string|null $payerId, bool $isGuest, Closure $lines): ?OpenPayment
    {
        $open = $this->of(payerId: $payerId, isGuest: $isGuest);
        $inTheBasket = $open === [] ? [] : $lines();

        return collect($open)->first(static fn (OpenPayment $payment): bool => $payment->holdsBack() && $payment->isForSomeOf($inTheBasket));
    }

    public function forTheOrder(int $orderId): ?OpenPayment
    {
        if (!$this->areKept()) {
            return null;
        }

        $attempt = collect($this->container->make(PaymentAttempts::class)->ofOrder($orderId))
            ->filter(static fn (Attempt $attempt): bool => $attempt->state->isUndecided())
            ->sortBy(static fn (Attempt $attempt): bool => $attempt->state === PaymentState::WAITING)->first();
        $payment = $attempt === null ? null : PaymentRequest::query()->find($attempt->paymentRequestId);

        return $payment === null ? null : $this->described(payment: $payment, attempt: $attempt);
    }

    /** @return list<OpenPayment> the newest first */
    public function of(int|string|null $payerId, bool $isGuest): array
    {
        if (blank($payerId) || !$this->areKept()) {
            return [];
        }

        return PaymentRequest::query()
            ->where('payer_id', (string) $payerId)
            ->where('is_paid', 0)
            ->whereIn('attribute', ['order', 'customer_order_edit_pay_due_amount', 'add_funds_to_wallet'])
            ->latest('created_at')
            ->limit(self::LOOKED_AT)
            ->get()
            ->filter(fn (PaymentRequest $payment): bool => $this->isPaidBy($payment, $payerId, $isGuest))
            ->map(fn (PaymentRequest $payment): ?OpenPayment => $this->ifUndecided($payment))
            ->filter()->values()->all();
    }

    /** What a customer who comes back, or opens the app again, is told of the payment they started; null for a payment that is not theirs. */
    public function stateOf(string $paymentId, int|string|null $payerId, bool $isGuest): ?string
    {
        if (blank($payerId) || !Str::isUuid($paymentId) || !$this->areKept()) {
            return null;
        }

        $payment = PaymentRequest::query()->find($paymentId);
        $attempt = $payment !== null && $this->isPaidBy($payment, $payerId, $isGuest) ? $this->container->make(PaymentAttempts::class)->ofPayment($paymentId) : null;

        return $attempt === null ? null : WordsOfAPayment::forTheCustomer($attempt->state);
    }

    private function areKept(): bool
    {
        return $this->ways->wereEverAsked();
    }

    private function ifUndecided(PaymentRequest $payment): ?OpenPayment
    {
        $attempt = $this->container->make(PaymentAttempts::class)->ofPayment($payment->id);

        return $attempt?->state->isUndecided() === true ? $this->described(payment: $payment, attempt: $attempt) : null;
    }

    /** A guest and a registered customer are numbered apart and may carry the same number. */
    private function isPaidBy(PaymentRequest $payment, int|string $payerId, bool $isGuest): bool
    {
        return (string) $payment->payer_id === (string) $payerId && (bool) ($this->keptWith($payment)['is_guest'] ?? false) === $isGuest;
    }

    private function described(PaymentRequest $payment, Attempt $attempt): OpenPayment
    {
        $kept = $this->keptWith($payment);

        return new OpenPayment(
            id: (string) $payment->id,
            state: $attempt->state,
            amount: (string) $payment->payment_amount,
            currency: (string) $payment->currency_code,
            market: MarketOfAPayment::namedIn($kept),
            orderId: MarketOfAPayment::orderNamedIn($kept),
            lines: BasketAPaymentStartedWith::ofThePayment($kept)?->lines()->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all() ?? [],
            startedAt: (string) $payment->created_at?->toIso8601String(),
            page: $this->page->isFor($attempt) ? PageOfAPayment::addressOf($attempt) : null,
        );
    }

    /** @return array<string, mixed> */
    private function keptWith(PaymentRequest $payment): array
    {
        return json_decode((string) $payment->additional_data, true) ?: [];
    }
}
