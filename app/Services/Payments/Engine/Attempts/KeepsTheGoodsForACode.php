<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Models\PaymentRequest;
use App\Services\Checkout\UnitsHeldWhilePaying;
use App\Services\Payments\Engine\Settings\SettingsInForce;
use Illuminate\Container\Attributes\Singleton;

/**
 * A number to pay at a shop round the corner is paid in hours, and the goods of a basket are kept for minutes. A shop may keep them longer for such a way, and
 * never longer than the number itself can be paid. Nobody else can buy them meanwhile, so they are let go of as soon as the payment is over.
 */
#[Singleton]
final class KeepsTheGoodsForACode
{
    private const OVER = [PaymentState::CANCELLED, PaymentState::EXPIRED, PaymentState::FAILED];

    public function __construct(private readonly SettingsInForce $settings, private readonly WhatIsPaidFor $paidFor, private readonly UnitsHeldWhilePaying $units)
    {
    }

    /**
     * As it is sent, because the provider is asked for a code that ends with the hold. Only what is still kept is kept longer: goods that were let go of may be
     * somebody else's by now.
     */
    public function keep(PaymentAttempt $attempt): void
    {
        $way = $attempt->toAttempt()->route->way;
        $hours = $way === null || $attempt->held_until === null ? null : $this->settings->ofAttempt(attempt: $attempt)->hoursHeldFor(way: $way);
        $until = now()->addHours($hours ?? 0);
        $shopper = $hours === null ? null : $this->paidFor->shopperOf(payment: PaymentRequest::query()->findOrFail($attempt->payment_request_id));
        if ($shopper !== null && $until->isAfter($attempt->held_until) && $this->units->keepFor(attemptId: (string) $attempt->id, shopper: $shopper, until: $until)) {
            $attempt->held_until = $until;
        }
    }

    /** The provider gave a code that ends sooner than was asked for. */
    public function notLongerThanTheCode(PaymentAttempt $attempt): void
    {
        $end = $attempt->shown_until;
        if ($end !== null && $attempt->held_until?->isAfter($end) && $this->units->keepOnlyUntil(attemptId: (string) $attempt->id, until: $end)) {
            $attempt->held_until = $end;
        }
    }

    /** Ended, or what it paid for was carried out. Money a person has to look at first keeps them until their time is over. */
    public function letGoWhenOver(PaymentAttempt $attempt): void
    {
        if ($attempt->carried_out_at !== null || in_array($attempt->state, self::OVER, true)) {
            $this->units->letGoOfAttempt(attemptId: (string) $attempt->id);
        }
    }
}
