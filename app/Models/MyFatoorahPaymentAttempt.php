<?php

namespace App\Models;

use App\Casts\PaymentAmountInItsCurrency;
use App\Enums\MyFatoorah\AttemptStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

/**
 * One attempt to pay one `payment_requests` row through MyFatoorah.
 *
 * @property string $payment_request_id
 * @property string $external_identifier
 * @property string|null $invoice_id
 * @property string|null $payment_id
 * @property int|null $gateway_account_id
 * @property string $status
 */
class MyFatoorahPaymentAttempt extends Model
{
    /** Which merchant account an attempt was made through: a company's own (`payment_gateway_accounts.id`), or the platform's. */
    public const ACCOUNT_COLUMN = 'gateway_account_id';

    /** The platform's own merchant account, which is no row of payment_gateway_accounts. */
    public const THE_PLATFORMS_ACCOUNT = 0;

    protected $table = 'myfatoorah_payment_attempts';

    protected $guarded = ['id'];

    protected $casts = [
        // `decimal:2` until 2026-12-04, and it ROUNDED on the way out rather than annotating: a dinar payment stored whole in the
        // `decimal(24,3)` column a migration had already made room for reached every reader as two places, which undid the arithmetic at
        // the last step. App\Casts\PaymentAmountInItsCurrency reads each amount at the places the currency BESIDE IT has, and answers two
        // for every currency until this gateway's own switch is on.
        'expected_amount' => PaymentAmountInItsCurrency::class . ':expected_currency',
        'captured_amount' => PaymentAmountInItsCurrency::class . ':captured_currency',
        'attempt_number' => 'integer',
        'gateway_account_id' => 'integer',
        'verification_attempts' => 'integer',
        'last_response_summary' => 'array',
        'verified_at' => 'datetime',
        'last_verified_at' => 'datetime',
        'settled_at' => 'datetime',
        'hook_started_at' => 'datetime',
        'hook_completed_at' => 'datetime',
        'hook_attempts' => 'integer',
        'live_slot' => 'integer',
        'expires_at' => 'datetime',
    ];

    /** Is a process inside this attempt's success hook right now? */
    public function hookLeaseIsLive(): bool
    {
        return $this->hook_started_at !== null
            && $this->hook_completed_at === null
            && $this->hook_started_at->addMinutes(max(1, (int) config('myfatoorah.hook_lease_minutes', 15)))->isFuture();
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(MyFatoorahRefund::class, 'payment_attempt_id');
    }

    public function paymentRequest(): ?PaymentRequest
    {
        return PaymentRequest::find($this->payment_request_id);
    }

    public function statusEnum(): AttemptStatus
    {
        return AttemptStatus::tryFrom((string) $this->status) ?? AttemptStatus::Created;
    }

    /** Has this attempt's success hook already been run? The one question settlement must answer. */
    public function isSettled(): bool
    {
        return $this->settled_at !== null;
    }

    /** Attempts reconciliation should chase: not finished, and not older than the configured window. */
    public function scopeInFlight(Builder $query): Builder
    {
        return $query->whereIn('status', [
            AttemptStatus::Created->value,
            AttemptStatus::Redirected->value,
            AttemptStatus::Pending->value,
        ]);
    }

    /** Can an attempt say whose merchant account it was made through? Not before the migration that adds the column has run. */
    public static function sayWhoseTheyAre(): bool
    {
        return Schema::hasColumn((new self())->getTable(), self::ACCOUNT_COLUMN);
    }

    /**
     * Attempts made through the merchant account this one was made through, the sandbox being another merchant than production. Invoices and
     * payments are numbered by each merchant for itself, so a number is only ever compared among these.
     *
     * Every attempt, for a row read before the migration that adds the column has run: until then the table holds the platform's alone.
     */
    public function scopeOfTheMerchantOf(Builder $query, self $attempt): Builder
    {
        return array_key_exists(self::ACCOUNT_COLUMN, $attempt->getAttributes())
            ? $query->where(self::ACCOUNT_COLUMN, $attempt->getAttribute(self::ACCOUNT_COLUMN))->where('mode', $attempt->mode)
            : $query;
    }

    /**
     * Total already asked of MyFatoorah for this attempt, counting requests that are still being
     * reviewed. A refund that failed outright asked for nothing and is excluded.
     */
    public function refundedOrPendingTotal(): string
    {
        return (string) $this->refunds()
            ->whereIn('status', ['requested', 'pending', 'executed'])
            ->sum('amount');
    }
}
