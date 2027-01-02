<?php

namespace App\Services\Platform;

use App\Http\Middleware\RecordWhatIsDownloaded;
use App\Http\Middleware\SayHowAPageMayBeUsed;
use App\Services\Address\MapLookup;
use App\Services\Coupon\CouponsOfCancelledOrders;
use App\Services\Advertising\AdEvents;
use App\Services\Advertising\ProductFeed;
use App\Services\Analytics\WayToTheBasket;
use App\Services\Coupon\CouponsOfAGroup;
use App\Services\Coupon\CouponSwitches;
use App\Services\CustomerMessages\MessageRules;
use App\Services\Identity\GuestIdentifier;
use App\Services\Identity\SignInOfAnApp;
use App\Services\Marketplace\SellerAgreement;
use App\Services\Marketplace\WhatATierBrings;
use App\Services\Money\MoneyRules;
use App\Services\Payments\Settlements\SettlementSwitches;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Privacy\ClosedAccounts;
use App\Services\Privacy\ConsentRules;
use App\Services\Privacy\FormerlyClosedAccounts;
use App\Services\Privacy\ForgottenGuests;
use App\Services\CourierCash\CashOfCouriers;
use App\Services\Marketplace\BankFileOfSettlements;
use App\Services\Marketplace\CalendarOfSettlements;
use App\Services\Marketplace\CommissionInvoices;
use App\Services\Marketplace\SettlementDays;
use App\Services\Refund\ExchangeOfAReturn;
use App\Services\Refund\GuestOrderKey;
use App\Services\Refund\PiecesOfALine;
use App\Services\Refund\ReasonsForAReturn;
use App\Services\Refund\SecondLookAtARefusal;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use App\Services\Security\WhereAPageMayLoadFrom;
use Modules\AI\app\Services\AIUsageManagerService;

/**
 * Every rule the platform applies to itself, declared in one place.
 *
 * The control-surface audit found the same shape of defect ninety times over: a number that decides
 * something a marketplace would want to decide — what counts as low stock, how long a courier may go
 * quiet, how many attempts a webhook gets, how short a password may be — living as a private constant
 * inside whichever class happened to need it. Three consequences follow every time.
 *
 * It cannot be changed without a deploy, which makes it a build rather than a policy. It cannot be
 * seen, so nobody knows it is there until it fires. And because each one was written where it was
 * needed, the same idea acquired several disagreeing values: three definitions of low stock, four of
 * a late order, two minimum password lengths.
 *
 * This registry is the declaration; `Policy` is the reader; one admin screen renders it. A rule that
 * is declared here is settable, bounded, labelled and audited by construction, and adding one is a
 * single entry rather than a page, a controller and a migration.
 *
 * What this is NOT for: the legal texts a customer accepts. Those are rows of
 * `storefront_legal_documents`, written through `StorefrontLegalPublisher`; a rule declared here is
 * a number or a switch the platform applies to itself, and is never named after a document (I2-06).
 *
 * Defaults are the values the constants already held, so an install that never opens the screen
 * behaves exactly as it does today.
 */
class PolicyRegistry
{
    /**
     * group => [title, help, module, policies[key => definition]]
     *
     * A definition is:
     *   type     int | decimal | ratio | choice | multi_choice | time | toggle | days_by_country | choice_by_country
     *   default  the shipped value — what the constant held
     *   min/max  bounds for the numeric types; a stored value outside them is clamped, not obeyed
     *   step     the smallest change of a decimal, for one that is not kept in hundredths
     *   options  for choice / multi_choice / choice_by_country, whose first option answers for a country nobody chose for
     *   fixed_in the countries whose answer is the first option and is not the owner's to change, for choice_by_country
     *   until    a rule that is asked about only until the one named here is in force, optional
     *   label    translation key
     *   help     translation key, optional
     *   unit     translation key shown after the input, optional
     *   currency the money an amount is written in, optional: a shop that does not sell in it is not asked for it
     *   help_in_one_country  what stands in the place of `help` while the shop sells in one country, optional; a group may have one too
     *   default_from  who says the default of this installation, optional: called with the key, and `default` is what Lavkoo itself ships
     *   between_countries    a rule that has nothing to decide while the shop sells in one country, optional
     */
    public const GROUPS = [
        'operations' => [
            'title' => 'operations_windows',
            'help' => 'these_windows_are_what_the_action_center_raises_by_and_what_the_countdown_colours_by',
            'icon' => 'clock',
            'policies' => [
                'ops_stuck_order_hours' => [
                    'type' => 'int', 'default' => 72, 'min' => 1, 'max' => 720,
                    'label' => 'hours_without_movement_before_an_order_is_raised_as_stuck',
                ],
                'ops_stuck_stop_after_days' => [
                    'type' => 'int', 'default' => 45, 'min' => 1, 'max' => 365,
                    'label' => 'stop_raising_a_stuck_order_after_days',
                ],
                'ops_sla_urgent_fraction' => [
                    'type' => 'ratio', 'default' => 0.25, 'min' => 0.05, 'max' => 0.9,
                    'label' => 'call_an_order_urgent_when_this_share_of_its_window_is_left',
                ],
                'ops_sla_closing_minutes' => [
                    'type' => 'int', 'default' => 120, 'min' => 5, 'max' => 1440,
                    'label' => 'minutes_left_when_the_countdown_turns_red',
                ],
                'ops_sla_soon_minutes' => [
                    'type' => 'int', 'default' => 480, 'min' => 10, 'max' => 10080,
                    'label' => 'minutes_left_when_the_countdown_turns_amber',
                ],
                'ops_returns_response_hours' => [
                    'type' => 'int', 'default' => 48, 'min' => 1, 'max' => 720,
                    'label' => 'hours_to_answer_a_refund_request',
                ],
                'ops_returns_processing_hours' => [
                    'type' => 'int', 'default' => 72, 'min' => 1, 'max' => 720,
                    'label' => 'hours_to_process_an_authorised_return',
                ],
                'ops_finance_grace_hours' => [
                    'type' => 'int', 'default' => 6, 'min' => 1, 'max' => 168,
                    'label' => 'hours_after_delivery_before_a_missing_earning_is_raised',
                ],
                'ops_batch_expiry_days' => [
                    'type' => 'int', 'default' => 30, 'min' => 1, 'max' => 365,
                    'label' => 'days_ahead_expiring_stock_is_surfaced',
                ],
            ],
        ],

        'inventory' => [
            'title' => 'stock_policy',
            'help' => 'one_definition_of_low_stock_read_by_the_briefing_the_inventory_screen_and_the_opportunity_cards',
            'icon' => 'inventory',
            'policies' => [
                // One ladder, in days of remaining cover, rather than four numbers in four classes.
                // The steps are different actions, not different opinions: colour the row red, colour
                // it amber, interrupt the seller in the briefing, suggest a restock as an opportunity.
                'stock_cover_critical_days' => [
                    'type' => 'decimal', 'default' => 1.0, 'min' => 0.1, 'max' => 60,
                    'label' => 'days_of_cover_below_which_stock_is_called_critical',
                ],
                'stock_cover_low_days' => [
                    'type' => 'decimal', 'default' => 3.0, 'min' => 0.1, 'max' => 90,
                    'label' => 'days_of_cover_below_which_stock_is_called_low',
                ],
                'stock_cover_raise_days' => [
                    'type' => 'decimal', 'default' => 7.0, 'min' => 0.1, 'max' => 180,
                    'label' => 'days_of_cover_below_which_a_restock_is_raised_in_the_briefing',
                ],
                'stock_cover_opportunity_days' => [
                    'type' => 'decimal', 'default' => 14.0, 'min' => 0.1, 'max' => 365,
                    'label' => 'days_of_cover_below_which_a_restock_is_offered_as_an_opportunity',
                ],
                'stock_velocity_days' => [
                    'type' => 'int', 'default' => 14, 'min' => 1, 'max' => 365,
                    'label' => 'days_of_sales_used_to_work_out_how_fast_stock_moves',
                    'help' => 'every_cover_figure_on_every_screen_is_measured_over_this_window',
                ],
                'stock_stale_days' => [
                    'type' => 'int', 'default' => 90, 'min' => 7, 'max' => 730,
                    'label' => 'days_unsold_before_stock_is_called_dead_capital',
                ],
                'stock_stale_minimum_units' => [
                    'type' => 'int', 'default' => 3, 'min' => 1, 'max' => 1000,
                    'label' => 'units_on_hand_before_unsold_stock_is_worth_raising',
                ],
                'returned_goods_wait_for_a_look' => [
                    'type' => 'toggle', 'default' => true,
                    'label' => 'goods_of_a_returned_order_wait_until_somebody_looks_at_them',
                    'help' => 'off_puts_every_returned_or_failed_order_straight_back_on_the_shelf',
                ],
                'batches_follow_the_sales' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'every_sale_leaves_the_batch_that_expires_first',
                    'help' => 'the_batches_and_the_warehouses_then_always_hold_what_the_product_holds_until_then_they_are_records_a_sale_does_not_change',
                ],
                'the_packing_table_is_used' => [
                    'type' => 'toggle', 'default' => true,
                    'label' => 'orders_are_packed_on_the_packing_table',
                    'help' => 'off_takes_the_table_out_of_the_menu_and_off_the_page_of_an_order',
                ],
                'a_parcel_that_left_moves_its_order' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'an_order_goes_out_with_its_last_parcel',
                    'help' => 'the_order_is_then_out_for_delivery_with_the_company_and_the_tracking_number_of_its_parcels_and_the_customer_is_told',
                ],
                'expired_batches_leave_the_shelf' => [
                    'type' => 'toggle', 'default' => true,
                    'label' => 'expired_batches_leave_the_stock_by_themselves',
                    'help' => 'only_while_the_batches_follow_the_sales',
                ],
                'the_shortest_expiry_is_shown_to_customers' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'the_page_of_a_product_says_the_shortest_expiry',
                    'help' => 'only_while_the_batches_follow_the_sales',
                ],
                'the_shop_suggests_what_to_order' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'the_shop_says_what_to_order_from_your_suppliers',
                    'help' => 'it_only_writes_drafts_you_ask_for_and_never_sends_an_order_by_itself',
                ],
                'sellers_see_what_to_order' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'sellers_see_what_to_order_for_their_own_goods',
                    'help' => 'only_while_the_shop_says_what_to_order',
                ],
                'buying_cover_days' => [
                    'type' => 'int', 'default' => 30, 'min' => 1, 'max' => 365,
                    'label' => 'days_an_order_to_a_supplier_should_last',
                ],
                'buying_delivery_days' => [
                    'type' => 'int', 'default' => 7, 'min' => 0, 'max' => 365,
                    'label' => 'days_a_supplier_takes_to_deliver',
                    'help' => 'for_a_supplier_whose_own_days_you_have_not_written_down',
                ],
                'buying_reserve_days' => [
                    'type' => 'int', 'default' => 7, 'min' => 0, 'max' => 365,
                    'label' => 'days_of_sales_kept_in_reserve',
                ],
                'buying_least_sold' => [
                    'type' => 'int', 'default' => 5, 'min' => 1, 'max' => 10000,
                    'label' => 'pieces_that_must_be_sold_before_a_number_is_suggested',
                ],
                'buying_least_days' => [
                    'type' => 'int', 'default' => 14, 'min' => 1, 'max' => 90,
                    'label' => 'days_a_product_must_be_in_stock_before_a_number_is_suggested',
                    'help' => 'a_new_product_says_too_little_to_go_on_until_then',
                ],
            ],
        ],

        'catalog' => [
            'title' => 'catalogue_policy',
            'help' => 'the_quality_bar_a_listing_must_clear_and_the_limits_a_merchandiser_works_within',
            'icon' => 'catalog',
            'policies' => [
                'catalog_quality_bar' => [
                    'type' => 'int', 'default' => 70, 'min' => 0, 'max' => 100,
                    'label' => 'listing_score_below_which_a_product_is_raised_for_improvement',
                ],
                'catalog_price_swing_ratio' => [
                    'type' => 'ratio', 'default' => 0.5, 'min' => 0.05, 'max' => 1,
                    'label' => 'share_of_the_previous_price_a_change_must_exceed_to_be_called_extreme',
                ],
                'catalog_price_swing_hours' => [
                    'type' => 'int', 'default' => 48, 'min' => 1, 'max' => 720,
                    'label' => 'hours_a_price_change_is_watched_for',
                ],
                AIUsageManagerService::ANSWERS_OF_THE_SHOP => [
                    'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 1000000,
                    'label' => 'texts_the_writing_assistant_may_write_for_the_whole_shop_in_a_month',
                    'help' => 'sellers_customers_and_your_own_people_together_zero_sets_no_limit',
                ],
            ],
        ],

        'commerce' => [
            'title' => 'merchandising_limits',
            'help' => 'how_large_a_curated_collection_campaign_or_experiment_may_get',
            'icon' => 'promotion',
            'policies' => [
                'commerce_max_pins' => [
                    'type' => 'int', 'default' => 12, 'min' => 1, 'max' => 200,
                    'label' => 'pinned_products_per_collection',
                ],
                'commerce_max_exclusions' => [
                    'type' => 'int', 'default' => 100, 'min' => 1, 'max' => 2000,
                    'label' => 'excluded_products_per_collection',
                ],
                'commerce_max_boosts' => [
                    'type' => 'int', 'default' => 20, 'min' => 1, 'max' => 500,
                    'label' => 'boosted_products_per_collection',
                ],
                'commerce_max_boost_weight' => [
                    'type' => 'int', 'default' => 1000, 'min' => 1, 'max' => 100000,
                    'label' => 'highest_boost_weight_allowed',
                ],
                'commerce_max_chain' => [
                    'type' => 'int', 'default' => 5, 'min' => 1, 'max' => 20,
                    'label' => 'how_deep_a_fallback_chain_may_go',
                ],
                'commerce_max_collection_rules' => [
                    'type' => 'int', 'default' => 12, 'min' => 1, 'max' => 100,
                    'label' => 'rules_per_collection',
                ],
                'commerce_max_segment_rules' => [
                    'type' => 'int', 'default' => 8, 'min' => 1, 'max' => 100,
                    'label' => 'rules_per_segment',
                ],
                'commerce_max_campaign_overrides' => [
                    'type' => 'int', 'default' => 8, 'min' => 1, 'max' => 100,
                    'label' => 'overrides_per_campaign',
                ],
                'commerce_max_variants' => [
                    'type' => 'int', 'default' => 4, 'min' => 2, 'max' => 20,
                    'label' => 'variants_per_storefront_experiment',
                ],
            ],
        ],

        'shipping' => [
            'title' => 'fulfilment_policy',
            'help' => 'how_long_a_parcel_may_go_without_courier_movement_before_it_is_an_exception',
            'icon' => 'shipping',
            'policies' => [
                'shipping_silent_hours' => [
                    'type' => 'int', 'default' => 72, 'min' => 1, 'max' => 720,
                    'label' => 'hours_of_courier_silence_before_a_shipment_is_raised',
                ],
                'shipping_stop_after_days' => [
                    'type' => 'int', 'default' => 30, 'min' => 1, 'max' => 365,
                    'label' => 'stop_raising_a_silent_shipment_after_days',
                ],
            ],
        ],

        'compliance' => [
            'title' => 'seller_standing',
            'help' => 'the_notice_a_seller_gets_before_a_document_expires_and_the_bands_that_label_their_account',
            'icon' => 'shield',
            'policies' => [
                'compliance_expiry_notice_days' => [
                    'type' => 'int', 'default' => 45, 'min' => 1, 'max' => 365,
                    'label' => 'days_of_notice_before_a_verification_document_expires',
                ],
                'health_watch_cancellation_rate' => [
                    'type' => 'ratio', 'default' => 0.05, 'min' => 0, 'max' => 1,
                    'label' => 'cancellation_rate_that_puts_a_seller_on_watch',
                ],
                'health_watch_return_rate' => [
                    'type' => 'ratio', 'default' => 0.05, 'min' => 0, 'max' => 1,
                    'label' => 'return_rate_that_puts_a_seller_on_watch',
                ],
                'health_watch_refund_rate' => [
                    'type' => 'ratio', 'default' => 0.05, 'min' => 0, 'max' => 1,
                    'label' => 'refund_rate_that_puts_a_seller_on_watch',
                ],
                'health_watch_rating' => [
                    'type' => 'decimal', 'default' => 4.0, 'min' => 0, 'max' => 5,
                    'label' => 'rating_below_which_a_seller_is_on_watch',
                ],
                'health_watch_strikes' => [
                    'type' => 'int', 'default' => 1, 'min' => 1, 'max' => 50,
                    'label' => 'strikes_that_put_a_seller_on_watch',
                ],
                'health_at_risk_cancellation_rate' => [
                    'type' => 'ratio', 'default' => 0.15, 'min' => 0, 'max' => 1,
                    'label' => 'cancellation_rate_that_puts_a_seller_at_risk',
                ],
                'health_at_risk_return_rate' => [
                    'type' => 'ratio', 'default' => 0.10, 'min' => 0, 'max' => 1,
                    'label' => 'return_rate_that_puts_a_seller_at_risk',
                ],
                'health_at_risk_refund_rate' => [
                    'type' => 'ratio', 'default' => 0.15, 'min' => 0, 'max' => 1,
                    'label' => 'refund_rate_that_puts_a_seller_at_risk',
                ],
                'health_at_risk_rating' => [
                    'type' => 'decimal', 'default' => 3.0, 'min' => 0, 'max' => 5,
                    'label' => 'rating_below_which_a_seller_is_at_risk',
                ],
                'health_at_risk_strikes' => [
                    'type' => 'int', 'default' => 3, 'min' => 1, 'max' => 50,
                    'label' => 'strikes_that_put_a_seller_at_risk',
                ],
                'seller_watch_new_products' => [
                    'type' => 'choice', 'default' => WhatATierBrings::NOTHING, 'options' => WhatATierBrings::NEW_PRODUCTS,
                    'label' => 'new_products_of_a_seller_on_watch',
                    'help' => 'what_is_on_sale_stays_on_sale_and_no_shop_is_closed_by_this',
                ],
                'seller_at_risk_new_products' => [
                    'type' => 'choice', 'default' => WhatATierBrings::NOTHING, 'options' => WhatATierBrings::NEW_PRODUCTS,
                    'label' => 'new_products_of_a_seller_at_risk',
                    'help' => 'what_is_on_sale_stays_on_sale_and_no_shop_is_closed_by_this',
                ],
                'seller_watch_holding_days' => [
                    'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 180,
                    'label' => 'days_an_earning_of_a_seller_on_watch_is_held',
                    'help' => 'zero_holds_it_as_long_as_that_of_every_other_seller',
                ],
                'seller_at_risk_holding_days' => [
                    'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 180,
                    'label' => 'days_an_earning_of_a_seller_at_risk_is_held',
                    'help' => 'zero_holds_it_as_long_as_that_of_every_other_seller',
                ],
                SellerAgreement::ASKED_AGAIN => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'ask_sellers_to_agree_again_when_the_terms_change',
                    'help' => 'off_a_seller_agrees_once_when_they_register_on_a_seller_opens_their_panel_after_agreeing_to_the_new_words',
                ],
            ],
        ],

        'order_marks' => [
            'title' => 'marks_of_an_order',
            'help' => 'what_the_page_of_an_order_points_out_before_the_parcel_is_sent_a_person_decides_what_follows_and_no_order_is_refused',
            'icon' => 'shield',
            'policies' => [
                'mark_refused_parcels_of_a_phone' => [
                    'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 50,
                    'label' => 'parcels_a_phone_did_not_take_before_its_next_order_is_marked',
                    'help' => 'only_orders_paid_on_delivery_count_zero_switches_the_mark_off',
                ],
                'mark_accounts_on_a_phone' => [
                    'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 50,
                    'label' => 'accounts_on_one_phone_from_which_an_order_is_marked',
                    'help' => 'only_orders_paid_on_delivery_count_zero_switches_the_mark_off',
                ],
                'mark_first_cash_order_amount' => [
                    'type' => 'decimal', 'default' => 0.0, 'min' => 0, 'max' => 100000000000,
                    'label' => 'amount_from_which_a_first_order_paid_on_delivery_is_marked',
                    'help' => 'zero_switches_the_mark_off',
                ],
                'mark_a_seller_who_buys_from_their_shop' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'mark_an_order_whose_buyer_has_the_phone_or_the_email_of_the_shop',
                ],
                'marks_look_back_days' => [
                    'type' => 'int', 'default' => 180, 'min' => 1, 'max' => 730,
                    'label' => 'days_the_marks_look_back',
                    'help' => 'what_is_older_is_not_counted_and_the_marks_keep_no_list_of_phones',
                ],
            ],
        ],

        'security' => [
            'title' => 'access_policy',
            'help' => 'one_password_rule_and_one_brute_force_tolerance_for_every_surface',
            'icon' => 'lock',
            'policies' => [
                'password_minimum_length' => [
                    'type' => 'int', 'default' => 8, 'min' => 6, 'max' => 64,
                    'label' => 'shortest_password_the_platform_accepts',
                    'help' => 'applies_to_every_sign_up_reset_and_staff_account_across_web_and_api',
                ],
                'auth_attempts_per_minute' => [
                    'type' => 'int', 'default' => 3, 'min' => 1, 'max' => 600,
                    'label' => 'sign_in_attempts_allowed_per_minute',
                ],
                'recaptcha_minimum_score' => [
                    'type' => 'ratio', 'default' => 0.5, 'min' => 0.0, 'max' => 1.0,
                    'label' => 'lowest_recaptcha_score_a_visitor_may_have_and_still_be_let_through',
                    'help' => 'higher_turns_away_more_bots_and_more_people',
                ],
                'api_requests_per_minute' => [
                    'type' => 'int', 'default' => 3000, 'min' => 60, 'max' => 100000,
                    'label' => 'api_requests_allowed_per_minute_per_client',
                ],
                MapLookup::PER_MINUTE => [
                    'type' => 'int', 'default' => 90, 'min' => 10, 'max' => 1000,
                    'label' => 'map_questions_one_visitor_may_ask_in_a_minute',
                    'help' => 'every_address_search_in_the_app_is_paid_for_with_your_google_key',
                ],
                MapLookup::PER_DAY => [
                    'type' => 'int', 'default' => 2000, 'min' => 50, 'max' => 100000,
                    'label' => 'map_questions_one_visitor_may_ask_in_a_day',
                ],
                MapLookup::OF_AN_ADDRESS_PER_MINUTE => [
                    'type' => 'int', 'default' => 900, 'min' => 90, 'max' => 100000,
                    'label' => 'map_questions_one_network_address_may_ask_in_a_minute',
                    'help' => 'many_visitors_may_share_one_address_so_this_is_much_higher_than_the_figure_of_one_visitor',
                ],
                MapLookup::OF_AN_ADDRESS_PER_DAY => [
                    'type' => 'int', 'default' => 20000, 'min' => 500, 'max' => 10000000,
                    'label' => 'map_questions_one_network_address_may_ask_in_a_day',
                    'help' => 'a_warning_is_given_on_the_monitoring_page_and_in_the_log_when_four_fifths_are_used',
                ],
                MapLookup::WARN_AFTER => [
                    'type' => 'int', 'default' => 5000, 'min' => 0, 'max' => 10000000,
                    'label' => 'write_a_warning_after_this_many_map_questions_of_the_whole_shop_in_a_day',
                    'help' => 'zero_writes_none_the_warning_is_in_the_log_of_the_server',
                ],
                RecordWhatIsDownloaded::PER_HOUR => [
                    'type' => 'int', 'default' => 60, 'min' => 0, 'max' => 10000,
                    'label' => 'lists_one_person_may_take_out_of_a_panel_in_an_hour',
                    'help' => 'zero_sets_no_limit_each_list_that_is_taken_is_written_in_the_audit_trail',
                ],
                RecordWhatIsDownloaded::LARGE => [
                    'type' => 'int', 'default' => 5000, 'min' => 0, 'max' => 10000000,
                    'label' => 'give_a_warning_when_a_list_that_is_taken_has_this_many_lines',
                    'help' => 'zero_gives_none_the_warning_is_on_the_security_page_of_the_monitoring',
                ],
                WhereAPageMayLoadFrom::SWITCH => [
                    'type' => 'toggle', 'default' => true,
                    'label' => 'watch_from_where_the_pages_load_their_scripts',
                    'help' => 'nothing_is_stopped_what_an_unknown_place_sends_is_written_in_the_log_of_the_server_once_a_day',
                ],
                SayHowAPageMayBeUsed::HTTPS_DAYS => [
                    'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 730,
                    'label' => 'days_a_browser_refuses_to_open_the_shop_without_https',
                    'help' => 'zero_is_off_begin_with_1_day_and_raise_it_only_while_the_certificate_renews_by_itself',
                ],
                SignInOfAnApp::DAYS_UNUSED => [
                    'type' => 'int', 'default' => 90, 'min' => 7, 'max' => 730,
                    'label' => 'days_after_which_a_sign_in_of_an_app_nobody_uses_is_over',
                    'help' => 'whoever_opens_the_app_at_least_this_often_stays_signed_in_it_holds_for_customers_sellers_staff_and_riders',
                ],
                GuestIdentifier::THE_RULE => [
                    'type' => 'toggle', 'default' => true, 'default_from' => [GuestIdentifier::class, 'anOldReleaseMayBuyUntilTheOwnerDecides'],
                    'label' => 'guests_on_an_old_release_of_the_app_may_still_buy',
                    'help' => 'they_see_again_only_what_the_same_phone_has_just_written_turn_it_off_once_the_old_releases_are_out_of_use',
                ],
                'checkout_orders_per_customer' => [
                    'type' => 'int', 'default' => 30, 'min' => 5, 'max' => 100000,
                    'label' => 'orders_one_customer_may_send_in_ten_minutes',
                ],
                'checkout_orders_per_address' => [
                    'type' => 'int', 'default' => 300, 'min' => 20, 'max' => 100000,
                    'label' => 'orders_one_address_may_send_in_ten_minutes',
                    'help' => 'many_customers_of_one_telephone_company_share_one_address',
                ],
                'checkout_coupons_per_customer' => [
                    'type' => 'int', 'default' => 30, 'min' => 5, 'max' => 100000,
                    'label' => 'coupons_one_customer_may_try_in_ten_minutes',
                ],
                'checkout_coupons_per_address' => [
                    'type' => 'int', 'default' => 300, 'min' => 20, 'max' => 100000,
                    'label' => 'coupons_one_address_may_try_in_ten_minutes',
                    'help' => 'many_customers_of_one_telephone_company_share_one_address',
                ],
            ],
        ],

        'advertising' => [
            'title' => 'advertising',
            'help' => 'what_the_houses_that_sell_adverts_are_told_and_what_never',
            'icon' => 'megaphone',
            'policies' => [
                AdEvents::SWITCH => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'tell_the_advertisers_what_is_looked_at_and_bought',
                    'help' => 'only_of_visitors_who_may_be_measured_and_never_of_the_goods_you_keep_out',
                ],
                ProductFeed::SWITCH => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'keep_a_list_of_the_goods_for_google_and_meta',
                    'help' => 'one_address_for_each_country_and_language_written_anew_every_hour',
                ],
            ],
        ],

        'analytics' => [
            'title' => 'analytics_and_privacy',
            'help' => 'what_is_measured_about_live_customer_traffic_who_is_excluded_and_how_long_it_is_kept',
            'icon' => 'reports',
            'policies' => [
                'analytics_enabled' => [
                    'type' => 'toggle', 'default' => true,
                    'label' => 'measure_visits_at_all',
                ],
                'analytics_respect_do_not_track' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'honour_the_do_not_track_header',
                    'help' => 'refused_visits_are_counted_on_the_data_quality_screen_so_the_drop_has_an_explanation',
                ],
                ConsentRules::RULE => [
                    'type' => 'choice_by_country', 'default' => [],
                    'options' => [ConsentRules::ASK_FIRST, ConsentRules::TELL, ConsentRules::DO_NOT_ASK],
                    'fixed_in' => ConsentRules::ALWAYS_ASKED,
                    'label' => 'before_measuring_advertising_and_marketing_messages',
                    'help' => 'one_answer_for_all_three_nothing_waits_for_the_basket_the_sign_in_the_language_or_the_letters_of_an_order',
                ],
                'analytics_require_consent' => [
                    'type' => 'toggle', 'default' => false, 'until' => ConsentRules::RULE,
                    'label' => 'measure_nothing_until_a_visitor_accepts_cookies',
                ],
                WayToTheBasket::SWITCH => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'follow_a_product_from_the_part_of_a_page_it_was_taken_from',
                    'help' => 'the_basket_and_the_order_then_say_which_part_it_was_only_of_visitors_who_may_be_measured',
                ],
                'analytics_mask_ip' => [
                    'type' => 'toggle', 'default' => true,
                    'label' => 'mask_the_ip_to_its_network_before_hashing_it',
                ],
                'analytics_store_country' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'store_the_visitors_country',
                ],
                'analytics_exclude_bots' => [
                    'type' => 'toggle', 'default' => true,
                    'label' => 'leave_bots_out_of_the_reports',
                ],
                'analytics_exclude_internal' => [
                    'type' => 'toggle', 'default' => true,
                    'label' => 'leave_your_own_staffs_browsing_out_of_the_reports',
                ],
                'analytics_session_gap_minutes' => [
                    'type' => 'int', 'default' => 30, 'min' => 1, 'max' => 1440,
                    'label' => 'minutes_of_inactivity_that_end_a_visit',
                ],
                'analytics_engaged_after_seconds' => [
                    'type' => 'int', 'default' => 10, 'min' => 1, 'max' => 3600,
                    'label' => 'seconds_on_the_shop_before_a_visit_counts_as_engaged',
                ],
                'analytics_retention_event_days' => [
                    'type' => 'int', 'default' => 90, 'min' => 1, 'max' => 3650,
                    'label' => 'days_individual_events_are_kept',
                ],
                'analytics_retention_session_days' => [
                    'type' => 'int', 'default' => 400, 'min' => 1, 'max' => 3650,
                    'label' => 'days_sessions_are_kept',
                ],
                'analytics_retention_daily_days' => [
                    'type' => 'int', 'default' => 1100, 'min' => 1, 'max' => 3650,
                    'label' => 'days_the_daily_rollups_are_kept',
                    'help' => 'the_rollups_are_small_and_are_what_every_long_range_chart_reads',
                ],
                ClosedAccounts::DAYS_KEPT => [
                    'type' => 'int', 'default' => 180, 'min' => 1, 'max' => 3650,
                    'label' => 'days_the_conversations_of_a_closed_account_wait_at_most',
                    'help' => 'they_wait_only_while_an_order_a_payment_a_refund_or_a_complaint_is_open',
                ],
                FormerlyClosedAccounts::IS_CLEARED => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'clear_what_formerly_closed_accounts_left_behind',
                    'help' => 'addresses_baskets_conversations_and_pictures_go_for_good_take_a_backup_first',
                ],
                ForgottenGuests::ADDRESS_DAYS => [
                    'type' => 'int', 'default' => 30, 'min' => 1, 'max' => 3650,
                    'label' => 'days_the_network_address_of_a_visitor_without_an_account_is_kept',
                ],
                ForgottenGuests::GUEST_DAYS => [
                    'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 3650,
                    'label' => 'days_a_visitor_without_a_cart_an_order_or_an_address_is_kept',
                    'help' => 'zero_keeps_them_an_installed_app_that_was_not_opened_for_longer_may_have_to_begin_anew',
                ],
            ],
        ],

        'developer' => [
            'title' => 'developer_portal',
            'help' => 'what_the_api_console_may_do_and_whether_response_shapes_are_learned_from_traffic',
            'icon' => 'code',
            'policies' => [
                'developer_console_enabled' => [
                    'type' => 'toggle', 'default' => true,
                    'label' => 'the_api_console_is_available',
                ],
                'developer_console_allow_writes' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'the_console_may_send_writes',
                    'help' => 'off_by_default_everywhere_a_console_on_an_admin_panel_sends_real_requests_at_the_shop_that_takes_the_orders',
                ],
                'developer_console_rate_limit' => [
                    'type' => 'int', 'default' => 20, 'min' => 1, 'max' => 600,
                    'label' => 'console_requests_per_minute_per_administrator',
                ],
                'developer_record_response_shapes' => [
                    'type' => 'toggle', 'default' => true,
                    'label' => 'learn_response_shapes_from_real_traffic',
                    'help' => 'only_keys_and_types_are_stored_never_a_value_from_any_response',
                ],
            ],
        ],

        'integrations' => [
            'title' => 'webhook_delivery',
            'help' => 'how_hard_the_platform_tries_before_a_sellers_event_is_lost',
            'icon' => 'plug',
            'policies' => [
                'webhook_max_attempts' => [
                    'type' => 'int', 'default' => 5, 'min' => 1, 'max' => 20,
                    'label' => 'delivery_attempts_before_a_webhook_is_given_up_on',
                ],
                'webhook_timeout_seconds' => [
                    'type' => 'int', 'default' => 8, 'min' => 1, 'max' => 120,
                    'label' => 'seconds_to_wait_for_the_receiving_endpoint',
                ],
                'webhook_backoff_minutes' => [
                    'type' => 'int', 'default' => 2, 'min' => 1, 'max' => 240,
                    'label' => 'minutes_before_the_first_retry_doubling_each_attempt',
                ],
            ],
        ],

        'finance' => [
            'title' => 'payment_terms',
            'help' => 'what_the_marketplace_promises_its_sellers_about_when_they_are_paid',
            'icon' => 'wallet',
            'policies' => [
                'payout_holding_days' => [
                    'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 180,
                    'label' => 'days_an_earning_is_held_before_it_becomes_available',
                    'help' => 'a_floor_on_top_of_the_category_return_window_zero_leaves_the_return_window_alone',
                ],
                'payout_minimum_amount' => [
                    'type' => 'decimal', 'default' => 0.0, 'min' => 0, 'max' => 1000000,
                    'label' => 'smallest_balance_a_seller_may_request_a_payout_for',
                ],
                'payout_dual_control_amount' => [
                    'type' => 'decimal', 'default' => 0.0, 'min' => 0, 'max' => 100000000,
                    'label' => 'payout_amount_above_which_a_second_approver_is_required',
                    'help' => 'zero_switches_the_second_approver_off',
                ],
                'payout_bank_change_freeze_hours' => [
                    'type' => 'int', 'default' => 24, 'min' => 0, 'max' => 720,
                    'label' => 'hours_payouts_are_frozen_after_a_seller_changes_their_bank_details',
                    'help' => 'the_platforms_anti_account_takeover_hold_the_length_is_what_a_risk_team_retunes_after_an_incident',
                ],
                'reconciliation_lookback_days' => [
                    'type' => 'int', 'default' => 30, 'min' => 1, 'max' => 730,
                    'label' => 'days_a_sellers_reconciliation_looks_back_by_default',
                ],
                CashOfCouriers::RULE => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'the_sheets_of_couriers_are_laid_beside_the_cash_they_took',
                    'help' => 'a_page_beside_the_orders_shows_what_each_courier_paid_and_what_it_still_owes_and_no_money_moves',
                ],
                CalendarOfSettlements::RULE => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'settlements_are_drawn_on_set_days',
                    'help' => 'on_these_days_a_settlement_is_drawn_and_waits_for_your_approval_nobody_is_paid_by_it_off_draws_every_night_as_before',
                ],
                CalendarOfSettlements::RHYTHM => [
                    'type' => 'choice', 'default' => SettlementDays::WEEKLY, 'options' => SettlementDays::RHYTHMS,
                    'label' => 'how_often_settlements_are_drawn',
                    'help' => 'a_shop_can_have_days_of_its_own_on_the_page_of_its_ledger',
                ],
                CalendarOfSettlements::WEEKDAY => [
                    'type' => 'choice', 'default' => 'monday', 'options' => CalendarOfSettlements::WEEKDAYS,
                    'label' => 'day_of_the_week_for_weekly_settlements',
                ],
                CalendarOfSettlements::DAY_OF_MONTH => [
                    'type' => 'int', 'default' => 1, 'min' => 1, 'max' => SettlementDays::LAST_DAY,
                    'label' => 'day_of_the_month_for_monthly_settlements',
                ],
                BankFileOfSettlements::RULE => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'approved_settlements_can_be_taken_out_as_a_bank_file',
                    'help' => 'the_file_names_the_account_and_the_amount_of_each_shop_and_changes_nothing_here',
                ],
                SettlementSwitches::KEPT => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'what_each_gateway_owes_is_kept_payment_by_payment',
                    'help' => 'each_payment_is_laid_beside_the_statement_the_transfer_and_the_bank_no_money_moves_and_no_customer_waits_for_it',
                ],
                SettlementSwitches::COSTS => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'the_fee_of_a_payment_comes_from_its_settlement',
                    'help' => 'the_running_costs_then_take_the_fee_the_gateway_really_charged_in_place_of_the_estimate',
                ],
                ChannelMoney::STATEMENTS => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'the_statements_of_marketplaces_gateways_and_carriers_are_kept',
                    'help' => 'a_page_beside_the_accounting_takes_their_files_and_shows_what_is_owed_what_is_held_and_what_was_paid_out_no_money_moves',
                ],
                ChannelMoney::BANK => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'the_lines_of_your_bank_are_laid_beside_the_payouts',
                    'help' => 'only_a_line_of_the_bank_says_that_a_payout_arrived_works_with_the_switch_above',
                ],
                ChannelMoney::COSTS => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'the_fees_of_an_approved_statement_count_as_running_costs',
                    'help' => 'only_where_the_channel_does_not_send_its_fees_by_itself_so_that_none_counts_twice',
                ],
                CommissionInvoices::RULE => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'the_platform_invoices_its_commission',
                    'help' => 'each_approved_settlement_gets_one_invoice_in_the_series_of_your_company_ask_your_accountant_whether_your_country_requires_it',
                ],
                CommissionInvoices::TAX => [
                    'type' => 'decimal', 'default' => 0.0, 'min' => 0, 'max' => 100,
                    'label' => 'tax_percent_contained_in_the_commission',
                    'help' => 'the_invoice_shows_this_tax_inside_the_commission_already_charged_and_charges_nothing_more_zero_shows_no_tax',
                ],
            ],
        ],

        'second_approver' => [
            'title' => 'a_second_person_for_critical_actions',
            'help' => 'an_action_switched_on_here_changes_nothing_until_another_administrator_of_the_same_module_and_country_approves_it',
            'help_in_one_country' => 'an_action_switched_on_here_changes_nothing_until_another_administrator_of_the_same_module_approves_it',
            'icon' => 'user-check',
            'policies' => [
                'second_approver_for_role_changes' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'a_role_or_an_employees_account_is_changed',
                    'help' => 'closing_an_employees_account_never_waits_because_it_only_takes_access_away',
                ],
                'second_approver_for_staff_countries' => [
                    'type' => 'toggle', 'default' => false,
                    'between_countries' => true,
                    'label' => 'an_employee_is_given_countries',
                    'help' => 'countries_are_given_and_taken_back_from_the_server_and_the_command_waits_like_a_screen',
                ],
                'second_approver_for_credentials' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'a_key_or_a_password_of_an_outside_service_is_changed',
                    'help' => 'payment_sms_mail_storage_courier_marketplace_and_accounting_accounts',
                ],
                'second_approver_for_store_switches' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'a_store_is_opened_paused_or_closed',
                    'help' => 'the_state_of_a_country_store_the_default_store_maintenance_mode_and_the_in_house_shop',
                    'help_in_one_country' => 'maintenance_mode_and_the_in_house_shop',
                ],
                'second_approver_for_settlement_destinations' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'an_account_customers_transfer_money_to_is_changed',
                    'help' => 'the_offline_payment_methods_a_company_account_with_a_gateway_is_changed_with_its_keys',
                ],
                'second_approver_for_stock_releases' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'goods_that_were_held_back_are_released',
                    'help' => 'a_shipment_sent_by_hand_and_a_marketplace_order_let_through_after_its_market_stopped',
                    'help_in_one_country' => 'a_shipment_sent_by_hand',
                ],
                'second_approver_for_legal_pages' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'a_page_of_terms_or_policies_customers_read_is_changed',
                    'help' => 'the_pages_every_store_shares_a_legal_text_of_one_country_always_needs_somebody_who_did_not_write_it',
                    'help_in_one_country' => 'the_terms_the_policies_and_the_other_pages_of_the_shop',
                ],
                'second_approver_for_integration_switches' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'an_integration_is_switched_on_or_off',
                    'help' => 'payment_gateways_messages_file_storage_and_marketplace_accounts_a_carrier_is_switched_together_with_its_keys',
                ],
                'second_approver_for_commission_rates' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'what_the_marketplace_takes_of_a_sale_is_changed',
                    'help' => 'the_commission_rules_and_the_own_rate_of_a_seller',
                ],
                'second_approver_refund_amount_sar' => [
                    'type' => 'decimal', 'currency' => 'SAR', 'default' => 0.0, 'min' => 0, 'max' => 100000000,
                    'label' => 'refund_amount_from_which_a_second_person_approves_sar',
                    'help' => 'zero_switches_the_second_approver_off',
                ],
                'second_approver_refund_amount_aed' => [
                    'type' => 'decimal', 'currency' => 'AED', 'default' => 0.0, 'min' => 0, 'max' => 100000000,
                    'label' => 'refund_amount_from_which_a_second_person_approves_aed',
                    'help' => 'zero_switches_the_second_approver_off',
                ],
                'second_approver_refund_amount_kwd' => [
                    'type' => 'decimal', 'currency' => 'KWD', 'default' => 0.0, 'min' => 0, 'max' => 100000000, 'step' => 0.001,
                    'label' => 'refund_amount_from_which_a_second_person_approves_kwd',
                    'help' => 'zero_switches_the_second_approver_off',
                ],
                'second_approver_refund_amount_qar' => [
                    'type' => 'decimal', 'currency' => 'QAR', 'default' => 0.0, 'min' => 0, 'max' => 100000000,
                    'label' => 'refund_amount_from_which_a_second_person_approves_qar',
                    'help' => 'zero_switches_the_second_approver_off',
                ],
                'second_approver_refund_amount_bhd' => [
                    'type' => 'decimal', 'currency' => 'BHD', 'default' => 0.0, 'min' => 0, 'max' => 100000000, 'step' => 0.001,
                    'label' => 'refund_amount_from_which_a_second_person_approves_bhd',
                    'help' => 'zero_switches_the_second_approver_off',
                ],
                'second_approver_refund_amount_omr' => [
                    'type' => 'decimal', 'currency' => 'OMR', 'default' => 0.0, 'min' => 0, 'max' => 100000000, 'step' => 0.001,
                    'label' => 'refund_amount_from_which_a_second_person_approves_omr',
                    'help' => 'zero_switches_the_second_approver_off',
                ],
                'second_approver_refund_amount_iqd' => [
                    'type' => 'decimal', 'currency' => 'IQD', 'default' => 0.0, 'min' => 0, 'max' => 100000000000,
                    'label' => 'refund_amount_from_which_a_second_person_approves_iqd',
                    'help' => 'zero_switches_the_second_approver_off',
                ],
                'second_approver_refund_amount_syp' => [
                    'type' => 'decimal', 'currency' => 'SYP', 'default' => 0.0, 'min' => 0, 'max' => 100000000000,
                    'label' => 'refund_amount_from_which_a_second_person_approves_syp',
                    'help' => 'zero_switches_the_second_approver_off',
                ],
                'second_approver_refund_amount_eur' => [
                    'type' => 'decimal', 'currency' => 'EUR', 'default' => 0.0, 'min' => 0, 'max' => 100000000,
                    'label' => 'refund_amount_from_which_a_second_person_approves_eur',
                    'help' => 'zero_switches_the_second_approver_off',
                ],
            ],
        ],

        'money' => [
            'title' => 'how_money_is_counted',
            'help' => 'these_rules_count_from_now_on_and_change_no_order_that_is_already_recorded',
            'icon' => 'wallet',
            'policies' => [
                MoneyRules::WHOLE_AMOUNTS_REACH_THE_WALLET => [
                    'type' => 'toggle', 'default' => false, 'default_from' => [MoneyRules::class, 'untilTheOwnerDecides'],
                    'label' => 'give_back_to_the_wallet_the_whole_amount',
                    'help' => 'off_the_last_part_of_the_amount_is_cut_and_the_customer_receives_a_little_less',
                ],
                MoneyRules::TILLS_ROUND_AS_THE_CHECKOUT => [
                    'type' => 'toggle', 'default' => false, 'default_from' => [MoneyRules::class, 'untilTheOwnerDecides'],
                    'label' => 'round_a_sale_at_the_till_as_the_website_does',
                    'help' => 'off_the_till_cuts_the_last_part_of_the_total_instead_of_rounding_it',
                ],
                MoneyRules::COUPONS_ARE_JUDGED_BY_THEIR_DISCOUNT => [
                    'type' => 'toggle', 'default' => false, 'default_from' => [MoneyRules::class, 'untilTheOwnerDecides'],
                    'label' => 'accept_a_percentage_coupon_on_a_small_basket',
                    'help' => 'off_a_coupon_of_15_per_cent_is_refused_on_a_basket_under_15',
                ],
                MoneyRules::POINTS_ARE_TAKEN_BACK_AS_GIVEN => [
                    'type' => 'toggle', 'default' => false, 'default_from' => [MoneyRules::class, 'untilTheOwnerDecides'],
                    'label' => 'take_back_on_a_return_the_very_points_the_order_gave',
                    'help' => 'off_a_return_may_take_back_more_points_or_fewer_than_the_order_gave',
                ],
                MoneyRules::COMMISSION_IS_COUNTED_TO_THE_COIN => [
                    'type' => 'toggle', 'default' => false, 'default_from' => [MoneyRules::class, 'untilTheOwnerDecides'],
                    'label' => 'count_the_commission_to_the_smallest_coin',
                    'help' => 'off_the_commission_of_an_order_is_rounded_to_two_decimals_also_where_the_money_has_three',
                ],
                MoneyRules::A_WALLET_SALE_IS_OWED_TO_THE_SHOP => [
                    'type' => 'toggle', 'default' => false, 'default_from' => [MoneyRules::class, 'untilTheOwnerDecides'],
                    'label' => 'owe_a_shop_what_its_customer_paid_from_the_wallet_at_the_till',
                    'help' => 'off_the_platform_keeps_that_money_and_records_nothing_owed_to_the_shop',
                ],
                MoneyRules::A_CATEGORY_RULE_REACHES_BENEATH => [
                    'type' => 'toggle', 'default' => false, 'default_from' => [MoneyRules::class, 'untilTheOwnerDecides'],
                    'label' => 'let_a_commission_rule_of_a_category_hold_for_all_beneath_it',
                    'help' => 'off_only_a_rule_of_a_main_category_counts_on_the_rule_of_the_nearest_category_is_taken',
                ],
                MoneyRules::A_SALE_HANDED_OVER_IS_BOOKED => [
                    'type' => 'toggle', 'default' => false, 'default_from' => [MoneyRules::class, 'untilTheOwnerDecides'],
                    'label' => 'book_a_sale_at_the_till_of_the_seller_app_like_every_delivered_order',
                    'help' => 'off_its_coupon_stands_in_no_list_of_expenses_and_whoever_invited_the_customer_gets_no_reward_for_it',
                ],
            ],
        ],

        'coupons' => [
            'title' => 'how_coupons_work',
            'help' => 'what_is_switched_off_here_stops_on_the_website_in_the_apps_and_at_the_till_together',
            'icon' => 'tag',
            'policies' => [
                CouponSwitches::CHOSEN_ITEMS => [
                    'type' => 'toggle', 'default' => false, 'default_from' => [CouponSwitches::class, 'untilTheOwnerDecides'],
                    'label' => 'a_coupon_may_be_for_chosen_products_categories_or_brands',
                    'help' => 'off_every_coupon_lowers_the_price_of_the_whole_basket_also_one_made_for_chosen_products',
                ],
                CouponSwitches::LIMITS => [
                    'type' => 'toggle', 'default' => false, 'default_from' => [CouponSwitches::class, 'untilTheOwnerDecides'],
                    'label' => 'a_coupon_may_have_a_total_number_of_uses_and_a_budget',
                    'help' => 'uses_from_before_it_was_switched_on_count_for_one_customer_and_not_for_the_total_or_the_budget',
                ],
                CouponSwitches::OF_CAMPAIGNS => [
                    'type' => 'toggle', 'default' => false, 'default_from' => [CouponSwitches::class, 'untilTheOwnerDecides'],
                    'label' => 'a_campaign_may_have_coupons_of_its_own',
                    'help' => 'off_the_coupons_of_a_campaign_work_at_any_time_like_every_other_so_stop_those_coupons_first',
                ],
                CouponsOfAGroup::SWITCH => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'a_coupon_may_be_for_one_group_of_customers',
                    'help' => 'off_the_form_of_a_coupon_asks_for_no_group_and_a_coupon_that_has_one_stays_its_own',
                ],
            ],
        ],

        'customer_messages' => [
            'title' => 'messages_to_customers',
            'help' => 'every_kind_is_off_until_you_switch_it_on_and_offers_only_reach_customers_who_agreed_to_them',
            'icon' => 'bell',
            'policies' => [
                'message_back_in_stock' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'tell_customers_that_a_product_they_waited_for_is_back',
                ],
                'message_back_in_stock_most' => [
                    'type' => 'int', 'default' => 5, 'min' => 1, 'max' => 50,
                    'label' => 'the_most_of_these_one_customer_gets_in_seven_days',
                ],
                'message_price_drop' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'tell_customers_that_a_wished_product_costs_less',
                ],
                'message_price_drop_most' => [
                    'type' => 'int', 'default' => 1, 'min' => 1, 'max' => 50,
                    'label' => 'the_most_of_these_one_customer_gets_in_seven_days',
                ],
                'message_order_shipped' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'send_a_letter_when_an_order_is_on_its_way',
                ],
                'message_order_shipped_most' => [
                    'type' => 'int', 'default' => 20, 'min' => 1, 'max' => 50,
                    'label' => 'the_most_of_these_one_customer_gets_in_seven_days',
                ],
                'message_order_delivered' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'send_a_letter_when_an_order_has_arrived',
                ],
                'message_order_delivered_most' => [
                    'type' => 'int', 'default' => 20, 'min' => 1, 'max' => 50,
                    'label' => 'the_most_of_these_one_customer_gets_in_seven_days',
                ],
                'message_order_cancelled' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'send_a_letter_when_an_order_is_cancelled',
                ],
                'message_order_cancelled_most' => [
                    'type' => 'int', 'default' => 20, 'min' => 1, 'max' => 50,
                    'label' => 'the_most_of_these_one_customer_gets_in_seven_days',
                ],
                'message_order_refunded' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'send_a_letter_when_money_was_given_back',
                ],
                'message_order_refunded_most' => [
                    'type' => 'int', 'default' => 20, 'min' => 1, 'max' => 50,
                    'label' => 'the_most_of_these_one_customer_gets_in_seven_days',
                ],
                'message_review_invitation' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'invite_customers_to_review_what_they_bought',
                ],
                'message_review_invitation_most' => [
                    'type' => 'int', 'default' => 1, 'min' => 1, 'max' => 50,
                    'label' => 'the_most_of_these_one_customer_gets_in_seven_days',
                ],
                'message_to_a_group' => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'let_the_administration_write_to_a_group_of_customers',
                ],
                'message_to_a_group_most' => [
                    'type' => 'int', 'default' => 1, 'min' => 1, 'max' => 50,
                    'label' => 'the_most_of_these_one_customer_gets_in_seven_days',
                ],
                MessageRules::PRICE_SHARE => [
                    'type' => 'int', 'default' => 10, 'min' => 1, 'max' => 90,
                    'label' => 'by_how_many_percent_of_the_lowest_price_of_the_last_30_days_it_has_to_fall',
                    'help' => 'the_earlier_price_in_the_message_is_that_lowest_price_and_never_another',
                ],
                MessageRules::REVIEW_AFTER_DAYS => [
                    'type' => 'int', 'default' => 7, 'min' => 1, 'max' => 90,
                    'label' => 'days_after_the_delivery_the_invitation_to_review_leaves',
                ],
                MessageRules::CHANNELS => [
                    'type' => 'multi_choice', 'default' => ['push_notification', 'email', 'whatsapp'], 'options' => ['push_notification', 'email', 'whatsapp'],
                    'label' => 'the_channels_a_message_may_take',
                    'help' => 'one_message_takes_one_channel_the_first_that_reaches_the_customer_letters_about_orders_always_go_by_email',
                ],
                MessageRules::MOST_OFFERS => [
                    'type' => 'int', 'default' => 2, 'min' => 1, 'max' => 50,
                    'label' => 'the_most_offers_of_all_kinds_together_one_customer_gets_in_seven_days',
                ],
                MessageRules::EARLIEST => [
                    'type' => 'time', 'default' => '09:00',
                    'label' => 'no_offer_leaves_before',
                ],
                MessageRules::LATEST => [
                    'type' => 'time', 'default' => '21:00',
                    'label' => 'no_offer_leaves_after',
                ],
            ],
        ],

        'goods_sent_back' => [
            'title' => 'orders_called_off_and_goods_sent_back',
            'help' => 'what_happens_to_money_coupons_and_goods_when_an_order_does_not_stay_with_the_customer',
            'icon' => 'refresh',
            'policies' => [
                WhenACancellationRefundsTheWallet::RULE => [
                    'type' => 'choice', 'default' => WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY,
                    'default_from' => [WhenACancellationRefundsTheWallet::class, 'untilTheOwnerDecides'],
                    'options' => WhenACancellationRefundsTheWallet::RULES,
                    'label' => 'what_happens_to_the_money_of_a_paid_order_that_is_called_off',
                    'help' => 'in_the_european_union_only_what_the_wallet_paid_goes_there_by_itself_the_rest_waits_for_you_on_a_list',
                ],
                CouponsOfCancelledOrders::RULE => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'a_coupon_may_be_used_again_when_its_order_is_called_off',
                    'help' => 'off_a_coupon_that_works_once_is_lost_with_the_order_it_was_used_on',
                ],
                PiecesOfALine::RULE => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'a_customer_may_send_back_some_of_the_pieces_of_a_line',
                    'help' => 'off_a_line_is_always_sent_back_as_a_whole',
                ],
                ReasonsForAReturn::LIST_IS_USED => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'a_customer_chooses_the_reason_from_a_list',
                    'help' => 'off_a_customer_writes_the_reason_in_their_own_words',
                ],
                ReasonsForAReturn::LIST => [
                    'type' => 'multi_choice', 'default' => ReasonsForAReturn::TO_BEGIN_WITH, 'options' => ReasonsForAReturn::ALL,
                    'label' => 'the_reasons_on_the_list',
                ],
                ExchangeOfAReturn::RULE => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'a_customer_may_ask_for_another_one_in_the_place_of_the_money',
                    'help' => 'an_accepted_exchange_becomes_a_second_order_that_costs_nothing',
                ],
                SecondLookAtARefusal::DAYS => [
                    'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 90,
                    'label' => 'days_in_which_a_customer_may_ask_the_platform_to_look_at_a_refused_return_again',
                    'help' => 'zero_and_the_answer_of_the_shop_is_the_last_one',
                ],
                GuestOrderKey::RULE => [
                    'type' => 'toggle', 'default' => false,
                    'label' => 'a_guest_may_call_off_an_order_and_send_goods_back',
                    'help' => 'after_a_code_that_goes_to_the_phone_and_the_e_mail_of_the_order',
                ],
            ],
        ],

        'record_keeping' => [
            'title' => 'how_long_records_are_kept',
            'help' => 'each_country_keeps_each_kind_of_record_for_its_own_number_of_days_and_nothing_is_removed_by_itself_when_they_have_passed',
            'icon' => 'clock',
            'policies' => [
                'records_kept_days_audit_trail' => [
                    'type' => 'days_by_country', 'default' => [], 'min' => 1, 'max' => 36500,
                    'label' => 'days_the_audit_trail_is_kept',
                    'help' => 'the_oldest_lines_of_the_platforms_trail_can_only_be_cut_once_every_country_has_a_number_here',
                ],
                'records_kept_days_ledgers' => [
                    'type' => 'days_by_country', 'default' => [], 'min' => 1, 'max' => 36500,
                    'label' => 'days_the_ledgers_and_the_invoice_numbers_are_kept',
                ],
                'records_kept_days_stock_movements' => [
                    'type' => 'days_by_country', 'default' => [], 'min' => 1, 'max' => 36500,
                    'label' => 'days_the_stock_movements_are_kept',
                ],
                'records_kept_days_orders' => [
                    'type' => 'days_by_country', 'default' => [], 'min' => 1, 'max' => 36500,
                    'label' => 'days_the_orders_and_their_returns_are_kept',
                ],
            ],
        ],

        'platform' => [
            'title' => 'sweep_and_page_limits',
            'help' => 'how_much_the_platform_looks_at_in_one_pass_raise_these_as_the_marketplace_grows',
            'icon' => 'layers',
            'policies' => [
                'limit_automation_sweep' => [
                    'type' => 'int', 'default' => 200, 'min' => 10, 'max' => 10000,
                    'label' => 'automation_rules_evaluated_in_one_sweep',
                ],
                'limit_audit_rows' => [
                    'type' => 'int', 'default' => 200, 'min' => 20, 'max' => 5000,
                    'label' => 'audit_rows_a_seller_may_page_back_through',
                ],
                'limit_control_tower_rows' => [
                    'type' => 'int', 'default' => 500, 'min' => 50, 'max' => 20000,
                    'label' => 'open_issues_and_deadlines_read_per_control_tower_load',
                ],
                'limit_admin_seller_rollup' => [
                    'type' => 'int', 'default' => 200, 'min' => 20, 'max' => 10000,
                    'label' => 'sellers_included_in_the_admin_issue_rollup',
                ],
            ],
        ],
    ];

    /** @return array<string, array<string, mixed>> every policy definition, keyed by setting name */
    public static function definitions(): array
    {
        static $flat = null;

        if ($flat === null) {
            $flat = [];
            foreach (self::GROUPS as $group => $meta) {
                foreach ($meta['policies'] as $key => $definition) {
                    $flat[$key] = $definition + ['group' => $group];
                }
            }
        }

        return $flat;
    }

    public static function definition(string $key): ?array
    {
        return self::definitions()[$key] ?? null;
    }

    public static function has(string $key): bool
    {
        return isset(self::definitions()[$key]);
    }

    /** @return array<int, string> the keys in one group, in declared order */
    public static function keysIn(string $group): array
    {
        return array_keys(self::GROUPS[$group]['policies'] ?? []);
    }
}