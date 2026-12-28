<?php

namespace App\Services\Notification;

use App\Services\PushNotificationService;

/**
 * The push messages of one kind of reader in the order in which life sends them: first the road of the order, stop by stop, then what may
 * happen to it on the way, then what has nothing to do with the road.
 *
 * It says of every message what the phone will show above it and which words in braces are filled in when it is sent; {@see \App\Traits\PushNotificationTrait}
 * fills them for an order and for a chat and sends every other message letter for letter.
 */
class RoadOfMessages
{
    private const ROADS = [
        'customer' => [
            'road' => ['order_pending_message', 'order_confirmation_message', 'order_processing_message', 'out_for_delivery_message', 'order_delivered_message'],
            'turns' => ['order_edit_message', 'order_edit_return_amount_message', 'order_failed_message', 'order_canceled', 'order_returned_message', 'order_refunded_message', 'refund_request_canceled_message'],
            'beside' => ['message_from_seller', 'message_from_delivery_man', 'message_from_admin', 'fund_added_by_admin_message', 'your_referred_customer_has_been_place_order', 'your_referred_customer_order_has_been_delivered'],
        ],
        'seller' => [
            'road' => ['new_order_message', 'delivery_man_assign_by_admin_message', 'order_delivered_message'],
            'turns' => ['order_edit_message', 'order_edit_due_payment_message', 'order_canceled', 'refund_request_message', 'refund_request_status_changed_by_admin', 'refund_request_canceled_message', 'order_refunded_message'],
            'beside' => ['message_from_customer', 'message_from_delivery_man', 'product_request_approved_message', 'product_request_rejected_message', 'withdraw_request_status_message'],
        ],
        'delivery_man' => [
            'road' => ['new_order_assigned_message', 'delivery_man_charge', 'expected_delivery_date'],
            'turns' => ['order_rescheduled_message', 'order_edit_message', 'order_canceled'],
            'beside' => ['message_from_customer', 'message_from_seller', 'message_from_admin', 'cash_collect_by_admin_message', 'cash_collect_by_seller_message', 'withdraw_request_status_message'],
        ],
    ];

    /** Sent word for word: nothing in braces is filled in. */
    private const SENT_AS_WRITTEN = [
        'fund_added_by_admin_message', 'product_request_approved_message', 'product_request_rejected_message',
        'cash_collect_by_admin_message', 'cash_collect_by_seller_message', 'withdraw_request_status_message',
    ];

    /** Offered on the screen and sent only once `gcc.notifications.vendor_due_payment_and_refund_request` is on. */
    private const WAITING_FOR_A_DECISION = ['order_edit_due_payment_message', 'refund_request_message'];

    public function __construct(private readonly PushNotificationService $pushNotificationService)
    {
    }

    /**
     * @param iterable<mixed> $messages the rows the screen offers
     * @return array<string, array{name: string, lead: string, stops: list<array<string, mixed>>}>
     */
    public function of(string $userType, iterable $messages): array
    {
        $byKey = collect($messages)->keyBy('key');
        $chapters = self::ROADS[$userType] ?? [];
        $known = array_merge(...array_values($chapters) ?: [[]]);
        $chapters['auctions'] = $byKey->keys()->filter(static fn (string $key): bool => str_starts_with($key, 'auction_'))->all();
        $chapters['beside'] = [...$chapters['beside'] ?? [], ...$byKey->keys()->diff($known)->diff($chapters['auctions'])->all()];

        $told = [];
        foreach ($chapters as $chapter => $keys) {
            $stops = array_values(array_filter(array_map(fn (string $key): ?array => $byKey->has($key) ? $this->stopOf(userType: $userType, message: $byKey[$key]) : null, $keys)));
            if ($stops !== []) {
                $told[$chapter] = [...$this->chapterCalled(chapter: $chapter, userType: $userType), 'stops' => $stops];
            }
        }

        return $told;
    }

    /** @return array<string, array{name: string, sample: string}> what may stand in braces in this message, and what a phone shows for it */
    public function wordsOf(string $key): array
    {
        if (in_array($key, self::SENT_AS_WRITTEN, true)) {
            return [];
        }
        $words = [
            '{userName}' => ['name' => translate('customer_name'), 'sample' => translate('sample_name_of_a_customer')],
            '{orderId}' => ['name' => translate('order_number'), 'sample' => '100254'],
            '{deliveryManName}' => ['name' => translate('name_of_the_rider'), 'sample' => translate('sample_name_of_a_rider')],
            '{shopName}' => ['name' => translate('shop_name'), 'sample' => (string) getWebConfig(name: 'company_name')],
            '{time}' => $key === 'expected_delivery_date'
                ? ['name' => translate('day_of_delivery'), 'sample' => now()->addDay()->toDateString()]
                : ['name' => translate('moment_of_sending'), 'sample' => translate('a_moment_ago')],
        ];
        if (str_starts_with($key, 'message_from_')) {
            unset($words['{orderId}']);
        }

        return $words;
    }

    /** @return array<string, mixed> */
    private function stopOf(string $userType, mixed $message): array
    {
        $key = $message['key'];

        return [
            'message' => $message,
            'key' => $key,
            'name' => $this->nameOf(key: $key, userType: $userType),
            'title' => $this->titleAbove($key),
            'words' => $this->wordsOf($key),
            'unwritten' => $this->pushNotificationService->getAddData(userType: $userType, value: $key)['message'],
            'waits' => $userType === 'seller' && in_array($key, self::WAITING_FOR_A_DECISION, true) && !config('gcc.notifications.vendor_due_payment_and_refund_request'),
        ];
    }

    /** @return array{name: string, lead: string} */
    private function chapterCalled(string $chapter, string $userType): array
    {
        return match (true) {
            $chapter === 'road' && $userType === 'delivery_man' => ['name' => translate('from_the_shop_to_the_door'), 'lead' => translate('what_the_rider_hears_of_a_new_order')],
            $chapter === 'road' => ['name' => translate('the_road_of_the_order'), 'lead' => translate('a_message_at_every_stop_of_a_good_day')],
            $chapter === 'turns' => ['name' => translate('when_the_road_turns'), 'lead' => translate('changes_returns_and_money_back')],
            $chapter === 'auctions' => ['name' => translate('Auctions'), 'lead' => translate('what_bidders_and_owners_hear')],
            default => ['name' => translate('beside_the_road'), 'lead' => translate('chats_money_and_the_rest')],
        };
    }

    /** What stands above the message on the phone; the sum of money is an example. */
    private function titleAbove(string $key): string
    {
        return match (true) {
            str_starts_with($key, 'message_from_') => translate('message'),
            str_starts_with($key, 'your_referred_customer_') => translate('Referral_Reward_Updates'),
            str_starts_with($key, 'product_request_') => translate($key),
            $key === 'withdraw_request_status_message' => translate('withdraw_request_approved'),
            $key === 'fund_added_by_admin_message' => '100 ' . trim(translate('_fund_added')),
            str_starts_with($key, 'cash_collect_by_') => '100 ' . trim(translate('_cash_deposit')),
            default => translate('order'),
        };
    }

    private function nameOf(string $key, string $userType): string
    {
        return match ($key) {
            'order_pending_message' => translate('stop_order_received'),
            'order_confirmation_message' => translate('stop_order_confirmed'),
            'order_processing_message' => translate('stop_order_being_prepared'),
            'out_for_delivery_message' => translate('stop_order_out_for_delivery'),
            'order_delivered_message' => translate('stop_order_delivered'),
            'order_edit_message' => translate('stop_order_edited'),
            'order_edit_return_amount_message' => translate('stop_money_back_after_an_edit'),
            'order_edit_due_payment_message' => translate('stop_money_due_after_an_edit'),
            'order_failed_message' => translate('stop_delivery_failed'),
            'order_canceled' => translate('stop_order_canceled'),
            'order_returned_message' => translate('stop_order_returned'),
            'order_refunded_message' => translate('stop_money_refunded'),
            'refund_request_message' => translate('stop_new_refund_request'),
            'refund_request_status_changed_by_admin' => translate('stop_refund_request_changed_by_the_administration'),
            'refund_request_canceled_message' => translate('stop_refund_request_canceled'),
            'fund_added_by_admin_message' => translate('stop_money_added_to_the_wallet'),
            'your_referred_customer_has_been_place_order' => translate('stop_an_invited_friend_ordered'),
            'your_referred_customer_order_has_been_delivered' => translate('stop_an_invited_friend_got_the_order'),
            'new_order_message' => translate('stop_new_order'),
            'new_order_assigned_message' => translate('stop_order_given_to_the_rider'),
            'delivery_man_assign_by_admin_message' => translate('stop_rider_chosen_by_the_administration'),
            'delivery_man_charge' => translate('stop_pay_for_the_delivery_set'),
            'expected_delivery_date' => translate('stop_day_of_delivery_set'),
            'order_rescheduled_message' => translate('stop_delivery_put_off'),
            'product_request_approved_message' => translate('stop_product_accepted'),
            'product_request_rejected_message' => translate('stop_product_refused'),
            'withdraw_request_status_message' => translate('stop_withdrawal_decided'),
            'cash_collect_by_admin_message' => translate('stop_cash_taken_by_the_administration'),
            'cash_collect_by_seller_message' => translate('stop_cash_taken_by_the_shop'),
            default => translate($key) . (str_starts_with($key, 'auction_') ? ' (' . $this->sideOfTheAuction(key: $key, userType: $userType) . ')' : ''),
        };
    }

    private function sideOfTheAuction(string $key, string $userType): string
    {
        $forTheOwner = ['auction_approved', 'auction_denied', 'auction_expired_result', 'auction_new_participation', 'auction_new_bid', 'auction_item_claimed', 'auction_claim_payment_verified_owner', 'auction_withdrawal_approved', 'auction_withdrawal_rejected'];

        return $userType === 'seller' || in_array($key, $forTheOwner, true) ? translate('owner_of_the_auction') : translate('bidder');
    }
}
