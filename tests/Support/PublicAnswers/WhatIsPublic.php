<?php

namespace Tests\Support\PublicAnswers;

/**
 * The columns that may come out of the platform, by who reads them, each group with the reason. A column that is in no group of its reader may not.
 *
 * Adding one here is a decision and not a repair: say why whoever asks may know it. A column that is needed by the shop alone, the staff alone or
 * the server alone does not belong here; it is withheld where its row is serialised, {@see \App\Models\Concerns\KeepsFieldsForItsOwner}.
 */
final class WhatIsPublic
{
    public const GUEST = 'guest';
    public const CUSTOMER = 'customer';
    public const OTHER_SHOP = 'other shop';
    public const RIDER = 'rider';

    /** @var array<string, array{because: string, columns: array<string, list<string>>}> */
    private const OF_THE_WINDOW = [
        'goods' => ['because' => 'what the product page shows a buyer', 'columns' => [
            'products' => ['barcode', 'hs_code', 'meta_title', 'meta_description', 'meta_image'],
            'product_seos' => ['image', 'index', 'no_follow', 'no_archive', 'no_snippet', 'no_image_index', 'max_snippet', 'max_snippet_value', 'max_video_preview', 'max_video_preview_value', 'max_image_preview', 'max_image_preview_value'],
            'digital_product_variations' => ['variant_key', 'sku', 'price'],
            'brands' => ['image', 'mobile_image', 'image_alt_text', 'brand_products_count'],
            'categories' => ['mobile_icon'],
            'authors' => ['name'],
            'publishing_houses' => ['name'],
            'tags' => ['visit_count'],
        ]],
        'shops' => ['because' => 'what a shop shows on its own page: its name, address, telephone and conditions of sale', 'columns' => [
            'shops' => ['name', 'address', 'contact', 'image', 'banner', 'bottom_banner', 'offer_banner', 'vacation_note', 'vacation_duration_type'],
            'sellers' => ['f_name', 'l_name', 'image', 'minimum_order_amount', 'free_delivery_over_amount', 'orders_count', 'product_count', 'product_type'],
            'shipping_methods' => ['name'],
        ]],
        'offers' => ['because' => 'what is announced to buyers', 'columns' => [
            'banners' => ['title', 'sub_title', 'button_text', 'background_color', 'layout', 'mobile_photo'],
            'flash_deals' => ['banner', 'background_color', 'text_color'],
            'coupons' => ['title', 'code'],
            'notifications' => ['image', 'link', 'notification_count', 'storefront_countries'],
        ]],
        'pages' => ['because' => 'the articles and the help pages', 'columns' => [
            'blogs' => ['click_count'],
            'help_topics' => ['ranking'],
        ]],
        'keys of the browser' => ['because' => 'a page cannot count its visits or draw a map without them, and the company that gave them limits them to the address of the shop', 'columns' => [
            'business_settings' => ['fcm_credentials>measurementId', 'map_api_key'],
        ]],
    ];

    /** What a review says of who wrote it. */
    private const OF_A_REVIEWER = [
        'reviews' => ['comment'],
        'users' => ['f_name', 'l_name', 'name', 'image'],
    ];

    /** What a person reads of what they wrote, bought and own. */
    private const OF_THE_PERSON = [
        'carts' => ['digital_product_type'],
        'chattings' => ['message', 'notification_receiver'],
        'coupons' => ['code', 'title'],
        'loyalty_point_transactions' => ['balance', 'credit', 'debit', 'reference', 'transaction_type'],
        'offline_payments' => ['payment_info'],
        'order_delivery_verifications' => ['image'],
        'order_details' => ['digital_file_after_sell'],
        'order_edit_histories' => self::HISTORY_OF_AN_EDIT,
        'order_status_histories' => ['cause', 'status', 'user_type'],
        'orders' => [
            ...self::WHERE_IT_GOES, 'bring_change_amount_currency', 'cause', 'delivery_service_name', 'order_note', 'payment_note', 'shipping_decision', 'shipping_rate_source',
            'transaction_ref', 'verification_code',
        ],
        'provider_fulfillment_items' => ['name'],
        'provider_fulfillments' => ['tracking_number', 'tracking_url'],
        'refund_objections' => ['message', 'shop_answer'],
        'refund_requests' => ['approved_note', 'refund_reason'],
        'return_shipments' => ['carrier', 'reference', 'tracking_number'],
        'reviews' => ['comment'],
        'shipping_addresses' => ['address', 'city', 'contact_person_name', 'district', 'email', 'national_address', 'phone', 'state', 'zip'],
        'support_ticket_convs' => ['admin_message', 'customer_message', 'position'],
        'support_tickets' => ['assigned_by', 'description', 'reply', 'subject'],
        'users' => [...self::WHO_IT_IS, 'referral_code', 'wallet_balance'],
        'wallet_transactions' => ['admin_bonus', 'balance', 'credit', 'debit', 'payment_method', 'reference', 'transaction_type'],
    ];

    private const WHO_IT_IS = ['apartment_no', 'city', 'country_code', 'email', 'f_name', 'house_no', 'image', 'l_name', 'name', 'nickname', 'phone', 'street_address', 'zip'];

    private const WHERE_IT_GOES = [
        'shipping_address_data>address', 'shipping_address_data>city', 'shipping_address_data>contact_person_name', 'shipping_address_data>email', 'shipping_address_data>phone',
        'shipping_address_data>zip',
    ];

    private const HISTORY_OF_AN_EDIT = [
        'currency_code', 'currency_rate', 'edit_by', 'edited_user_name', 'order_amount', 'order_due_amount', 'order_due_payment_method', 'order_due_payment_note', 'order_due_payment_status',
        'order_due_transaction_ref', 'order_return_amount', 'order_return_payment_method', 'order_return_payment_note', 'order_return_payment_status', 'order_return_transaction_ref',
    ];

    /** What the platform tells a customer who is signed in: the offers on their wallet, how often they may ask the assistant. */
    private const OF_THE_PLATFORM_TO_A_CUSTOMER = [
        'add_fund_bonus_categories' => ['title', 'description', 'bonus_type', 'bonus_amount', 'min_add_money_amount', 'max_bonus_amount'],
        'ai_settings' => ['customer_generate_limit'],
    ];

    /** What the platform tells a shop that is signed in: how many texts the assistant may still write for it. */
    private const OF_THE_PLATFORM_TO_A_SHOP = ['ai_settings' => ['generate_limit']];

    /** Who brings the order, and the number a customer rings them at. */
    private const OF_A_RIDER_TO_WHOM_THEY_DELIVER = ['delivery_men' => ['f_name', 'l_name', 'image', 'country_code', 'phone', 'full_phone']];

    /** What a rider needs to deliver an order that was given to them, and is paid for it. */
    private const OF_AN_ORDER_TO_ITS_RIDER = [
        'chattings' => ['message', 'notification_receiver'],
        'delivery_histories' => ['latitude', 'longitude', 'location'],
        'deliveryman_notifications' => ['description'],
        'order_edit_histories' => self::HISTORY_OF_AN_EDIT,
        'orders' => [
            ...self::WHERE_IT_GOES, 'bring_change_amount_currency', 'cause', 'delivery_service_name', 'deliveryman_charge', 'order_note', 'payment_note', 'shipping_decision', 'shipping_rate_source',
            'transaction_ref', 'verification_code',
        ],
        'users' => self::WHO_IT_IS,
    ];

    private const OF_THE_SHOP_TO_ITS_RIDER = ['sellers' => ['phone', 'country_code']];

    private const OF_THE_RIDER_THEMSELVES = [
        'delivery_men' => ['account_no', 'address', 'bank_name', 'branch', 'country_code', 'email', 'f_name', 'fcm_token', 'full_phone', 'holder_name', 'identity_number', 'identity_type', 'image', 'l_name', 'phone'],
        'deliveryman_wallets' => ['cash_in_hand', 'current_balance', 'pending_withdraw', 'total_withdraw'],
    ];

    /**
     * Addresses that answer whoever knows the number of a guest, until the shop asks for the secret beside it (`gcc.identity.guest_id.proof`, A2-07,
     * {@see \App\Services\Identity\GuestIdentifier}): the released customer app does not send one.
     */
    private const ANSWERS_TO_THE_NUMBER_OF_A_GUEST = [
        'api/v1/cart' => ['carts' => ['digital_product_type']],
        'api/v1/customer/address/list' => ['shipping_addresses' => self::OF_THE_PERSON['shipping_addresses']],
    ];

    /** Where a buyer reads the lines of an order of theirs, the only place that names the file a digital product delivers. */
    private const LINES_OF_THEIR_ORDER = ['api/v1/customer/order/details', 'api/v1/customer/order/list'];

    private const FILE_THEY_BOUGHT = ['products' => ['digital_file_ready']];

    public static function mayBeReadBy(string $reader, Mark $mark, string $address): bool
    {
        if ($reader === self::OTHER_SHOP && $mark->owner === WholeShop::OTHER_SHOP) {
            return true;
        }

        foreach (self::listsOf(reader: $reader, owner: $mark->owner, address: $address) as $list) {
            [$table, $column] = explode('.', $mark->column, 2);

            if (in_array($column, $list[$table] ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array<string, list<string>>> */
    private static function listsOf(string $reader, string $owner, string $address): array
    {
        $isAPerson = in_array($owner, [WholeShop::CUSTOMER, WholeShop::STRANGER, WholeShop::GUEST], true);

        return match (true) {
            $reader === $owner => [self::OF_THE_PERSON],
            $isAPerson && $reader === self::RIDER => [self::OF_AN_ORDER_TO_ITS_RIDER],
            $isAPerson => [self::OF_A_REVIEWER, ...($reader === self::GUEST && $owner === WholeShop::STRANGER ? [self::ANSWERS_TO_THE_NUMBER_OF_A_GUEST[$address] ?? []] : [])],
            default => [
                ...array_column(self::OF_THE_WINDOW, 'columns'),
                self::OF_A_RIDER_TO_WHOM_THEY_DELIVER,
                in_array($address, self::LINES_OF_THEIR_ORDER, true) ? self::FILE_THEY_BOUGHT : [],
                ...match ($reader) {
                    self::CUSTOMER => [self::OF_THE_PLATFORM_TO_A_CUSTOMER],
                    self::OTHER_SHOP => [self::OF_THE_PLATFORM_TO_A_SHOP],
                    self::RIDER => [self::OF_THE_SHOP_TO_ITS_RIDER, self::OF_THE_RIDER_THEMSELVES],
                    default => [],
                },
            ],
        };
    }
}
