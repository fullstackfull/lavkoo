<?php

namespace App\Services\Payments\Iraq\Wayl;

use App\Enums\Payments\PaymentState;
use App\Services\Payments\Local\ProviderReply;

/**
 * The words of Wayl for a link, as states of a payment. Wayl lists them and explains none, so only `Complete` takes money by itself.
 *
 * `Processing` is not paid and may become so: it holds every other payment of the order back. `Delivered` speaks of the goods, and is the same collection
 * only where Wayl also says when it was completed. Whatever contradicts itself waits for a person.
 */
final class WaylLinkState
{
    public static function of(ProviderReply $link): PaymentState
    {
        $wasCompleted = $link->text('completedAt') !== '';

        return match ($link->text('status')) {
            'Created', 'Pending' => $wasCompleted ? PaymentState::IN_REVIEW : PaymentState::WAITING,
            'Processing' => PaymentState::AUTHORISED,
            'Complete' => PaymentState::COLLECTED,
            'Delivered' => $wasCompleted ? PaymentState::COLLECTED : PaymentState::IN_REVIEW,
            'Cancelled' => $wasCompleted ? PaymentState::IN_REVIEW : PaymentState::CANCELLED,
            'Rejected' => $wasCompleted ? PaymentState::IN_REVIEW : PaymentState::FAILED,
            'Returned' => PaymentState::IN_REVIEW,
            default => PaymentState::UNKNOWN,
        };
    }
}
