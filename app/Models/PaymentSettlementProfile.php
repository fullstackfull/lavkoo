<?php

namespace App\Models;

use App\Services\Payments\Settlements\Enums\ProfileState;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Where the money of a merchant account is booked and when it is due, from a day. Once approved only its end and its closed period move, because payments
 * point at it for good; everything else is said by a new row.
 *
 * @property int $id
 * @property int $merchant_account_id
 * @property ProfileState $state
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 */
class PaymentSettlementProfile extends Model
{
    private const MOVES_AFTER_APPROVAL = ['ends_on', 'closed_until', 'updated_at'];

    protected $table = 'payment_settlement_profiles';

    protected $guarded = ['id'];

    protected $casts = [
        'merchant_account_id' => 'integer',
        'company_id' => 'integer',
        'starts_on' => 'immutable_date',
        'ends_on' => 'immutable_date',
        'closed_until' => 'immutable_date',
        'state' => ProfileState::class,
        'books' => 'array',
        'tolerances' => 'array',
        'cycle_day' => 'integer',
        'days_to_arrive' => 'integer',
        'days_of_grace' => 'integer',
        'statement_source_id' => 'integer',
        'responsible_id' => 'integer',
        'proposed_by' => 'integer',
        'approved_by' => 'integer',
        'proposed_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (self $profile): void {
            if ($profile->wasApproved() && array_diff(array_keys($profile->getDirty()), self::MOVES_AFTER_APPROVAL) !== []) {
                throw new LogicException('An approved settlement profile is not changed: payments point at it. Write a new one from a later day.');
            }
        });
        static::deleting(static function (self $profile): void {
            if ($profile->wasApproved()) {
                throw new LogicException('An approved settlement profile is not deleted: payments point at it.');
            }
        });
    }

    public function wasApproved(): bool
    {
        return $this->getRawOriginal('state') === ProfileState::Approved->value;
    }

    public function tariffs(): HasMany
    {
        return $this->hasMany(PaymentSettlementTariff::class, 'profile_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(PaymentGatewayAccount::class, 'merchant_account_id');
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'responsible_id');
    }

    /** How much apart is still the same, and nought wherever nobody approved a figure for this currency. */
    public function toleranceIn(string $currency): string
    {
        return (string) (($this->tolerances ?? [])[$currency] ?? '0');
    }
}
