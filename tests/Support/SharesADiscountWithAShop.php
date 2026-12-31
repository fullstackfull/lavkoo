<?php

namespace Tests\Support;

use App\Models\Coupon;
use App\Models\DiscountAgreement;
use App\Models\User;
use App\Services\DiscountShares\DecidedBy;
use App\Services\DiscountShares\DiscountAgreements;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\Refund\TheCommissionOfARefund;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A shop whose goods the platform sells with a coupon or in a set, through the real checkout, with who pays for it recorded.
 *
 * On top of FollowsASaleThroughTheSellersAccounts, for a test case that extends ApiAddressTestCase.
 */
trait SharesADiscountWithAShop
{
    use BuildsStorefrontCouponWorld;
    use BuildsTheSettlementTables;
    use BuildsThemeWorld;
    use FollowsASaleThroughTheSellersAccounts;
    use SellsASetOfProducts;

    protected const SHARES_MIGRATION = 'migrations/2027_03_25_100000_say_who_pays_for_a_discount.php';

    protected function buildTheWorldOfSharedDiscounts(string $commissionPercentage = '7.5'): void
    {
        $this->buildTheWorldOfASellersSale($commissionPercentage);
        $this->createTheLedgerOfTheCustomersWallet();
        foreach (array_diff(['category_id', 'sub_category_id', 'sub_sub_category_id'], Schema::getColumnListing('products')) as $level) {
            Schema::table('products', static fn (Blueprint $table) => $table->string($level)->nullable());
        }
        $this->openAWebsiteTheme();
        $this->createTheSettlementTables();
        $this->runCouponCountryMigration();
        foreach ([
            'migrations/2027_03_02_101600_add_commission_given_back_to_refund_transactions_table.php',
            'migrations/2027_03_02_101500_create_order_item_commission_edits_table.php',
            'migrations/2027_03_24_100000_let_an_order_line_say_what_its_set_took_off.php',
            self::SHARES_MIGRATION,
        ] as $migration) {
            (require database_path($migration))->up();
        }
        CouponCountry::flush();
        StorefrontCatalog::flush();
        config([TheCommissionOfARefund::SETTING => true]);
    }

    protected const ANOTHER_SELLER = 2;

    /** A second shop with a wallet of its own, so that a set can hold products of several. */
    protected function openAnotherShop(): void
    {
        foreach (['sellers' => 'id', 'shops' => 'seller_id', 'seller_wallets' => 'seller_id'] as $table => $owner) {
            $first = (array) DB::table($table)->where($owner, self::TILL_SELLER)->first();
            $unique = array_intersect_key(['auth_token' => 'another-token', 'slug' => 'another-shop', 'email' => 'another@example.test'], $first);
            DB::table($table)->where($owner, self::ANOTHER_SELLER)->delete();
            DB::table($table)->insert([$owner => self::ANOTHER_SELLER] + $unique + array_diff_key($first, $owner === 'id' ? [] : ['id' => 0]));
        }
    }

    /** A product of a storefront at a price, sold by the platform itself where the seller is null. */
    protected function aProductOf(?int $sellerId, int $like, int $id, float $price): int
    {
        $copy = (array) DB::table('products')->where('id', $like)->first();
        DB::table('products')->updateOrInsert(['id' => $id], [
            'id' => $id, 'slug' => 'of-a-set-' . $id, 'code' => 'SET-' . $id, 'unit_price' => $price, 'discount' => 0, 'discount_type' => 'flat',
            'added_by' => $sellerId === null ? 'admin' : 'seller', 'user_id' => $sellerId ?? 1,
        ] + $copy);

        return $id;
    }

    /**
     * One basket of these products, checked out.
     *
     * @param list<int> $productIds
     * @param float $referral the per cent a referred customer has off
     * @return Collection<int, object> the orders it became, by seller, 0 for the platform's own
     */
    protected function sellTogether(string $country, array $productIds, ?string $coupon = null, int $quantity = 1, float $referral = 0): Collection
    {
        $customer = $this->makeCustomer();
        if ($referral > 0) {
            $this->referTheCustomer($customer, $referral);
        }
        foreach ($productIds as $id) {
            $this->asTheApp(customer: $customer, country: $country)->postJson('/api/v1/cart/add', ['id' => $id, 'quantity' => $quantity])
                ->assertOk()->assertJsonPath('status', 1);
        }
        foreach (DB::table('carts')->where('customer_id', $customer->id)->distinct()->pluck('cart_group_id') as $group) {
            DB::table('cart_shippings')->insert(['cart_group_id' => $group, 'shipping_method_id' => 1, 'shipping_cost' => 25]);
        }
        $this->asTheApp(customer: $customer, country: $country)
            ->getJson('/api/v1/customer/order/place' . ($coupon === null ? '' : '?coupon_code=' . $coupon))->assertOk();

        return DB::table('orders')->where('customer_id', $customer->id)->get()
            ->each(static fn (object $order) => $order->customer = $customer)
            ->keyBy(static fn (object $order): int => $order->seller_is === 'admin' ? 0 : (int) $order->seller_id);
    }

    /** @param array<string, mixed> $attributes */
    protected function aCouponOfThePlatform(string $country, string $bearer, float $discount = 10, ?float $shopShare = null, array $attributes = []): Coupon
    {
        $id = $this->giveCoupon(code: "OFF-{$country}-{$bearer}-" . DB::table('coupons')->count(), country: $country, attributes: $attributes + [
            'coupon_bearer' => $bearer, 'seller_id' => self::TILL_SELLER, 'discount' => $discount, 'min_purchase' => 1,
            'start_date' => '2020-01-01', 'expire_date' => '2099-12-31',
        ] + ($shopShare === null ? [] : ['shop_share_percent' => $shopShare]));

        return Coupon::withoutGlobalScopes()->findOrFail($id);
    }

    /** The customer registered through somebody's link and has this per cent off their first order. */
    protected function referTheCustomer(User $customer, float $percent): void
    {
        if (!Schema::hasColumn('referral_customers', 'customer_discount_amount')) {
            Schema::dropIfExists('referral_customers');
            (require database_path('migrations/2025_06_03_171327_create_referral_customers_table.php'))->up();
        }
        DB::table('referral_customers')->insert([
            'user_id' => $customer->id, 'refer_by' => 1, 'is_used' => 0, 'customer_discount_amount' => $percent, 'customer_discount_amount_type' => 'percentage',
            'customer_discount_validity' => 30, 'customer_discount_validity_type' => 'day', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function theShopSays(string $decision, DiscountTerms $terms, int $sellerId = self::TILL_SELLER): DiscountAgreement
    {
        return app(DiscountAgreements::class)->decide(terms: $terms, sellerId: $sellerId, decision: $decision, by: $this->theOwnerOfTheShop($sellerId));
    }

    protected function theOwnerOfTheShop(int $sellerId = self::TILL_SELLER): DecidedBy
    {
        return new DecidedBy(type: DecidedBy::OWNER, id: $sellerId, name: 'The owner', through: DecidedBy::PANEL);
    }

    /** @return array<string, array{discount: float, platform: float, shop: float}> what the shares in force of an order add up to, by source */
    protected function sharesOf(object $order): array
    {
        return DB::table('order_discount_shares')->where('order_id', $order->id)->whereNull('replaced_at')->orderBy('source')
            ->groupBy('source')->selectRaw('source, SUM(discount) as discount, SUM(platform_amount) as platform, SUM(shop_amount) as shop')->get()
            ->mapWithKeys(static fn (object $row): array => [$row->source => [
                'discount' => round((float) $row->discount, 6), 'platform' => round((float) $row->platform, 6) + 0.0, 'shop' => round((float) $row->shop, 6) + 0.0,
            ]])->all();
    }

    protected function giveBackTheLine(object $order, int $line): void
    {
        $this->asCustomer($order->customer)
            ->postJson('/api/v1/customer/order/refund-store', ['order_details_id' => $line, 'amount' => 1, 'refund_reason' => 'Damaged on arrival'])
            ->assertOk();
        $this->flushHeaders();
        $this->approveTheRefund(DB::table('refund_requests')->where('order_details_id', $line)->sole());
        $this->flushHeaders();
    }

    protected function earned(int $sellerId = self::TILL_SELLER): float
    {
        return round((float) DB::table('seller_wallets')->where('seller_id', $sellerId)->value('total_earning') - 1000, 4) + 0.0;
    }

    protected function onTheLedger(int $sellerId = self::TILL_SELLER): float
    {
        return round((float) DB::table('vendor_ledger_entries')->where('seller_id', $sellerId)->sum(DB::raw('credit - debit')), 4) + 0.0;
    }

    protected function taxStillSoldOf(object $order): float
    {
        return (float) DB::table('order_details')->where('order_id', $order->id)->where('refund_request', '!=', 4)->sum('tax');
    }
}
