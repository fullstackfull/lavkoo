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
 * @property string $second_reference
 */
class PaymentFollowUp extends Model
{
    /** Not known to be paid: its gateway is asked again at `next_ask_at`. Nobody has anything to do about it. */
    public const ASKING = 'asking';

    /** The money was taken and no order stands against it. */
    public const UNBUILT = 'unbuilt';

    /** The order costs more than was paid for it, and waits. */
    public const SHORT = 'short';

    /** More was paid than the order costs. The rest is with the shop until a person has decided about it. */
    public const OVER = 'over';

    /** A second transaction took money for a payment that was paid already. Its row stands beside the one of the payment itself. */
    public const TWICE = 'twice';

    public const CLOSED = 'closed';

    /** What stands in the list of the administration. */
    public const OPEN_CASES = [self::UNBUILT, self::SHORT, self::OVER, self::TWICE];

    protected $table = 'payment_follow_ups';

    protected $guarded = ['id'];

    protected $casts = [
        'times_asked' => 'integer',
        'build_attempts' => 'integer',
        'paid_amount' => 'float',
        'ordered_amount' => 'float',
        'second_amount' => 'float',
        'next_ask_at' => 'datetime',
        'next_build_at' => 'datetime',
        'customer_told_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(PaymentRequest::class, 'payment_id');
    }

    /** The rows of the payments themselves, without those of a second transaction. */
    public function scopeOfPayments(Builder $query): Builder
    {
        return $query->where('second_reference', '');
    }

    public function scopeOpenCases(Builder $query): Builder
    {
        return $query->whereIn('state', self::OPEN_CASES);
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN_CASES, true);
    }

    /** What was closed is the question what the gateway meant. Money that comes after that is another matter and is shown again. */
    public function wasClosedBeforeTheMoney(): bool
    {
        return $this->state === self::CLOSED && in_array($this->reason, [PaymentFollowUps::ANSWER_TO_BE_READ, PaymentFollowUps::STILL_OPEN_AT_THE_GATEWAY, PaymentFollowUps::NOT_ITS_MONEY], true);
    }

    public function reasonInWords(): string
    {
        return match ($this->state) {
            self::SHORT => translate('the_order_costs_more_than_was_paid'),
            self::OVER => translate('more_was_paid_than_the_order_costs'),
            self::TWICE => translate('the_same_payment_was_taken_twice'),
            default => $this->whyThereIsNoOrder(),
        };
    }

    private function whyThereIsNoOrder(): string
    {
        return match ($this->reason) {
            PaymentFollowUps::BASKET_NOT_KEPT => translate('the_basket_that_was_paid_for_was_not_kept'),
            PaidBasketCannotBeOrderedException::PRODUCT_GONE => translate('a_product_of_the_basket_is_not_in_the_shop_any_more'),
            PaidBasketCannotBeOrderedException::ORDERED_ANOTHER_WAY => translate('the_same_basket_was_ordered_another_way'),
            PaymentFollowUps::NOTHING_TO_ORDER => translate('nothing_was_left_to_order'),
            PaymentFollowUps::PAID_FOR_ALREADY => translate('the_same_thing_had_already_been_paid_for'),
            PaymentFollowUps::ORDER_WAS_CANCELLED => translate('the_order_had_been_cancelled_before_the_money_came'),
            PaymentFollowUps::NO_LONGER_HELD => translate('the_goods_were_no_longer_held_when_the_money_came'),
            PaymentFollowUps::TAKEN_AND_NOT_CONFIRMED => translate('the_gateway_took_money_that_does_not_match_the_payment'),
            PaymentFollowUps::ANSWER_TO_BE_READ => $this->whatTheGatewaySaid(),
            PaymentFollowUps::ENDED_BY_A_PERSON => translate('the_money_came_after_this_payment_was_ended_by_hand'),
            PaymentFollowUps::STILL_OPEN_AT_THE_GATEWAY => translate('the_order_was_cancelled_and_its_payment_is_still_open_at_the_gateway'),
            PaymentFollowUps::NOT_ITS_MONEY => translate('two_people_said_it_is_not_the_money_of_this_payment'),
            PaymentFollowUps::NOT_CARRIED_OUT => translate('what_was_paid_for_was_not_carried_out'),
            default => translate('the_order_could_not_be_written'),
        };
    }

    /** The connector's own word for what did not fit stands behind the sentence, for whoever asks the gateway about it. */
    private function whatTheGatewaySaid(): string
    {
        $said = PaymentAttemptEvent::query()
            ->whereIn('attempt_id', PaymentAttempt::query()->where('payment_request_id', $this->payment_id)->select('id'))
            ->whereNotNull('said')->orderByDesc('id')->value('said');

        return translate('the_gateway_gave_an_answer_a_person_has_to_read') . ($said === null ? '' : ' (' . str_replace('_', ' ', $said) . ')');
    }
}
