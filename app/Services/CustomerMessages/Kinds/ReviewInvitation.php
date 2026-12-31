<?php

namespace App\Services\CustomerMessages\Kinds;

use App\Mail\ReviewInvitationMail;
use App\Models\CustomerMessage;
use App\Models\Order;
use App\Services\CustomerMessages\MessageDraft;
use App\Services\CustomerMessages\OrdersToReview;
use App\Services\CustomerMessages\WritesAMessage;
use Illuminate\Support\Facades\Mail;

/** How was it? Asked once for an order, while there is something in it the customer has not said anything about. */
final class ReviewInvitation implements WritesAMessage
{
    public function __construct(private readonly OrdersToReview $orders)
    {
    }

    public function draft(CustomerMessage $message): ?MessageDraft
    {
        $order = Order::query()->with('details')->find($message->order_id);
        $names = $order === null ? [] : $this->orders->notReviewedYet(order: $order);
        if ($names === []) {
            return null;
        }

        return new MessageDraft(
            title: translate('how_was_it'),
            text: strtr(translate('you_have_had_:product_for_some_days_a_word_from_you_helps_others_to_choose'), [':product' => $names[0]]),
            link: (string) $this->page(message: $message),
            push: ['type' => 'order', 'order_id' => (string) $order->id, 'opens' => 'order'],
            words: ['product.name' => $names[0], 'order.id' => (string) $order->id],
            letter: ['names' => array_slice($names, 0, 5)],
        );
    }

    public function page(CustomerMessage $message): ?string
    {
        return route('account-order-details-reviews', ['id' => $message->order_id]);
    }

    public function mail(string $email, MessageDraft $draft, ?string $unsubscribeUrl): void
    {
        Mail::to($email)->send(new ReviewInvitationMail(draft: $draft, unsubscribeUrl: $unsubscribeUrl));
    }
}
