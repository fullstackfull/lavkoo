<?php

namespace App\Services\Payments\Doors;

use App\Enums\Payments\RefundState;
use App\Models\PaymentAttemptRefund;

/** What the gateways answered to one decision to give money back. Only a whole yes lets the decision be written down as paid. */
final readonly class WhatBecameOfARefund
{
    /** @param list<PaymentAttemptRefund> $refunds the one of each payment it came out of */
    public function __construct(public array $refunds, private ?string $whyNot = null)
    {
    }

    public static function refused(string $inWords): self
    {
        return new self(refunds: [], whyNot: $inWords);
    }

    public function isDone(): bool
    {
        return $this->whyNot === null && $this->refunds !== [] && $this->stillOpen() === null;
    }

    /** For the employee who pressed the button. */
    public function inWords(): string
    {
        if ($this->whyNot !== null) {
            return $this->whyNot;
        }

        return match ($this->stillOpen()) {
            null => translate('the_gateway_gave_this_money_back'),
            RefundState::CLAIMED => translate('the_gateway_cannot_give_this_back_so_it_waits_for_a_person_in_refunds_to_finish_by_hand'),
            RefundState::REFUSED => translate('the_gateway_refused_to_give_this_money_back_and_nothing_was_sent'),
            RefundState::WAITING => translate('the_gateway_took_this_refund_and_has_not_finished_it_yet_look_again_later'),
            default => translate('nobody_knows_yet_whether_the_gateway_gave_this_back_it_is_not_sent_again'),
        };
    }

    public function tone(): string
    {
        return match ($this->stillOpen()) {
            null => 'success',
            RefundState::REFUSED => 'danger',
            RefundState::WAITING => 'info',
            default => 'warning',
        };
    }

    private function stillOpen(): ?RefundState
    {
        foreach ($this->refunds as $refund) {
            if (!in_array($refund->state, [RefundState::GIVEN_BACK, RefundState::BY_HAND], true)) {
                return $refund->state;
            }
        }

        return null;
    }
}
