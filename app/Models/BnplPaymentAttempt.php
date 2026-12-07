<?php

namespace App\Models;

use App\Casts\BnplAmountInItsCurrency;
use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Operation;
use App\Services\Storefront\StorefrontCurrency;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One attempt to pay one `payment_requests` row through a buy-now-pay-later provider (D2-09).
 *
 * @property string $provider
 * @property string $payment_request_id
 * @property string $external_identifier
 * @property string|null $provider_reference
 * @property string|null $storefront_country
 * @property string $status
 */
class BnplPaymentAttempt extends Model
{
    protected $table = 'bnpl_payment_attempts';

    protected $guarded = ['id'];

    protected $casts = [
        'requested_amount' => BnplAmountInItsCurrency::class . ':requested_currency',
        'authorised_amount' => BnplAmountInItsCurrency::class . ':authorised_currency',
        // Both totals are counted in the currency that was AUTHORISED, not the one requested: a provider that
        // authorises in another currency is a `Mismatch` and captures nothing, so there is no state in which these
        // two are denominated in the requested one.
        'captured_amount' => BnplAmountInItsCurrency::class . ':authorised_currency',
        'refunded_amount' => BnplAmountInItsCurrency::class . ':authorised_currency',
        'attempt_number' => 'integer',
        'hook_attempts' => 'integer',
        'authorised_at' => 'datetime',
        'expires_at' => 'datetime',
        'released_at' => 'datetime',
        'hook_completed_at' => 'datetime',
    ];

    public function operations(): HasMany
    {
        return $this->hasMany(BnplAttemptOperation::class, 'attempt_id');
    }

    public function statusEnum(): AttemptStatus
    {
        return AttemptStatus::tryFrom((string) $this->status) ?? AttemptStatus::Created;
    }

    public function paymentRequest(): ?PaymentRequest
    {
        return PaymentRequest::find($this->payment_request_id);
    }

    /**
     * What is still capturable: the authorised amount less what has already been captured.
     *
     * Read from the stored totals rather than from the operation rows, because a caller deciding whether to capture
     * holds a locked attempt row and the totals move in the same transaction as the rows that change them. A reader
     * who wants the rows' own answer calls {@see settledTotalOf()}, and
     * `tests/Feature/Payments/Bnpl/BnplSettlementTest` asserts the two agree after every operation.
     */
    public function capturableRemainder(): string
    {
        return $this->neverBelowZero(
            BigDecimal::of((string) ($this->getRawOriginal('authorised_amount') ?? '0'))
                ->minus((string) $this->getRawOriginal('captured_amount')),
        );
    }

    /** What is still refundable: what was captured less what has already been sent back. */
    public function refundableRemainder(): string
    {
        return $this->neverBelowZero(
            BigDecimal::of((string) $this->getRawOriginal('captured_amount'))
                ->minus((string) $this->getRawOriginal('refunded_amount')),
        );
    }

    /**
     * A remainder, stated the way every other money reader on this attempt states an amount: never below zero, and at
     * the decimals its currency actually has.
     *
     * Never below zero because "how much is left" has no negative answer, and a caller comparing a request against a
     * negative remainder would refuse nothing.
     *
     * At the currency's own decimals because a remainder is READ -- by an operator deciding what to capture, by a
     * screen, by a report -- and subtraction answers at the narrowest scale that is exact, so 100.000 less 70.000 is
     * `30` and a dinar remainder would print with no fils. The amount checks are unaffected either way, since
     * {@see BigDecimal::isGreaterThan()} compares by value and not by scale.
     *
     * **`BigNumber::max()` is STATIC in brick/math**, so the `$total->max(BigDecimal::zero())` this method replaced
     * was a static call with one argument and answered **zero for every input** -- which made the first capture of a
     * 100-dinar promise read as asking for more than was left. Caught by
     * `BnplCaptureCancelAndRefundHappenOnceTest::test_the_same_capture_asked_twice_takes_the_money_once` before any
     * of this ran anywhere, which is the argument for driving a new money path through its real tables at once.
     */
    private function neverBelowZero(BigDecimal $total): string
    {
        $places = app(StorefrontCurrency::class)->decimalsOf(
            (string) ($this->authorised_currency ?? $this->requested_currency ?? ''),
        );

        return (string) ($total->isNegative() ? BigDecimal::zero() : $total)->toScale($places, RoundingMode::HALF_UP);
    }

    /** The operation rows' own total for one operation, counting only those the provider settled. */
    public function settledTotalOf(Operation $operation): string
    {
        $total = $this->operations()
            ->where('operation', $operation->value)
            ->where('state', BnplAttemptOperation::SUCCEEDED)
            ->sum('amount');

        return $this->neverBelowZero(BigDecimal::of((string) $total));
    }

    /** Is a process inside this attempt's order hook right now, or did one die in it? */
    public function hookIsUnfinished(): bool
    {
        return $this->released_at !== null && $this->hook_completed_at === null;
    }

    /** Attempts reconciliation should still ask the provider about. */
    public function scopeInFlight(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(
            static fn (AttemptStatus $status): string => $status->value,
            array_filter(AttemptStatus::cases(), static fn (AttemptStatus $status): bool => $status->isInFlight()),
        ));
    }

    /** Attempts the shop has been promised money on and has not taken all of. */
    public function scopeCapturable(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(
            static fn (AttemptStatus $status): string => $status->value,
            array_filter(AttemptStatus::cases(), static fn (AttemptStatus $status): bool => $status->isCapturable()),
        ));
    }
}
