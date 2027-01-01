<?php

namespace App\Services\Privacy;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Every table that says something about a customer, and what becomes of it when they close their account.
 *
 * One list, read by the closing of an account ({@see ForgetsACustomer}) and by the copy a customer may ask for ({@see CopyOfACustomersData}), so that a table which
 * is forgotten here is missing in both and a test says so. The law keeps the books of a sale; it keeps nothing of what a person looked at, wrote or wished for.
 */
final class RecordsOfACustomer
{
    /** The rows go, and the pictures in them. */
    public const GOES = 'goes';

    /** The row stays for the figures it is part of, and no longer says whose it was. */
    public const LOSES_THE_NAME = 'loses_the_name';

    /** The row stays as it is, for the reason written beside it. */
    public const STAYS = 'stays';

    private const THE_BOOKS = 'books of a sale: tax and accounting law keeps them, and they name the customer by number only';

    private const REGISTERED = ['is_guest' => 0];

    private const SIGNED_IN = ['user_type' => 'customer'];

    /**
     * `by` is the column that says whose the row is, and `where` what tells a customer's number from a guest's or an employee's. `copied` are the columns a customer
     * is given of their own rows. `blank` is what a row that stays loses, `pictures` the folder of the files a column names. `waits` is said of a conversation: it is
     * the proof of what was agreed, so it goes only once nothing is open between the customer and the shop ({@see OpenMattersOfACustomer}, {@see ClosedAccounts}).
     *
     * @return array<string, array{becomes: string, why: string, waits?: bool, by?: string, where?: array<string, mixed>, copied?: list<string>, blank?: array<string, mixed>, pictures?: array<string, string>}>
     */
    public static function byNumber(): array
    {
        return [
            'shipping_addresses' => ['becomes' => self::GOES, 'by' => 'customer_id', 'where' => self::REGISTERED, 'why' => 'an order holds its own copy of the address it went to',
                'copied' => ['contact_person_name', 'phone', 'email', 'address_type', 'address', 'district', 'national_address', 'city', 'state', 'zip', 'country', 'latitude', 'longitude', 'created_at']],
            'carts' => ['becomes' => self::GOES, 'by' => 'customer_id', 'where' => self::REGISTERED, 'why' => 'nothing was bought',
                'copied' => ['product_id', 'name', 'variant', 'quantity', 'price', 'created_at']],
            'wishlists' => ['becomes' => self::GOES, 'by' => 'customer_id', 'why' => 'a wish', 'copied' => ['product_id', 'created_at']],
            'product_compares' => ['becomes' => self::GOES, 'by' => 'user_id', 'why' => 'a comparison', 'copied' => ['product_id', 'created_at']],
            'restock_product_customers' => ['becomes' => self::GOES, 'by' => 'customer_id', 'why' => 'nobody is left to be told', 'copied' => ['restock_product_id', 'variant', 'created_at']],
            'shop_followers' => ['becomes' => self::GOES, 'by' => 'user_id', 'why' => 'a taste', 'copied' => ['shop_id', 'created_at']],
            'profile_followers' => ['becomes' => self::GOES, 'by' => 'user_id', 'why' => 'a taste', 'copied' => ['profile_id', 'created_at']],
            'recent_searches' => ['becomes' => self::GOES, 'by' => 'user_id', 'where' => self::SIGNED_IN, 'why' => 'what somebody looked for', 'copied' => ['keyword', 'title', 'created_at']],
            'notification_seens' => ['becomes' => self::GOES, 'by' => 'user_id', 'why' => 'what was read'],
            'abandoned_cart_reminders' => ['becomes' => self::GOES, 'by' => 'customer_id', 'where' => self::REGISTERED, 'why' => 'a letter that was sent to an address',
                'copied' => ['email', 'sent_at', 'clicked_at']],
            'customer_messages' => ['becomes' => self::GOES, 'by' => 'customer_id', 'why' => 'what was said to somebody who is gone', 'copied' => ['kind', 'channel', 'status', 'sent_at', 'opened_at']],
            'customer_registration_claims' => ['becomes' => self::GOES, 'by' => 'user_id', 'why' => 'so that the same person can register again'],
            'chattings' => ['becomes' => self::GOES, 'waits' => true, 'by' => 'user_id', 'why' => 'a conversation, which no law keeps', 'pictures' => ['attachment' => 'chatting'],
                'copied' => ['message', 'attachment', 'sent_by_customer', 'sent_by_seller', 'sent_by_admin', 'sent_by_delivery_man', 'created_at']],
            'support_tickets' => ['becomes' => self::GOES, 'waits' => true, 'by' => 'customer_id', 'why' => 'a conversation, which no law keeps', 'pictures' => ['attachment' => 'support-ticket'],
                'copied' => ['id', 'subject', 'type', 'priority', 'description', 'attachment', 'reply', 'status', 'created_at']],

            'wholesale_members' => ['becomes' => self::GOES, 'by' => 'user_id', 'why' => 'the group of an account that is gone', 'copied' => ['business_name', 'business_number', 'created_at']],
            'wholesale_requests' => ['becomes' => self::GOES, 'by' => 'user_id', 'why' => 'what was said of a business to get into a group', 'copied' => ['business_name', 'business_number', 'note', 'status', 'answer', 'created_at']],
            'reviews' => ['becomes' => self::LOSES_THE_NAME, 'by' => 'customer_id', 'why' => 'the rating of a product is made of it; the pictures of the customer go', 'pictures' => ['attachment' => 'review'],
                'blank' => ['attachment' => '[]'], 'copied' => ['product_id', 'order_id', 'rating', 'comment', 'attachment', 'created_at']],
            'product_questions' => ['becomes' => self::LOSES_THE_NAME, 'by' => 'customer_id', 'why' => 'the answer goes on helping others; the page of a product never said who asked', 'blank' => ['customer_id' => null],
                'copied' => ['product_id', 'question', 'answer', 'created_at']],
            'analytics_visitors' => ['becomes' => self::LOSES_THE_NAME, 'by' => 'user_id', 'where' => self::SIGNED_IN, 'why' => 'counted, no longer whose', 'blank' => ['user_type' => null, 'user_id' => null, 'identified_at' => null]],
            'analytics_sessions' => ['becomes' => self::LOSES_THE_NAME, 'by' => 'user_id', 'where' => self::SIGNED_IN, 'why' => 'counted, no longer whose', 'blank' => ['user_type' => null, 'user_id' => null, 'ip_hash' => null],
                'copied' => ['started_at', 'last_activity_at', 'channel', 'device', 'os', 'browser', 'country', 'source', 'medium', 'campaign', 'landing_path', 'exit_path', 'pageviews']],
            'analytics_events' => ['becomes' => self::LOSES_THE_NAME, 'by' => 'user_id', 'where' => self::SIGNED_IN, 'why' => 'counted, no longer whose', 'blank' => ['user_type' => null, 'user_id' => null],
                'copied' => ['occurred_at', 'name', 'entity_type', 'entity_id', 'path']],
            'visit_sessions' => ['becomes' => self::LOSES_THE_NAME, 'by' => 'user_id', 'where' => self::SIGNED_IN, 'why' => 'counted, no longer whose', 'blank' => ['user_type' => null, 'user_id' => null, 'ip_hash' => null]],
            'telemetry_requests' => ['becomes' => self::LOSES_THE_NAME, 'by' => 'user_id', 'where' => self::SIGNED_IN, 'why' => 'counted, no longer whose', 'blank' => ['user_type' => null, 'user_id' => null]],
            'monitoring_errors' => ['becomes' => self::LOSES_THE_NAME, 'by' => 'user_id', 'where' => self::SIGNED_IN, 'why' => 'the fault stays, not who met it', 'blank' => ['user_type' => null, 'user_id' => null, 'ip' => null]],
            'monitoring_traces' => ['becomes' => self::LOSES_THE_NAME, 'by' => 'user_id', 'where' => self::SIGNED_IN, 'why' => 'the fault stays, not who met it', 'blank' => ['user_type' => null, 'user_id' => null]],

            'orders' => ['becomes' => self::STAYS, 'by' => 'customer_id', 'where' => self::REGISTERED, 'why' => 'the invoice, with the name and address the law wants on it',
                'copied' => ['id', 'created_at', 'order_status', 'payment_status', 'payment_method', 'order_amount', 'total_tax_amount', 'shipping_cost', 'discount_amount', 'coupon_code', 'currency_code', 'order_note', 'shipping_address_data', 'billing_address_data']],
            'order_status_histories' => ['becomes' => self::STAYS, 'by' => 'user_id', 'where' => self::SIGNED_IN, 'why' => self::THE_BOOKS],
            'order_expected_delivery_histories' => ['becomes' => self::STAYS, 'why' => 'written by the shop about an order; the customer writes nothing there'],
            'order_transactions' => ['becomes' => self::STAYS, 'by' => 'customer_id', 'why' => self::THE_BOOKS],
            'transactions' => ['becomes' => self::STAYS, 'why' => self::THE_BOOKS],
            'payment_requests' => ['becomes' => self::STAYS, 'why' => 'the proof of a payment, which a bank may ask for; it numbers guests and customers alike'],
            'mtn_cash_transactions' => ['becomes' => self::STAYS, 'why' => 'the proof of a payment'],
            'refund_requests' => ['becomes' => self::STAYS, 'by' => 'customer_id', 'why' => self::THE_BOOKS, 'copied' => ['order_id', 'product_id', 'status', 'amount', 'refund_reason', 'currency_code', 'created_at']],
            'refund_transactions' => ['becomes' => self::STAYS, 'why' => self::THE_BOOKS],
            'wallet_transactions' => ['becomes' => self::STAYS, 'by' => 'user_id', 'why' => self::THE_BOOKS, 'copied' => ['transaction_id', 'transaction_type', 'credit', 'debit', 'balance', 'currency_code', 'reference', 'created_at']],
            'loyalty_point_transactions' => ['becomes' => self::STAYS, 'by' => 'user_id', 'why' => self::THE_BOOKS, 'copied' => ['transaction_id', 'transaction_type', 'credit', 'debit', 'balance', 'reference', 'created_at']],
            'customer_wallets' => ['becomes' => self::STAYS, 'by' => 'customer_id', 'why' => self::THE_BOOKS],
            'customer_wallet_histories' => ['becomes' => self::STAYS, 'by' => 'customer_id', 'why' => self::THE_BOOKS],
            'customer_market_wallet_accounts' => ['becomes' => self::STAYS, 'by' => 'customer_id', 'why' => self::THE_BOOKS, 'copied' => ['market', 'currency_code', 'balance']],
            'customer_market_loyalty_accounts' => ['becomes' => self::STAYS, 'by' => 'customer_id', 'why' => self::THE_BOOKS],
            'wallet_top_ups' => ['becomes' => self::STAYS, 'by' => 'user_id', 'why' => self::THE_BOOKS],
            'coupon_redemptions' => ['becomes' => self::STAYS, 'by' => 'customer_id', 'why' => 'a discount of a sale, counted against its budget', 'copied' => ['coupon_code', 'discount', 'currency_code', 'created_at']],
            'coupons' => ['becomes' => self::STAYS, 'by' => 'customer_id', 'why' => 'an offer of the shop; it holds a number and nothing about the person'],
            'referral_customers' => ['becomes' => self::STAYS, 'by' => 'user_id', 'why' => 'what another customer earned hangs on it', 'copied' => ['refer_by', 'customer_discount_amount', 'is_used', 'created_at']],
            'customer_marketing_consents' => ['becomes' => self::STAYS, 'by' => 'customer_id', 'why' => 'the proof of what was agreed or refused; it holds no address, and a refusal has to go on holding',
                'copied' => ['channel', 'purpose', 'decision', 'market', 'text_version', 'source', 'recorded_at']],
            'closed_customer_accounts' => ['becomes' => self::STAYS, 'why' => 'that an account was closed, and when: a number and a date'],
            'storefront_legal_acceptances' => ['becomes' => self::STAYS, 'by' => 'customer_id', 'why' => 'the proof of what was agreed; it holds no name', 'copied' => ['document_type', 'document_version', 'locale', 'order_id', 'accepted_at']],
        ];
    }

    /**
     * What is told by an address or a telephone number and not by an account. `unproven` says whether it may go though the customer never proved that the address is
     * theirs: a letter that stops harms nobody; a code that is lost, or a message somebody else wrote, does. None of it is ever given out without that proof.
     *
     * @return array<string, array{becomes: string, why: string, by: array<string, string>, unproven: bool, where?: array<string, mixed>, copied?: list<string>}>
     */
    public static function byAddress(): array
    {
        return [
            'subscriptions' => ['becomes' => self::GOES, 'by' => ['email' => 'email'], 'unproven' => true, 'why' => 'no letter goes to a closed account', 'copied' => ['email', 'created_at']],
            'phone_or_email_verifications' => ['becomes' => self::GOES, 'by' => ['email' => 'phone_or_email', 'phone' => 'phone_or_email'], 'unproven' => false, 'why' => 'a code of the moment'],
            'password_resets' => ['becomes' => self::GOES, 'by' => ['email' => 'identity', 'phone' => 'identity'], 'unproven' => false, 'where' => self::SIGNED_IN, 'why' => 'a code of the moment'],
            'contacts' => ['becomes' => self::GOES, 'by' => ['email' => 'email'], 'unproven' => false, 'why' => 'a message to the shop, which no law keeps', 'copied' => ['name', 'email', 'mobile_number', 'subject', 'message', 'created_at']],
        ];
    }

    /**
     * What is reached through a row of the lists above.
     *
     * @return array<string, array{of: string, by: string, from: string, pictures?: array<string, string>, copied?: list<string>}>
     */
    public static function belonging(): array
    {
        return [
            'support_ticket_convs' => ['of' => 'support_tickets', 'by' => 'support_ticket_id', 'from' => 'id', 'pictures' => ['attachment' => 'support-ticket'], 'copied' => ['support_ticket_id', 'customer_message', 'admin_message', 'attachment', 'created_at']],
            'cart_shippings' => ['of' => 'carts', 'by' => 'cart_group_id', 'from' => 'cart_group_id'],
            'order_details' => ['of' => 'orders', 'by' => 'order_id', 'from' => 'id', 'copied' => ['order_id', 'product_id', 'variant', 'qty', 'price', 'tax', 'discount', 'currency_code']],
        ];
    }

    /**
     * Leaves out what may be another's though it carries a number like a customer's. Asked for accounts nobody saw being closed: what is not clear stays.
     *
     * A message has two sides, so one between a seller and a courier is not a customer's; a seller reads the news under a column of their own; and a review may have
     * been brought along from another shop, whose customers had numbers too, so its order has to say the same.
     */
    public static function onlyWhatIsSurelyACustomers(string $table, Builder $rows): Builder
    {
        return match ($table) {
            'chattings' => $rows->where(static fn (Builder $message): Builder => $message->where('sent_by_customer', 1)->orWhere('notification_receiver', 'customer')
                ->orWhere(static fn (Builder $old): Builder => $old->whereNull('notification_receiver')
                    ->where(static fn (Builder $other): Builder => $other->whereNull('seller_id')->orWhere('seller_id', 0)->orWhereNull('delivery_man_id')->orWhere('delivery_man_id', 0)))),
            'notification_seens' => $rows->where(static fn (Builder $seen): Builder => $seen->whereNull('seller_id')->orWhere('seller_id', 0)),
            'reviews' => $rows->whereExists(static fn (Builder $order): Builder => $order->from('orders')->whereColumn('orders.id', 'reviews.order_id')
                ->whereColumn('orders.customer_id', 'reviews.customer_id')->where('orders.is_guest', 0)),
            default => $rows,
        };
    }

    /** Whether this shop has the table, with the columns that tell whose a row is: a shop that was not brought up to date may not. */
    public static function isHeldHere(string $table, array $rule): bool
    {
        return Schema::hasColumns($table, [$rule['by'], ...array_keys($rule['where'] ?? [])]);
    }
}
