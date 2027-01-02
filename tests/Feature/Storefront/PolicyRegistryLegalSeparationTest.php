<?php

namespace Tests\Feature\Storefront;

use App\Services\Platform\Policy;
use App\Services\Platform\PolicyRegistry;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionMethod;
use Tests\Support\NamesLegalDocumentTypes;
use Tests\TestCase;

/**
 * I2-06: the registry of the operating rules of the platform (PolicyRegistry, read through Policy) and the legal texts of a storefront are different things, and the legal text work does not
 * touch the registry. A rule such as "hours before an order is raised as stuck" is a number an operator tunes; a text such as the terms or the privacy policy is a document a lawyer reads. A registry
 * key or group that took the name of a legal document type (terms, privacy_policy) would blur the two, and a key shares its table, business_settings, with the setting that holds a business page.
 *
 * Criterion 1, unchanged: the groups and the policies of each, and the public members of the two classes, are written out below by hand. A test cannot diff a branch against main, so it pins what the
 * legal work must not disturb: adding, renaming, moving or removing a group or a policy fails it, with the list of what changed. Not pinned: the definitions (type, default, bounds, labels, help) and
 * the code of Policy, and the other file of app/Services/Platform (PasswordPolicy).
 *
 * Criterion 2, not named for a legal document: no group or policy name equals or contains, as a whole word, the type of a legal text (the types of the legal text store: the documents a storefront must
 * publish, read from its configuration, and the ones no storefront requires yet), no type is a policy of the registry, and no policy takes the setting name of a business page (the page list and the
 * cookie text, which shares the table of the registry, in both the spellings the codebase uses; the list of them is kept with the check, in Tests\Support\NamesLegalDocumentTypes).
 * Whole words only, the singular and the plural being one word: 'returns' is 'return' and 'cookie' is 'cookies', but 'returnable' is not 'return'.
 * The check is proved on in-memory registries below, one that blurs the two and one that does not. A name that holds no type and is not a setting name of a page is not judged: what a rule is called
 * is the owner's, the test only keeps the names of the legal documents and of the pages out of the registry.
 *
 * KNOWN COINCIDENCES, LISTED BY NAME. Seventeen names of the registry do contain a type as a whole word, and each is listed with the reason it is an operating rule all the same, by
 * the check itself (Tests\Support\NamesLegalDocumentTypes, which LegalVersusOperatingRulesTest reads too); any other name that does the same fails. Whether the owner wants them
 * renamed is the owner's to say. The titles of two groups use the words too ('payment_terms', 'analytics_and_privacy'); titles are labels, not names, and are checked by
 * LegalVersusOperatingRulesTest, not here.
 */
class PolicyRegistryLegalSeparationTest extends TestCase
{
    use NamesLegalDocumentTypes;

    private const UPDATE_THE_LIST = 'The registry of the platform\'s operating rules is not touched by the legal text work (I2-06). If this change is deliberate, update EXPECTED_POLICIES in this test in the same change, and say why in its message.';

    /** @var array<string, list<string>> the groups of PolicyRegistry and the policies of each, as they are today */
    private const EXPECTED_POLICIES = [
        'operations' => [
            'ops_stuck_order_hours', 'ops_stuck_stop_after_days', 'ops_sla_urgent_fraction', 'ops_sla_closing_minutes', 'ops_sla_soon_minutes',
            'ops_returns_response_hours', 'ops_returns_processing_hours', 'ops_finance_grace_hours', 'ops_batch_expiry_days',
        ],
        'inventory' => [
            'stock_cover_critical_days', 'stock_cover_low_days', 'stock_cover_raise_days', 'stock_cover_opportunity_days',
            'stock_velocity_days', 'stock_stale_days', 'stock_stale_minimum_units',
            // What happens to goods that come back, whether a sale leaves the batches, and what the packing table and the page of a product show.
            'returned_goods_wait_for_a_look', 'batches_follow_the_sales', 'the_packing_table_is_used', 'a_parcel_that_left_moves_its_order',
            'expired_batches_leave_the_shelf', 'the_shortest_expiry_is_shown_to_customers',
            'the_shop_suggests_what_to_order', 'sellers_see_what_to_order', 'buying_cover_days', 'buying_delivery_days', 'buying_reserve_days', 'buying_least_sold', 'buying_least_days',
        ],
        'catalog' => [
            'catalog_quality_bar', 'catalog_price_swing_ratio', 'catalog_price_swing_hours',
            // How many texts the writing assistant may write for the whole shop.
            'ai_answers_of_the_shop_in_a_month',
        ],
        'commerce' => [
            'commerce_max_pins', 'commerce_max_exclusions', 'commerce_max_boosts', 'commerce_max_boost_weight', 'commerce_max_chain',
            'commerce_max_collection_rules', 'commerce_max_segment_rules', 'commerce_max_campaign_overrides', 'commerce_max_variants',
        ],
        'shipping' => ['shipping_silent_hours', 'shipping_stop_after_days'],
        'compliance' => [
            'compliance_expiry_notice_days',
            'health_watch_cancellation_rate', 'health_watch_return_rate', 'health_watch_refund_rate', 'health_watch_rating', 'health_watch_strikes',
            'health_at_risk_cancellation_rate', 'health_at_risk_return_rate', 'health_at_risk_refund_rate', 'health_at_risk_rating', 'health_at_risk_strikes',
            // What a seller on watch or at risk may still do, and whether sellers are asked again when their terms change.
            'seller_watch_new_products', 'seller_at_risk_new_products', 'seller_watch_holding_days', 'seller_at_risk_holding_days',
            'ask_sellers_again_when_the_words_change',
        ],
        'security' => [
            'password_minimum_length', 'auth_attempts_per_minute', 'recaptcha_minimum_score', 'api_requests_per_minute',
            // How often a map, a list or the checkout may be asked, and how long a sign-in of an app lasts.
            'map_lookups_per_minute', 'map_lookups_per_day', 'map_lookups_of_one_address_per_minute', 'map_lookups_of_one_address_per_day',
            'map_lookups_of_the_shop_before_a_warning', 'exports_per_hour', 'export_lines_before_a_warning', 'security_watch_page_sources',
            'security_https_remembered_for_days', 'days_a_sign_in_of_an_app_lasts_without_being_used', 'guests_on_an_old_release_of_the_app_may_buy',
            'checkout_orders_per_customer', 'checkout_orders_per_address', 'checkout_coupons_per_customer', 'checkout_coupons_per_address',
        ],
        'analytics' => [
            'analytics_enabled', 'analytics_respect_do_not_track', 'analytics_require_consent', 'analytics_mask_ip', 'analytics_store_country',
            'analytics_exclude_bots', 'analytics_exclude_internal', 'analytics_session_gap_minutes', 'analytics_engaged_after_seconds',
            'analytics_retention_event_days', 'analytics_retention_session_days', 'analytics_retention_daily_days',
            // What is measured of a visitor, and how long what a visitor or a closed account left is kept.
            'consent_rule_by_country', 'products_are_followed_from_their_part', 'closed_account_conversations_days', 'clear_what_formerly_closed_accounts_left',
            'guest_network_address_kept_days', 'guest_without_anything_kept_days',
        ],
        'developer' => ['developer_console_enabled', 'developer_console_allow_writes', 'developer_console_rate_limit', 'developer_record_response_shapes'],
        'integrations' => ['webhook_max_attempts', 'webhook_timeout_seconds', 'webhook_backoff_minutes'],
        'finance' => [
            'payout_holding_days', 'payout_minimum_amount', 'payout_dual_control_amount', 'payout_bank_change_freeze_hours', 'reconciliation_lookback_days',
            // The cash of the couriers, the days on which settlements are drawn, and the invoice of the commission.
            'cash_of_couriers_is_matched', 'settlements_follow_a_calendar', 'settlement_calendar_rhythm', 'settlement_calendar_weekday',
            'settlement_calendar_day_of_month', 'settlements_as_a_bank_file', 'commission_is_invoiced', 'commission_invoice_tax_percent',
            'settlements_of_gateways_are_kept', 'fees_of_payments_come_from_their_settlement', 'settlements_of_channels_are_kept', 'bank_lines_are_laid_beside_payouts', 'fees_of_statements_go_to_the_costs',
        ],
        'second_approver' => [
            'second_approver_for_role_changes', 'second_approver_for_staff_countries', 'second_approver_for_credentials', 'second_approver_for_store_switches',
            'second_approver_for_settlement_destinations', 'second_approver_for_stock_releases', 'second_approver_for_legal_pages', 'second_approver_for_integration_switches',
            'second_approver_refund_amount_sar', 'second_approver_refund_amount_aed', 'second_approver_refund_amount_kwd',
            'second_approver_refund_amount_qar', 'second_approver_refund_amount_bhd', 'second_approver_refund_amount_omr',
            // The money of a shop of Iraq, of Syria and of a country of the euro, whose refunds had no amount to be measured by.
            'second_approver_refund_amount_iqd', 'second_approver_refund_amount_syp', 'second_approver_refund_amount_eur',
            // What the marketplace takes of a sale.
            'second_approver_for_commission_rates',
        ],
        // How an amount is counted, which was a line of the server's environment and is the owner's to decide in the panel since 2026-12-30.
        'money' => [
            'money_whole_amounts_reach_the_wallet', 'money_tills_round_as_the_checkout', 'money_coupons_are_judged_by_their_discount',
            'money_points_are_taken_back_as_given', 'money_commission_is_counted_to_the_coin',
            // What a shop is owed of a sale at a till, and how far a commission rule of a category reaches.
            'money_a_wallet_sale_is_owed_to_the_shop', 'money_a_category_rule_reaches_beneath', 'money_a_sale_handed_over_is_booked',
        ],
        'record_keeping' => [
            'records_kept_days_audit_trail', 'records_kept_days_ledgers', 'records_kept_days_stock_movements', 'records_kept_days_orders',
        ],
        'platform' => ['limit_automation_sweep', 'limit_audit_rows', 'limit_control_tower_rows', 'limit_admin_seller_rollup'],
        'order_marks' => [
            // The marks an order gets that somebody should look at before it is sent.
            'mark_refused_parcels_of_a_phone', 'mark_accounts_on_a_phone', 'mark_first_cash_order_amount', 'mark_a_seller_who_buys_from_their_shop',
            'marks_look_back_days',
        ],
        'advertising' => [
            // What the advertisers hear of, and the list of goods their machines fetch.
            'tell_the_advertisers_what_is_sold', 'product_feed_is_kept',
        ],
        'coupons' => [
            // What a coupon may be made for.
            'coupons_for_chosen_items', 'coupons_have_limits', 'coupons_of_campaigns', 'coupons_for_a_group',
        ],
        'customer_messages' => [
            // Which messages a customer gets, how many of each in seven days, and at what hours.
            'message_back_in_stock', 'message_back_in_stock_most', 'message_price_drop', 'message_price_drop_most', 'message_order_shipped',
            'message_order_shipped_most', 'message_order_delivered', 'message_order_delivered_most', 'message_order_cancelled', 'message_order_cancelled_most',
            'message_order_refunded', 'message_order_refunded_most', 'message_review_invitation', 'message_review_invitation_most', 'message_to_a_group',
            'message_to_a_group_most', 'message_price_drop_share', 'message_review_invitation_after_days', 'message_channels', 'message_offers_most',
            'message_offers_earliest', 'message_offers_latest',
        ],
        'goods_sent_back' => [
            // How an order is called off and goods are sent back. What the shop promises about it is a legal text and stands elsewhere.
            'money_of_a_cancelled_order', 'coupon_comes_back_when_an_order_is_cancelled', 'sent_back_by_the_piece', 'sent_back_reasons_from_a_list',
            'sent_back_reasons', 'sent_back_for_another_one', 'second_look_days', 'guests_may_call_off_and_send_back',
        ],
    ];

    /** @var list<string> */
    private const PUBLIC_MEMBERS_OF_THE_REGISTRY = ['GROUPS', 'definition', 'definitions', 'has', 'keysIn'];

    /** @var list<string> */
    private const PUBLIC_MEMBERS_OF_THE_READER = ['__construct', 'all', 'changesIn', 'float', 'get', 'int', 'isSet', 'rules', 'save', 'shownIn'];

    /** @var list<string> the types of legal document that a storefront is asked for or may be asked for; the documents it must publish are added from its configuration */
    private const LEGAL_DOCUMENT_TYPES = ['terms', 'privacy', 'refund', 'return', 'cancellation', 'shipping', 'cookies'];

    /** @return array<string, list<string>> */
    private function policiesByGroup(): array
    {
        return array_map(static fn (array $group): array => array_keys($group['policies']), PolicyRegistry::GROUPS);
    }

    /**
     * @param array<string, list<string>> $expected
     * @param array<string, list<string>> $actual
     * @return list<string> what changed, in words
     */
    private function driftFrom(array $expected, array $actual): array
    {
        $drift = [];

        foreach (array_diff_key($actual, $expected) as $group => $policies) {
            $drift[] = "group '{$group}' was added, with " . implode(', ', $policies);
        }
        foreach (array_diff_key($expected, $actual) as $group => $policies) {
            $drift[] = "group '{$group}' was removed, with " . implode(', ', $policies);
        }
        foreach (array_intersect_key($expected, $actual) as $group => $policies) {
            foreach (array_diff($actual[$group], $policies) as $policy) {
                $drift[] = "policy '{$policy}' was added to group '{$group}'";
            }
            foreach (array_diff($policies, $actual[$group]) as $policy) {
                $drift[] = "policy '{$policy}' was removed from group '{$group}'";
            }
        }

        return $drift;
    }

    /** @return list<string> the constants and the public methods of a class, sorted */
    private function publicMembersOf(string $class): array
    {
        $reflection = new ReflectionClass($class);
        $members = array_merge(
            array_keys($reflection->getConstants(ReflectionClassConstant::IS_PUBLIC)),
            array_map(static fn (ReflectionMethod $method): string => $method->getName(), $reflection->getMethods(ReflectionMethod::IS_PUBLIC)),
        );
        sort($members);

        return $members;
    }

    /** @return list<string> the legal document types the names of the registry are checked against */
    private function legalDocumentTypes(): array
    {
        return array_values(array_unique(array_merge(self::LEGAL_DOCUMENT_TYPES, $this->legalDocumentTypesInTheCode())));
    }

    /**
     * @param array<string, array{policies: array<string, mixed>}> $groups
     * @param list<string> $types
     * @return array<string, list<string>> each name of a group ('group:x') or of a policy ('policy:x') that equals or contains a type as a whole word, with the types it names
     */
    private function namesForLegalDocumentTypes(array $groups, array $types): array
    {
        return $this->legalDocumentTypesNamedIn(names: $this->namesOfTheRegistry(groups: $groups), types: $types);
    }

    /**
     * @param array<string, array{policies: array<string, mixed>}> $groups
     * @param list<string> $names
     * @return list<string> the policies that are called one of the names
     */
    private function policiesCalled(array $groups, array $names): array
    {
        $policies = array_merge(...array_map(static fn (array $group): array => array_keys($group['policies']), array_values($groups)));

        return array_values(array_intersect($policies, $names));
    }

    public function test_the_groups_and_the_policies_of_the_registry_are_the_ones_written_here(): void
    {
        $this->assertSame([], $this->driftFrom(expected: self::EXPECTED_POLICIES, actual: $this->policiesByGroup()), self::UPDATE_THE_LIST);
    }

    public function test_no_policy_is_declared_in_two_groups(): void
    {
        $declared = array_merge(...array_values($this->policiesByGroup()));
        $declaredTwice = array_keys(array_filter(array_count_values($declared), static fn (int $times): bool => $times > 1));

        $this->assertSame([], $declaredTwice, 'a policy declared in two groups is kept once by definitions() and the other is lost');
        $this->assertCount(count($declared), PolicyRegistry::definitions());
    }

    public function test_the_registry_and_its_reader_offer_the_members_written_here(): void
    {
        $expectedOfTheRegistry = self::PUBLIC_MEMBERS_OF_THE_REGISTRY;
        $expectedOfTheReader = self::PUBLIC_MEMBERS_OF_THE_READER;
        sort($expectedOfTheRegistry);
        sort($expectedOfTheReader);

        $this->assertSame($expectedOfTheRegistry, $this->publicMembersOf(class: PolicyRegistry::class), self::UPDATE_THE_LIST);
        $this->assertSame($expectedOfTheReader, $this->publicMembersOf(class: Policy::class), self::UPDATE_THE_LIST);
    }

    public function test_the_check_of_the_registry_sees_a_policy_that_was_added_renamed_moved_or_removed(): void
    {
        $expected = ['alpha' => ['one', 'two'], 'beta' => ['three']];

        $this->assertSame([], $this->driftFrom(expected: $expected, actual: $expected));
        $this->assertSame(["policy 'four' was added to group 'beta'"], $this->driftFrom(expected: $expected, actual: ['alpha' => ['one', 'two'], 'beta' => ['three', 'four']]));
        $this->assertSame(["policy 'two' was removed from group 'alpha'", "policy 'two' was added to group 'beta'"], $this->driftFrom(expected: $expected, actual: ['alpha' => ['one'], 'beta' => ['three', 'two']]));
        $this->assertSame(["policy 'uno' was added to group 'alpha'", "policy 'one' was removed from group 'alpha'"], $this->driftFrom(expected: $expected, actual: ['alpha' => ['uno', 'two'], 'beta' => ['three']]));
        $this->assertSame(["group 'gamma' was added, with five"], $this->driftFrom(expected: $expected, actual: $expected + ['gamma' => ['five']]));
        $this->assertSame(["group 'beta' was removed, with three"], $this->driftFrom(expected: $expected, actual: ['alpha' => ['one', 'two']]));
    }

    public function test_a_type_that_only_the_configuration_of_the_legal_texts_names_is_checked_too(): void
    {
        config(['gcc.storefronts.legal.required_documents' => ['terms', 'consumer_rights']]);

        $this->assertContains('consumer_rights', $this->legalDocumentTypes());
        $this->assertSame(
            ['policy:consumer_rights_days' => ['consumer_rights']],
            $this->namesForLegalDocumentTypes(groups: ['legal' => ['policies' => ['consumer_rights_days' => []]]], types: $this->legalDocumentTypes()),
        );
    }

    public function test_no_group_or_policy_of_the_registry_is_named_for_a_legal_document_type_but_the_operating_thresholds_listed_here(): void
    {
        $found = $this->namesForLegalDocumentTypes(groups: PolicyRegistry::GROUPS, types: $this->legalDocumentTypes());
        $listed = array_keys($this->operatingRuleNamesThatHoldALegalDocumentType());

        $unlisted = array_diff_key($found, array_flip($listed));
        $this->assertSame(
            [],
            $unlisted,
            'A group or a policy of the registry is named for a legal document type. Operating rules and legal texts are different things (I2-06): name the rule for what it does. Found: '
                . implode('; ', array_map(static fn (array $types, string $name): string => "{$name} (" . implode(', ', $types) . ')', $unlisted, array_keys($unlisted))),
        );
        $this->assertSame(
            [],
            array_values(array_diff($listed, array_keys($found))),
            'A name on the list of operating thresholds that share a word with a legal document type no longer does: take it off the list in this test.',
        );
    }

    public function test_every_name_on_the_list_of_shared_words_says_why_it_is_not_a_legal_text(): void
    {
        foreach ($this->operatingRuleNamesThatHoldALegalDocumentType() as $name => $reason) {
            $this->assertGreaterThan(20, strlen($reason), "{$name} has no reason");
        }
    }

    public function test_no_legal_document_type_is_a_policy_of_the_registry_and_the_reader_does_not_know_it(): void
    {
        $reader = new Policy();

        foreach ($this->legalDocumentTypes() as $type) {
            $this->assertFalse(PolicyRegistry::has(key: $type), "'{$type}' is a legal document type and is declared as a policy");
            $this->assertNull(PolicyRegistry::definition(key: $type));
            $this->assertThrows(fn () => $reader->get(key: $type), InvalidArgumentException::class, "Unknown policy: {$type}");
        }
    }

    public function test_no_policy_takes_the_setting_name_of_a_legal_page(): void
    {
        $this->assertSame([], $this->policiesCalled(groups: PolicyRegistry::GROUPS, names: $this->settingNamesOfTheLegalPages()));
        foreach ($this->settingNamesOfTheLegalPages() as $name) {
            $this->assertFalse(PolicyRegistry::has(key: $name), "'{$name}' is the setting name of a legal page and is declared as a policy: saving the policy would write over the page");
        }
    }

    #[DataProvider('registriesThatBlurTheOperatingRulesAndTheLegalTexts')]
    public function test_the_check_names_a_group_or_a_policy_that_is_named_for_a_legal_document_type(array $groups, array $types, array $expectedNames): void
    {
        $this->assertSame($expectedNames, $this->namesForLegalDocumentTypes(groups: $groups, types: $types));
    }

    public static function registriesThatBlurTheOperatingRulesAndTheLegalTexts(): array
    {
        $types = ['terms', 'privacy', 'refund', 'return', 'cancellation', 'shipping', 'cookies'];

        return [
            'a policy called terms' => [['legal' => ['policies' => ['terms' => []]]], $types, ['policy:terms' => ['terms']]],
            'a policy called privacy_policy' => [['legal' => ['policies' => ['privacy_policy' => []]]], $types, ['policy:privacy_policy' => ['privacy']]],
            'a policy for the refund window' => [['finance' => ['policies' => ['refund_window_days' => []]]], $types, ['policy:refund_window_days' => ['refund']]],
            'a group called cookies' => [['cookies' => ['policies' => ['retention_days' => []]]], $types, ['group:cookies' => ['cookies']]],
            'a policy that ends in a type' => [['ops' => ['policies' => ['courier_shipping' => []]]], $types, ['policy:courier_shipping' => ['shipping']]],
            'a policy written in camel case' => [['ops' => ['policies' => ['returnWindow' => []]]], $types, ['policy:returnWindow' => ['return']]],
            'a policy written with hyphens' => [['ops' => ['policies' => ['cancellation-policy' => []]]], $types, ['policy:cancellation-policy' => ['cancellation']]],
            'a policy that names two types' => [['ops' => ['policies' => ['terms_and_privacy_mode' => []]]], $types, ['policy:terms_and_privacy_mode' => ['terms', 'privacy']]],
            'a type of several words' => [['ops' => ['policies' => ['terms_of_service_version' => []]]], ['terms_of_service'], ['policy:terms_of_service_version' => ['terms_of_service']]],
            'a plural of a type' => [['ops' => ['policies' => ['returns_policy' => [], 'refunds_window' => []]]], $types, ['policy:refunds_window' => ['refund'], 'policy:returns_policy' => ['return']]],
            'a singular of a type that is a plural' => [['ops' => ['policies' => ['cookie_text' => [], 'term_days' => []]]], $types, ['policy:cookie_text' => ['cookies'], 'policy:term_days' => ['terms']]],
            'a plural of a type of several words' => [['ops' => ['policies' => ['terms_of_services_version' => []]]], ['terms_of_service'], ['policy:terms_of_services_version' => ['terms_of_service']]],
            'a group and its policy' => [['shipping' => ['policies' => ['shipping_label_size' => []]]], $types, ['group:shipping' => ['shipping'], 'policy:shipping_label_size' => ['shipping']]],
        ];
    }

    #[DataProvider('registriesThatKeepThemApart')]
    public function test_the_check_leaves_a_name_alone_when_it_does_not_contain_a_type_as_a_whole_word(array $groups, array $types): void
    {
        $this->assertSame([], $this->namesForLegalDocumentTypes(groups: $groups, types: $types));
    }

    public static function registriesThatKeepThemApart(): array
    {
        $types = ['terms', 'privacy', 'refund', 'return', 'cancellation', 'shipping', 'cookies'];

        return [
            'operating rules' => [['operations' => ['policies' => ['ops_stuck_order_hours' => [], 'stock_cover_low_days' => []]]], $types],
            'a word that only starts with a type' => [['ops' => ['policies' => ['returnable_items' => [], 'refunded_total' => []]]], $types],
            'a word that only holds a type' => [['ops' => ['policies' => ['terminal_id' => [], 'shippingless' => []]]], $types],
            'a type of several words needs all of them' => [['ops' => ['policies' => ['terms_version' => []]]], ['terms_of_service']],
        ];
    }

    public function test_the_check_sees_a_type_that_is_a_policy_and_a_policy_that_takes_the_setting_name_of_a_legal_page(): void
    {
        $registry = ['legal' => ['policies' => ['terms' => [], 'privacy_policy' => [], 'ops_stuck_order_hours' => []]]];

        $this->assertSame(['terms'], $this->policiesCalled(groups: $registry, names: ['terms', 'privacy', 'refund']));
        $this->assertSame(['privacy_policy'], $this->policiesCalled(groups: $registry, names: $this->settingNamesOfTheLegalPages()));
        $this->assertSame([], $this->policiesCalled(groups: ['ops' => ['policies' => ['ops_stuck_order_hours' => []]]], names: $this->settingNamesOfTheLegalPages()));
    }
}
