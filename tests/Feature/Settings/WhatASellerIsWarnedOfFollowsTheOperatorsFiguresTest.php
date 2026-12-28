<?php

namespace Tests\Feature\Settings;

use App\Models\Seller;
use App\Models\SellerAutomationRule;
use App\Services\Marketplace\BatchService;
use App\Services\Marketplace\SellerAuditTrailService;
use App\Services\Marketplace\SellerOperationsOverview;
use App\Services\Marketplace\SellerPrincipal;
use App\Services\Marketplace\SellerReconciliationService;
use App\Services\Marketplace\SellerScorecardService;
use App\Services\SellerAutomation\AutomationEngine;
use App\Services\SellerCenter\Automation\Opportunities;
use App\Services\SellerCenter\Counts;
use App\Services\SellerCenter\Lists\InventoryList;
use App\Services\SellerCenter\Status;
use App\Services\SellerIntelligence\ControlTowerService;
use App\Services\SellerIntelligence\Producers\FinanceIntegrityProducer;
use App\Services\SellerIntelligence\Producers\InventoryRiskProducer;
use App\Services\SellerIntelligence\Producers\ListingQualityProducer;
use App\Services\SellerIntelligence\Producers\OrderSlaProducer;
use App\Services\SellerIntelligence\Producers\OrderStuckProducer;
use App\Services\SellerIntelligence\Producers\PricingRiskProducer;
use App\Services\SellerIntelligence\Producers\ReturnsRiskProducer;
use App\Services\SellerIntelligence\Producers\ShippingExceptionProducer;
use App\Services\SellerIntelligence\Producers\StaleInventoryProducer;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** The same shop, looked at twice: what its seller is warned of changes with the figure the operator saved, and with nothing else. */
class WhatASellerIsWarnedOfFollowsTheOperatorsFiguresTest extends TestCase
{
    use SetsAnOperatingRule;

    private const SELLER = 5;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 12:00:00');
        $this->plainTable(name: 'currencies', columns: 'id name symbol code exchange_rate status');
        $this->plainTable(name: 'orders', columns: 'id seller_is seller_id customer_id order_status order_amount currency_code currency_rate storefront_country order_type created_at updated_at');
        $this->plainTable(name: 'order_details', columns: 'id order_id product_id seller_id qty price discount tax tax_model included_tax delivery_status refund_request currency_code currency_rate created_at updated_at');
        $this->plainTable(name: 'products', columns: 'id name added_by user_id product_type status request_status current_stock unit_price purchase_price images thumbnail details brand_id category_id unit meta_title meta_description storefront_country created_at updated_at');
        $this->plainTable(name: 'translations', columns: 'id translationable_type translationable_id locale key value');
        $this->plainTable(name: 'reviews', columns: 'id product_id customer_id delivery_man_id status rating storefront_country created_at updated_at');
        $this->plainTable(name: 'sellers', columns: 'id f_name l_name status stock_limit deleted_at');
        DB::table('sellers')->insert(['id' => self::SELLER, 'status' => 'approved', 'stock_limit' => 100]);
        DB::table('currencies')->insert(['id' => 1, 'name' => 'Riyal', 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1, 'status' => 1]);
        $this->operatingRule(key: 'system_default_currency', value: 1);
    }

    #[DataProvider('warnings')]
    public function test_a_warning_is_given_at_the_figure_of_the_operator(string $rule, int|float $quiet, int|float $warned, string $situation, callable $asked): void
    {
        $this->{$situation}();

        $this->operatingRule(key: $rule, value: $quiet);
        $this->assertSame(0, $asked(), "{$rule} = {$quiet}");
        $this->operatingRule(key: $rule, value: $warned);
        $this->assertSame(1, $asked(), "{$rule} = {$warned}");
    }

    public static function warnings(): array
    {
        $by = static fn (string $producer): callable => static fn (): int => count(iterator_to_array(app($producer)->produce(self::SELLER), false));

        return [
            'an order that does not move' => ['ops_stuck_order_hours', 50, 40, 'anOrderPlacedTwoDaysAgo', $by(OrderStuckProducer::class)],
            'an order given up as stuck' => ['ops_stuck_stop_after_days', 9, 11, 'anOrderPlacedTenDaysAgo', $by(OrderStuckProducer::class)],
            'an order whose time is running out' => ['ops_sla_urgent_fraction', 0.4, 0.6, 'anOrderWithHalfItsTimeLeft', $by(OrderSlaProducer::class)],
            'a refund nobody answered' => ['ops_returns_response_hours', 30, 20, 'aRefundAskedForADayAgo', $by(ReturnsRiskProducer::class)],
            'a return nobody finished' => ['ops_returns_processing_hours', 30, 20, 'aReturnAuthorisedADayAgo', $by(ReturnsRiskProducer::class)],
            'a delivery without its earning' => ['ops_finance_grace_hours', 30, 20, 'aLineDeliveredADayAgo', $by(FinanceIntegrityProducer::class)],
            'a batch about to expire' => ['ops_batch_expiry_days', 19, 21, 'aBatchThatExpiresInTwentyDays', static fn (): int => app(BatchService::class)->expiringSoon()->count()],
            'a parcel the courier is silent about' => ['shipping_silent_hours', 50, 40, 'aParcelSilentForTwoDays', $by(ShippingExceptionProducer::class)],
            'a silent parcel given up' => ['shipping_stop_after_days', 1, 3, 'aParcelThatIsSilentForLongEnough', $by(ShippingExceptionProducer::class)],
            'a price that jumped' => ['catalog_price_swing_ratio', 0.31, 0.29, 'aPriceThatRoseByThirtyPercentADayAgo', $by(PricingRiskProducer::class)],
            'a price that jumped a while ago' => ['catalog_price_swing_hours', 20, 30, 'aPriceThatRoseByHalfADayAgo', $by(PricingRiskProducer::class)],
            'a poor listing' => ['catalog_quality_bar', 0, 90, 'aPoorListing', $by(ListingQualityProducer::class)],
            'stock that runs out in days' => ['stock_cover_raise_days', 9, 11, 'tenDaysOfStock', $by(InventoryRiskProducer::class)],
            'stock measured over a longer time' => ['stock_velocity_days', 1, 14, 'tenDaysOfStock', static fn (): int => count(app(InventoryList::class)->velocityFor(self::SELLER, [1]))],
            'fast sellers at risk' => ['stock_cover_opportunity_days', 9, 11, 'tenDaysOfStock', static fn (): int => (int) (collect(app(Opportunities::class)->for(self::SELLER))->firstWhere('key', 'fast_sellers_at_stock_risk')['count'] ?? 0)],
            'stock nobody bought' => ['stock_stale_days', 20, 10, 'aProductLastSoldFifteenDaysAgo', $by(StaleInventoryProducer::class)],
            'stock too small to speak of' => ['stock_stale_minimum_units', 51, 50, 'aProductLastSoldLongAgo', $by(StaleInventoryProducer::class)],
            'a document about to expire' => ['compliance_expiry_notice_days', 19, 21, 'aDocumentThatExpiresInTwentyDays', static fn (): int => self::badge('compliance_action')],
        ];
    }

    #[DataProvider('bandsOfStanding')]
    public function test_a_seller_stands_where_the_operator_drew_the_line(string $rule, int|float $tolerant, int|float $strict, array $figures, string $otherwise, string $then): void
    {
        $figures += ['orders_total' => 100, 'review_count' => 10, 'moderation_strikes' => 0, 'cancellation_rate' => 0, 'return_rate' => 0, 'refund_rate' => 0, 'avg_rating' => 5];

        $this->operatingRule(key: $rule, value: $tolerant);
        $this->assertSame($otherwise, app(SellerScorecardService::class)->deriveTier($figures));
        $this->operatingRule(key: $rule, value: $strict);
        $this->assertSame($then, app(SellerScorecardService::class)->deriveTier($figures));
    }

    public static function bandsOfStanding(): array
    {
        $risk = SellerScorecardService::TIER_AT_RISK;
        $watch = SellerScorecardService::TIER_WATCH;
        $good = SellerScorecardService::TIER_GOOD;

        return [
            'cancellations, at risk' => ['health_at_risk_cancellation_rate', 0.30, 0.18, ['cancellation_rate' => 0.2], $watch, $risk],
            'returns, at risk' => ['health_at_risk_return_rate', 0.30, 0.18, ['return_rate' => 0.2], $watch, $risk],
            'refunds, at risk' => ['health_at_risk_refund_rate', 0.30, 0.18, ['refund_rate' => 0.2], $watch, $risk],
            'rating, at risk' => ['health_at_risk_rating', 3.0, 3.9, ['avg_rating' => 3.5], $watch, $risk],
            'strikes, at risk' => ['health_at_risk_strikes', 3, 2, ['moderation_strikes' => 2], $watch, $risk],
            'cancellations, on watch' => ['health_watch_cancellation_rate', 0.09, 0.07, ['cancellation_rate' => 0.08], $good, $watch],
            'returns, on watch' => ['health_watch_return_rate', 0.09, 0.07, ['return_rate' => 0.08], $good, $watch],
            'refunds, on watch' => ['health_watch_refund_rate', 0.09, 0.07, ['refund_rate' => 0.08], $good, $watch],
            'rating, on watch' => ['health_watch_rating', 4.0, 4.4, ['avg_rating' => 4.2], $good, $watch],
            'strikes, on watch' => ['health_watch_strikes', 2, 1, ['moderation_strikes' => 1], $good, $watch],
        ];
    }

    public function test_a_countdown_turns_colour_at_the_minutes_of_the_operator(): void
    {
        $inAnHour = now()->addMinutes(60);

        foreach ([[30, 45, 'on_time'], [30, 90, 'soon'], [70, 90, 'closing']] as [$closing, $soon, $state]) {
            $this->operatingRule(key: 'ops_sla_closing_minutes', value: $closing);
            $this->operatingRule(key: 'ops_sla_soon_minutes', value: $soon);
            $this->assertSame($state, Status::sla(dueAt: $inAnHour, now: now())['state'], "{$closing} and {$soon}");
        }
    }

    public function test_the_days_of_cover_that_are_low_and_critical_are_the_operators(): void
    {
        foreach ([[1, 3, Status::GOOD], [1, 6, Status::HIGH], [6, 6, Status::CRITICAL]] as [$critical, $low, $tone]) {
            $this->operatingRule(key: 'stock_cover_critical_days', value: $critical);
            $this->operatingRule(key: 'stock_cover_low_days', value: $low);
            $this->assertSame($tone, app(InventoryList::class)->stateFor(available: 100, coverage: 5.0, threshold: 1)['tone'], "{$critical} and {$low}");
        }
    }

    public function test_a_reconciliation_looks_back_as_many_days_as_the_operator_says(): void
    {
        $this->plainTable(name: 'vendor_ledger_entries', columns: 'id seller_is seller_id entry_type status credit debit currency reference_type reference_id available_at created_at updated_at');
        $this->plainTable(name: 'order_transactions', columns: 'id seller_id seller_is order_id order_amount seller_amount admin_commission tax delivery_charge status currency_code created_at updated_at');
        $this->aLine(daysAgo: 20);

        $this->operatingRule(key: 'reconciliation_lookback_days', value: 10);
        $short = app(SellerReconciliationService::class)->forSeller(self::SELLER);
        $this->operatingRule(key: 'reconciliation_lookback_days', value: 30);
        $long = app(SellerReconciliationService::class)->forSeller(self::SELLER);

        $this->assertSame(['2026-06-05', 0], [$short['from'], $short['delivered']['lines']]);
        $this->assertSame(['2026-05-16', 1], [$long['from'], $long['delivered']['lines']]);
    }

    #[DataProvider('ceilings')]
    public function test_a_list_ends_at_the_figure_of_the_operator(string $rule, int $figure, string $rows, callable $asked): void
    {
        $this->{$rows}($figure + 5);

        $this->operatingRule(key: $rule, value: $figure);
        $this->assertSame($figure, $asked());
        $this->operatingRule(key: $rule, value: $figure + 3);
        $this->assertSame($figure + 3, $asked());
    }

    public static function ceilings(): array
    {
        return [
            'the sellers of the operators own roll-up' => ['limit_admin_seller_rollup', 20, 'sellersWithAnIssue', static fn (): int => count(app(SellerOperationsOverview::class)->attentionBySeller())],
            'the issues of the control tower' => ['limit_control_tower_rows', 50, 'issuesOfOneSeller', static fn (): int => array_sum(array_column(app(ControlTowerService::class)->health(self::SELLER), 'open'))],
            'the trail of a shop' => ['limit_audit_rows', 20, 'linesOfTheTrail', static fn (): int => count(app(SellerAuditTrailService::class)->recent(sellerId: self::SELLER, limit: 5000)['entries'])],
            'the rules of one sweep' => ['limit_automation_sweep', 10, 'rulesThatAreDue', static fn (): int => count(app(AutomationEngine::class)->runDue())],
        ];
    }

    private static function badge(string $key): int
    {
        $principal = SellerPrincipal::owner(seller: (new Seller())->forceFill(['id' => self::SELLER]));

        return (int) (app(Counts::class)->for($principal)[$key] ?? 0);
    }

    private function anOrder(int $hoursAgo): void
    {
        DB::table('orders')->insert(['id' => 1, 'seller_is' => 'seller', 'seller_id' => self::SELLER, 'order_status' => 'confirmed', 'order_amount' => 10, 'storefront_country' => 'SA', 'created_at' => now()->subHours($hoursAgo)]);
    }

    private function anOrderPlacedTwoDaysAgo(): void
    {
        $this->anOrder(hoursAgo: 48);
    }

    private function anOrderPlacedTenDaysAgo(): void
    {
        $this->anOrder(hoursAgo: 240);
    }

    private function anOrderWithHalfItsTimeLeft(): void
    {
        $this->operatingRule(key: 'sla_processing_hours', value: 48);
        $this->anOrder(hoursAgo: 24);
    }

    private function aRefundAskedForADayAgo(): void
    {
        $this->anOrder(hoursAgo: 24);
        $this->plainTable(name: 'refund_requests', columns: 'id order_id status amount created_at');
        DB::table('refund_requests')->insert(['order_id' => 1, 'status' => 'pending', 'amount' => 10, 'created_at' => now()->subHours(24)]);
    }

    private function aReturnAuthorisedADayAgo(): void
    {
        $this->plainTable(name: 'return_shipments', columns: 'id reference order_id seller_id qty status created_at updated_at');
        DB::table('return_shipments')->insert(['reference' => 'R1', 'order_id' => 1, 'seller_id' => self::SELLER, 'qty' => 1, 'status' => 'authorized', 'created_at' => now()->subHours(24)]);
    }

    private function aLine(int $daysAgo, int $qty = 1): void
    {
        DB::table('orders')->insertOrIgnore(['id' => 1, 'seller_is' => 'seller', 'seller_id' => self::SELLER, 'order_status' => 'delivered', 'order_amount' => 10, 'storefront_country' => 'SA', 'created_at' => now()->subDays($daysAgo)]);
        DB::table('order_details')->insert(['order_id' => 1, 'product_id' => 1, 'seller_id' => self::SELLER, 'qty' => $qty, 'price' => 10, 'discount' => 0, 'tax' => 0, 'delivery_status' => 'delivered', 'refund_request' => 0, 'created_at' => now()->subDays($daysAgo), 'updated_at' => now()->subDays($daysAgo)]);
    }

    private function aLineDeliveredADayAgo(): void
    {
        $this->plainTable(name: 'vendor_ledger_entries', columns: 'id seller_is seller_id entry_type status credit debit reference_type reference_id created_at');
        $this->aLine(daysAgo: 1);
    }

    private function aBatchThatExpiresInTwentyDays(): void
    {
        $this->plainTable(name: 'product_batches', columns: 'id product_id seller_id batch_number expiry_date quantity status created_at updated_at');
        DB::table('product_batches')->insert(['product_id' => 1, 'batch_number' => 'B1', 'expiry_date' => now()->addDays(20)->toDateString(), 'quantity' => 3, 'status' => 'active']);
    }

    private function aParcelSilentForTwoDays(): void
    {
        $this->anOrder(hoursAgo: 48);
        $this->plainTable(name: 'delivery_syria_parcels', columns: 'id order_id tracking_number courier_status status_updated_at created_at');
        DB::table('delivery_syria_parcels')->insert(['order_id' => 1, 'tracking_number' => 'T1', 'created_at' => now()->subHours(48)]);
    }

    private function aParcelThatIsSilentForLongEnough(): void
    {
        $this->operatingRule(key: 'shipping_silent_hours', value: 40);
        $this->aParcelSilentForTwoDays();
    }

    private function aPriceThatRose(float $to): void
    {
        $this->plainTable(name: 'product_price_changes', columns: 'id product_id seller_id previous_price new_price source created_at');
        DB::table('product_price_changes')->insert(['product_id' => 1, 'seller_id' => self::SELLER, 'previous_price' => 10, 'new_price' => $to, 'source' => 'seller', 'created_at' => now()->subHours(24)]);
    }

    private function aPriceThatRoseByThirtyPercentADayAgo(): void
    {
        $this->aPriceThatRose(to: 13);
    }

    private function aPriceThatRoseByHalfADayAgo(): void
    {
        $this->aPriceThatRose(to: 15);
    }

    private function aProduct(int $stock): void
    {
        DB::table('products')->insert(['id' => 1, 'name' => 'Oil', 'added_by' => 'seller', 'user_id' => self::SELLER, 'product_type' => 'physical', 'status' => 1, 'request_status' => 1, 'current_stock' => $stock, 'unit_price' => 10, 'purchase_price' => 5, 'storefront_country' => 'SA']);
    }

    private function aPoorListing(): void
    {
        $this->aProduct(stock: 5);
    }

    /** Fourteen sold over fourteen days, the last of them a day ago or longer: one a day, and ten are left. */
    private function tenDaysOfStock(): void
    {
        $this->aProduct(stock: 10);
        $this->aLine(daysAgo: 2, qty: 14);
    }

    private function aProductLastSoldFifteenDaysAgo(): void
    {
        $this->aProduct(stock: 50);
        $this->aLine(daysAgo: 15);
    }

    private function aProductLastSoldLongAgo(): void
    {
        $this->aProduct(stock: 50);
        $this->aLine(daysAgo: 400);
    }

    private function aDocumentThatExpiresInTwentyDays(): void
    {
        $this->plainTable(name: 'seller_verification_documents', columns: 'id seller_id status expires_at');
        DB::table('seller_verification_documents')->insert(['seller_id' => self::SELLER, 'status' => 'approved', 'expires_at' => now()->addDays(20)]);
    }

    private function issues(array $sellers): void
    {
        $this->plainTable(name: 'seller_insights', columns: 'id seller_id type category severity status title body entity_type entity_id impact_score affected_count metadata fingerprint expires_at due_at dismissed_at resolved_at first_detected_at last_detected_at created_at updated_at');
        foreach ($sellers as $number => $seller) {
            DB::table('seller_insights')->insert(['seller_id' => $seller, 'type' => 'ORDER_STUCK', 'category' => 'orders', 'severity' => 'high', 'status' => 'open', 'title' => 'x', 'affected_count' => 1, 'impact_score' => $number, 'created_at' => now()]);
        }
    }

    private function sellersWithAnIssue(int $howMany): void
    {
        $this->issues(sellers: range(1, $howMany));
    }

    private function issuesOfOneSeller(int $howMany): void
    {
        $this->issues(sellers: array_fill(0, $howMany, self::SELLER));
    }

    private function linesOfTheTrail(int $howMany): void
    {
        $this->plainTable(name: 'audit_logs', columns: 'id actor_type actor_id actor_name action subject_type subject_id before after context ip_address user_agent created_at updated_at');
        DB::table('audit_logs')->insert(array_fill(0, $howMany, ['action' => 'seller.bank_details_changed', 'actor_type' => 'seller', 'actor_id' => self::SELLER, 'created_at' => now()]));
    }

    private function rulesThatAreDue(int $howMany): void
    {
        $this->plainTable(name: 'seller_automation_rules', columns: 'id seller_id created_by_staff_id created_by_api_key_id name trigger action trigger_settings action_settings scope status max_actions_per_run cooldown_minutes run_count applied_count consecutive_failures last_run_at last_fired_at suspended_at suspension_reason suspended_by created_at updated_at');
        $this->plainTable(name: 'seller_automation_runs', columns: 'id rule_id seller_id outcome matched_count applied_count skipped_count failed_count dry_run message started_at finished_at created_at updated_at');
        DB::table('seller_automation_rules')->insert(array_fill(0, 2 * $howMany, ['seller_id' => self::SELLER, 'name' => 'x', 'trigger' => 'none', 'action' => 'none', 'status' => SellerAutomationRule::STATUS_ACTIVE, 'cooldown_minutes' => 0, 'run_count' => 0, 'consecutive_failures' => 0, 'applied_count' => 0]));
    }
}
