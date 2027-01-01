<?php

namespace App\Models;

use App\Services\Payments\Settlements\Enums\ChargedFor;
use App\Services\Payments\Settlements\Enums\ChargedHow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One charge of a provider. It goes with its profile: what an approved profile charges is not changed.
 *
 * @property ChargedFor $charged_for
 * @property ChargedHow $method
 * @property bool|null $is_given_back null while nobody knows whether this fee comes back with a refund
 */
class PaymentSettlementTariff extends Model
{
    protected $table = 'payment_settlement_tariffs';

    protected $guarded = ['id'];

    protected $casts = [
        'profile_id' => 'integer',
        'charged_for' => ChargedFor::class,
        'method' => ChargedHow::class,
        'percent' => 'string',
        'fixed' => 'string',
        'steps' => 'array',
        'least' => 'string',
        'most' => 'string',
        'tax_percent' => 'string',
        'is_given_back' => 'boolean',
    ];

    protected static function booted(): void
    {
        $guard = static function (self $tariff): void {
            if ($tariff->profile()->first()?->wasApproved()) {
                throw new LogicException('The charges of an approved settlement profile are not changed: write a new profile from a later day.');
            }
        };
        static::creating($guard);
        static::updating($guard);
        static::deleting($guard);
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PaymentSettlementProfile::class, 'profile_id');
    }
}
