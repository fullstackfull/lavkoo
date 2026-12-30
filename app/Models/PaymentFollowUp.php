<?php

namespace App\Models;

use App\Exceptions\PaidBasketCannotBeOrderedException;
use App\Services\Payments\PaymentFollowUps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What is still to be done about one payment. Written by {@see PaymentFollowUps} alone.
 *
 * @property string $payment_id
 * @property string $state
 * @property string|null $reason
 */
class PaymentFollowUp extends Model
{
    /** Not known to be paid: its gateway is asked again at `next_ask_at`. Nobody has anything to do about it. */
    public const ASKING = 'asking';

    /** The money was taken and no order stands against it. */
    public const UNBUILT = 'unbuilt';

    /** The order costs more than was paid for it, and waits. */
    public const SHORT = 'short';

    public const CLOSED = 'closed';

    /** What stands in the list of the administration. */
    public const OPEN_CASES = [self::UNBUILT, self::SHORT];

    protected $table = 'payment_follow_ups';

    protected $guarded = ['id'];

    protected $casts = [
        'times_asked' => 'integer',
        'build_attempts' => 'integer',
        'paid_amount' => 'float',
        'ordered_amount' => 'float',
        'next_ask_at' => 'datetime',
        'next_build_at' => 'datetime',
        'customer_told_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(PaymentRequest::class, 'payment_id');
    }

    public function scopeOpenCases(Builder $query): Builder
    {
        return $query->whereIn('state', self::OPEN_CASES);
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN_CASES, true);
    }

    public function reasonInWords(): string
    {
        return match ($this->reason) {
            PaidBasketCannotBeOrderedException::PRODUCT_GONE => translate('a_product_of_the_basket_is_not_in_the_shop_any_more'),
            PaidBasketCannotBeOrderedException::ORDERED_ANOTHER_WAY => translate('the_same_basket_was_ordered_another_way'),
            PaymentFollowUps::NOTHING_TO_ORDER => translate('nothing_was_left_to_order'),
            PaymentFollowUps::TAKEN_AND_NOT_CONFIRMED => translate('the_gateway_took_money_that_does_not_match_the_payment'),
            PaymentFollowUps::NOT_CARRIED_OUT => translate('what_was_paid_for_was_not_carried_out'),
            default => translate('the_order_could_not_be_written'),
        };
    }
}
