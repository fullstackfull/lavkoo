<?php

namespace App\Models;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\FrozenRoute;
use App\Services\Payments\Engine\Data\PaysFrom;
use App\Services\Payments\Engine\Data\ShownToPay;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * One attempt to take money, and the route it was started through. The columns of the route are written once and refused afterwards.
 *
 * @property string $id
 * @property string $payment_request_id
 * @property string|null $subject what is paid for, the same for every attempt to pay for it
 * @property PaymentState $state
 * @property AttemptRaised|null $raised why a person has to look at it
 */
class PaymentAttempt extends Model
{
    use HasUuids;

    /** What the contract said when the payment began. */
    public const UNDER_WHICH_CONTRACT = ['contract_country', 'merchant_country', 'contract_reference', 'branch_code', 'order_country', 'products', 'ability'];

    /** What the customer chose, and the number of the account for it. */
    public const BY_WHICH_WAY = ['way', 'programme', 'plan', 'integration', 'payer_mark'];

    public const FROZEN = [
        'payment_request_id', 'market', 'company_id', 'gateway', 'account_id', 'assignment_id', 'external_merchant', 'region', 'environment',
        'credentials_version', 'settlement_profile_id', 'settings_version', 'amount', 'currency', 'units', 'channel', 'reference_scope',
        ...self::UNDER_WHICH_CONTRACT,
        ...self::BY_WHICH_WAY,
    ];

    protected $table = 'payment_attempts';

    protected $guarded = [];

    protected $hidden = ['pays_from'];

    protected $casts = [
        'state' => PaymentState::class,
        'raised' => AttemptRaised::class,
        'kept' => 'array',
        'products' => 'array',
        'shown' => 'array',
        'shown_until' => 'datetime',
        'pays_from' => 'encrypted:array',
        'company_id' => 'integer',
        'account_id' => 'integer',
        'assignment_id' => 'integer',
        'order_id' => 'integer',
        'credentials_version' => 'integer',
        'settlement_profile_id' => 'integer',
        'settings_version' => 'integer',
        'units' => 'integer',
        'held_until' => 'datetime',
        'sent_at' => 'datetime',
        'heard_at' => 'datetime',
        'collected_at' => 'datetime',
        'carried_out_at' => 'datetime',
        'ended_by' => 'integer',
        'ended_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (self $attempt): void {
            if ($attempt->isDirty(self::FROZEN)) {
                throw new LogicException('The route of an attempt is written once: ' . implode(', ', array_intersect(array_keys($attempt->getDirty()), self::FROZEN)));
            }
        });
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(PaymentRequest::class, 'payment_request_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentAttemptEvent::class, 'attempt_id')->orderBy('id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentAttemptRefund::class, 'attempt_id');
    }

    /** What it paid for was carried out before the other one began, so the other one is for something new: a second due of one order, a basket filled again. In the same second it is not said to be, and a person looks. */
    public function wasFinishedBefore(self $attempt): bool
    {
        return $this->carried_out_at !== null && $this->carried_out_at < $attempt->created_at;
    }

    public function chosenWay(): ?ChosenWay
    {
        $kind = PaymentMethodKind::tryFrom((string) $this->way);

        return $kind === null ? null : new ChosenWay(kind: $kind, programme: $this->programme, plan: $this->plan, integration: $this->integration);
    }

    /** The customer holds a number, a picture or a request that takes money anywhere, without coming back here. */
    public function mayBePaidElsewhere(): bool
    {
        return $this->shown !== null && in_array($this->state, [PaymentState::SENT, PaymentState::WAITING, PaymentState::UNKNOWN], true)
            && ($this->shown_until === null || $this->shown_until->isFuture());
    }

    /** Null too where the address was locked with a key this installation no longer has: the order can still be read, and nobody is asked to pay from an address that is not known. */
    public function paysFrom(): ?PaysFrom
    {
        try {
            return $this->pays_from === null ? null : new PaysFrom(...$this->pays_from);
        } catch (DecryptException $unreadable) {
            report($unreadable);

            return null;
        }
    }

    public function toAttempt(): Attempt
    {
        return new Attempt(
            id: (string) $this->id,
            paymentRequestId: (string) $this->payment_request_id,
            orderGroupId: $this->order_group_id,
            route: new FrozenRoute(
                market: $this->market,
                company: $this->company_id,
                gateway: $this->gateway,
                accountId: $this->account_id,
                assignmentId: $this->assignment_id,
                externalMerchant: $this->external_merchant,
                region: $this->region,
                environment: $this->environment,
                credentialsVersion: $this->credentials_version,
                settlementProfileId: $this->settlement_profile_id,
                settingsVersion: $this->settings_version,
                amount: $this->amount,
                currency: $this->currency,
                units: $this->units,
                channel: $this->channel,
                contractCountry: $this->contract_country,
                merchantCountry: $this->merchant_country,
                contractReference: $this->contract_reference,
                branchCode: $this->branch_code,
                orderCountry: $this->order_country,
                products: $this->products ?? [],
                ability: $this->ability,
                way: $this->chosenWay(),
            ),
            state: $this->state,
            providerReference: $this->provider_reference,
            idempotencyKey: $this->idempotency_key,
            kept: $this->kept ?? [],
            raised: $this->raised?->value,
            shown: $this->shown === null ? null : new ShownToPay(...$this->shown),
            paysFrom: $this->paysFrom(),
        );
    }
}
