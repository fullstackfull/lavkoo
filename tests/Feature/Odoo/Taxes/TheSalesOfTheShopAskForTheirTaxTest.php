<?php

namespace Tests\Feature\Odoo\Taxes;

use App\Enums\Odoo\TaxTreatment;
use App\Models\ExternalOrderLine;
use App\Models\ExternalOrderMapping;
use App\Models\OdooTaxAnswer;
use App\Models\OdooTaxDecision;
use App\Models\OdooTaxGoodsClass;
use App\Models\OdooTaxPartyRegistration;
use App\Models\OdooTaxSellingCompany;
use App\Models\Order;
use App\Services\Odoo\Taxes\Sources\OrderTaxes;
use App\Services\Odoo\Taxes\TaxPolicies;
use App\Services\Odoo\Taxes\Who\TaxAnswers;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\BuildsTaxFiles;

/** From the rows of an order, a sale of a marketplace and a refund to their decisions. */
class TheSalesOfTheShopAskForTheirTaxTest extends ApiAddressTestCase
{
    use BuildsSalesChannelSchema;
    use BuildsTaxFiles;

    private const ORDER = 801;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createOrderPipelineTables();
        $this->runSalesChannelMigrations();
        foreach (['legal_entities', 'refund_requests'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('refund_requests', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_details_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->string('status');
            $table->decimal('amount', 40, 20)->default(0);
            $table->longText('refund_reason');
            $table->timestamps();
        });
        (require database_path('migrations/2026_11_27_100000_create_legal_entities_table.php'))->up();
        foreach (['orders', 'sales_channel_accounts'] as $table) {
            if (!Schema::hasColumn($table, 'legal_entity_id')) {
                Schema::table($table, static fn (Blueprint $on) => $on->unsignedBigInteger('legal_entity_id')->nullable());
            }
        }
        // 2023_04_30_165642 gives a product its category.
        if (!Schema::hasColumn('products', 'category_id')) {
            Schema::table('products', static fn (Blueprint $on) => $on->string('category_id')->nullable());
        }
        $this->buildTaxTables();
        $this->turnLegalEntitiesOn();

        $this->assertSame(self::COMPANY, $this->registerEntity('AE')->id);
        $this->registeredFor(['country' => 'AE', 'begins_on' => '2020-01-01']);
        $this->taxRule(['country' => 'AE', 'begins_on' => '2020-01-01']);
        $this->taxRule(['country' => 'AE', 'begins_on' => '2020-01-01', 'conditions' => ['to' => ['abroad']], 'treatment' => 'zero_rated', 'method' => 'none', 'rate' => null]);
        $this->ownerSaysOurCompanySellsAndPays('AE');
        $this->order();
    }

    public function test_off_leaves_no_row_and_the_order_as_it_was(): void
    {
        $before = DB::table('orders')->get()->toJson() . DB::table('order_details')->get()->toJson();

        $this->artisan('odoo:taxes:decide')->assertSuccessful();

        $this->assertSame(0, OdooTaxDecision::query()->count());
        $this->assertSame($before, DB::table('orders')->get()->toJson() . DB::table('order_details')->get()->toJson());
    }

    public function test_an_order_with_a_coupon_and_a_paid_way_is_decided_line_by_line_and_twice_is_once(): void
    {
        $before = DB::table('orders')->get()->toJson() . DB::table('order_details')->get()->toJson();
        $this->companyIsOn();
        $this->artisan('odoo:taxes:decide')->assertSuccessful();
        $this->artisan('odoo:taxes:decide')->assertSuccessful();

        // 220 and 110 share a coupon of 33 as two to one: 198 and 99, which hold 18 and 9. The way costs 11, which holds 1.
        $rows = OdooTaxDecision::query()->orderBy('ref_line')->get()->keyBy('ref_line');
        $this->assertCount(3, $rows);
        $this->assertMoney('18', $rows['11']->tax);
        $this->assertMoney('9', $rows['12']->tax);
        $this->assertMoney('1', $rows[OrderTaxes::SHIPPING_LINE]->tax);
        $this->assertSame('AE', $rows['11']->facts['known']['to']);
        $this->assertSame($before, DB::table('orders')->get()->toJson() . DB::table('order_details')->get()->toJson());
    }

    public function test_the_day_of_the_order_counts_for_a_company_that_has_not_chosen(): void
    {
        $this->taxesAreOn(self::COMPANY);
        config(['gcc.storefronts.countries.AE.timezone' => 'Pacific/Kiritimati']);
        $placedAt = now()->subDay()->setTime(21, 30);
        DB::table('orders')->update(['created_at' => $placedAt]);
        $this->artisan('odoo:taxes:decide');

        $this->assertSame([null], OdooTaxDecision::query()->distinct()->pluck('missing')->all());
        $this->assertSame([$placedAt->addDay()->toDateString()], OdooTaxDecision::query()->get()->map(static fn (OdooTaxDecision $row): string => $row->tax_date->toDateString())->unique()->values()->all());
    }

    public function test_the_day_of_the_tax_is_the_companys_to_choose(): void
    {
        $this->taxesAreOn(self::COMPANY);
        app(TaxPolicies::class)->save(legalEntityId: self::COMPANY, answers: ['day' => TaxPolicies::DELIVERED]);
        $this->artisan('odoo:taxes:decide');
        $this->assertSame(['no_tax_date'], OdooTaxDecision::query()->distinct()->pluck('missing')->all(), 'it has not been delivered');

        // Half past nine in the evening in London is the next day in the Gulf.
        DB::table('order_status_histories')->insert(['order_id' => self::ORDER, 'user_id' => 1, 'user_type' => 'admin', 'status' => 'delivered', 'created_at' => now()->startOfDay(), 'updated_at' => now()]);
        $this->artisan('odoo:taxes:decide');
        $this->assertSame([null], OdooTaxDecision::query()->distinct()->pluck('missing')->all());
    }

    public function test_an_order_sent_abroad_and_one_to_nowhere_known(): void
    {
        $this->companyIsOn();
        $this->order(id: 802, as: ['shipping_address_data' => json_encode(['country' => 'KW'])]);
        $this->order(id: 803, as: ['shipping_address_data' => null]);
        $this->artisan('odoo:taxes:decide');

        $this->assertSame(TaxTreatment::ZeroRated, OdooTaxDecision::query()->where('ref_id', '802')->first()->treatment);
        $this->assertSame('fact_missing:to', OdooTaxDecision::query()->where('ref_id', '803')->first()->missing);
    }

    public function test_goods_of_a_seller_wait_for_a_rule_that_names_them(): void
    {
        $this->companyIsOn();
        DB::table('orders')->update(['seller_is' => 'seller', 'seller_id' => 4]);
        $this->artisan('odoo:taxes:decide');
        $this->assertSame(['collector_unknown'], OdooTaxDecision::query()->distinct()->pluck('missing')->all());

        $this->taxRule(['country' => 'AE', 'begins_on' => '2020-01-01', 'conditions' => ['role' => ['goods_of_a_seller'], 'to' => ['home']]]);
        $this->artisan('odoo:taxes:decide');
        $this->assertSame([null], OdooTaxDecision::query()->distinct()->pluck('missing')->all());
    }

    public function test_an_edited_order_is_asked_again_and_a_line_taken_out_stops_counting(): void
    {
        $this->companyIsOn();
        $this->artisan('odoo:taxes:decide');
        DB::table('orders')->update(['discount_amount' => 0]);
        DB::table('order_details')->where('id', 12)->delete();
        $this->artisan('odoo:taxes:decide');

        $standing = OdooTaxDecision::query()->standing()->orderBy('ref_line')->get()->keyBy('ref_line');
        $this->assertSame(['11', 'shipping'], $standing->keys()->map(strval(...))->all());
        $this->assertSame('1', $standing['11']->ref_version);
        $this->assertMoney('20', $standing['11']->tax);
        $this->assertSame(4, OdooTaxDecision::query()->count());
    }

    public function test_a_class_given_to_a_category_later_leaves_a_decided_order_alone(): void
    {
        $this->companyIsOn();
        $this->artisan('odoo:taxes:decide');
        OdooTaxGoodsClass::query()->create(['legal_entity_id' => self::COMPANY, 'country' => 'AE', 'subject' => 'product', 'subject_id' => 1, 'goods_class' => 'medicine']);
        $this->artisan('odoo:taxes:decide');

        $this->assertSame(3, OdooTaxDecision::query()->count());
    }

    public function test_a_refund_that_was_paid_takes_its_tax_back_and_one_that_was_not_does_not(): void
    {
        $this->companyIsOn();
        $this->refund(id: 1, amount: 99, status: 'refunded');
        $this->refund(id: 2, amount: 9, status: 'pending');
        $this->artisan('odoo:taxes:decide');

        $given = OdooTaxDecision::query()->where('ref_type', 'refund')->sole();
        $this->assertMoney('90', $given->net);
        $this->assertMoney('9', $given->tax);
    }

    public function test_a_price_written_without_its_tax_gives_the_right_part_back(): void
    {
        $this->companyIsOn();
        DB::table('orders')->update(['tax_model' => 'exclude', 'discount_amount' => 0, 'total_tax_amount' => 33]);
        DB::table('order_details')->update(['tax_model' => 'exclude']);
        DB::table('order_details')->where('id', 11)->update(['tax' => 22]);
        DB::table('order_details')->where('id', 12)->update(['tax' => 11]);
        $this->refund(id: 1, amount: 121, status: 'refunded');
        $this->artisan('odoo:taxes:decide');

        $sold = OdooTaxDecision::query()->where(['ref_type' => 'order', 'ref_line' => '11'])->sole();
        $this->assertMoney('220', $sold->net);
        $this->assertMoney('22', $sold->tax);
        $this->assertMoney('22', $sold->charged_tax);
        $given = OdooTaxDecision::query()->where('ref_type', 'refund')->sole();
        $this->assertMoney('110', $given->net);
        $this->assertMoney('11', $given->tax);
    }

    public function test_a_sale_of_a_marketplace_is_asked_once_and_waits_for_who_collects(): void
    {
        $this->companyIsOn();
        $account = DB::table('sales_channel_accounts')->insertGetId(['channel' => 'market', 'name' => 'A market', 'legal_entity_id' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $sale = ExternalOrderMapping::query()->create([
            'account_id' => $account, 'sales_channel' => 'market', 'external_order_id' => 'M-1', 'currency' => 'AED', 'shipping_total' => '11', 'tax_total' => '11',
            'prices_include_tax' => true, 'purchased_at' => now(), 'order_id' => self::ORDER,
        ]);
        ExternalOrderLine::query()->create(['mapping_id' => $sale->id, 'external_line_id' => '1', 'quantity' => 1, 'line_total' => '120', 'discount_total' => '10', 'tax_total' => '10', 'currency' => 'AED']);
        DB::table('orders')->update(['payment_method' => 'marketplace_prepaid']);

        $this->artisan('odoo:taxes:decide');
        $this->assertSame(['channel_order'], OdooTaxDecision::query()->distinct()->pluck('ref_type')->all());
        $this->assertSame(['collector_unknown'], OdooTaxDecision::query()->distinct()->pluck('missing')->all());

        $this->ownerSays(about: TaxAnswers::COLLECTOR, answer: TaxAnswers::BY_THE_CHANNEL, country: 'AE', of: ['channel' => 'market']);
        $this->artisan('odoo:taxes:decide');
        $rows = OdooTaxDecision::query()->orderBy('id')->get();
        $this->assertSame([TaxTreatment::CollectedByPlatform, TaxTreatment::CollectedByPlatform], $rows->pluck('treatment')->all());
        $this->assertMoney('100', $rows[0]->net);
        $this->assertMoney('10', $rows[1]->net);
    }

    public function test_an_order_waits_until_the_selling_company_is_chosen_and_stands_in_the_books(): void
    {
        $this->companyIsOn();
        OdooTaxAnswer::query()->where('about', TaxAnswers::SELLING_COMPANY)->delete();
        $this->assertOpen('selling_company_unknown');

        $another = OdooTaxSellingCompany::query()->create(['storefront' => 'AE', 'country' => 'AE', 'legal_name' => 'Another that was made up', 'written_by' => 1]);
        $this->ownerSays(about: TaxAnswers::SELLING_COMPANY, answer: (string) $another->id, country: 'AE', of: ['storefront' => 'AE']);
        $this->assertOpen('selling_company_not_in_the_books');

        $another->update(['legal_entity_id' => self::COMPANY]);
        $this->assertDecided(TaxTreatment::Ordinary);
    }

    public function test_the_website_and_the_app_have_to_agree_because_an_order_does_not_say_which(): void
    {
        $this->companyIsOn();
        $this->ownerSays(about: TaxAnswers::COLLECTOR, answer: TaxAnswers::BY_THE_SELLER, country: 'AE', of: ['channel' => TaxAnswers::APP]);
        $this->assertOpen('website_or_app_unknown');

        $this->ownerSays(about: TaxAnswers::COLLECTOR, answer: TaxAnswers::NOT_DECIDED, country: 'AE', of: ['channel' => TaxAnswers::APP]);
        $this->assertOpen('collector_unknown');
    }

    public function test_every_answer_about_the_goods_of_sellers(): void
    {
        $this->companyIsOn();
        $this->sellerSells();
        $this->assertOpen('collector_unknown');

        $this->ownerSays(about: TaxAnswers::SELLER_GOODS, answer: TaxAnswers::BY_REGISTRATION, country: 'AE');
        $this->assertOpen('seller_registration_unknown');

        $this->ownerSays(about: TaxAnswers::SELLER_GOODS, answer: TaxAnswers::BY_THE_SELLER, country: 'AE');
        $this->assertDecided(TaxTreatment::OwedBySeller);
        $goods = OdooTaxDecision::query()->standing()->where('ref_line', '11')->sole();
        $this->assertMoney('180', $goods->net, 'the price without the tax that stands inside it');
        $this->assertMoney('0', $goods->tax, 'our company owes none of it');
    }

    public function test_our_company_owes_for_the_sellers_when_that_was_answered(): void
    {
        $this->companyIsOn();
        $this->sellerSells();
        $this->ownerSays(about: TaxAnswers::SELLER_GOODS, answer: TaxAnswers::BY_OUR_COMPANY, country: 'AE');
        $this->assertDecided(TaxTreatment::Ordinary);
    }

    public function test_by_registration_the_registered_seller_owes_and_our_company_for_one_that_is_not(): void
    {
        $this->companyIsOn();
        $this->ownerSays(about: TaxAnswers::SELLER_GOODS, answer: TaxAnswers::BY_REGISTRATION, country: 'AE');
        $this->order(id: 802);
        DB::table('orders')->where('id', self::ORDER)->update(['seller_is' => 'seller', 'seller_id' => 4]);
        DB::table('orders')->where('id', 802)->update(['seller_is' => 'seller', 'seller_id' => 5]);
        foreach ([4 => 'registered', 5 => 'not_registered'] as $seller => $state) {
            OdooTaxPartyRegistration::query()->create(['party' => OdooTaxPartyRegistration::SELLER, 'party_id' => $seller, 'country' => 'AE', 'state' => $state, 'begins_on' => '2026-01-01', 'confirmed_by' => 1]);
        }
        $this->artisan('odoo:taxes:decide');

        $this->assertSame([TaxTreatment::OwedBySeller], $this->treatmentsOf(self::ORDER));
        $this->assertSame([TaxTreatment::Ordinary], $this->treatmentsOf(802));
    }

    public function test_one_seller_can_have_another_answer_than_the_rest(): void
    {
        $this->companyIsOn();
        $this->sellerSells();
        $this->ownerSays(about: TaxAnswers::SELLER_GOODS, answer: TaxAnswers::BY_OUR_COMPANY, country: 'AE');
        $this->ownerSays(about: TaxAnswers::SELLER_GOODS, answer: TaxAnswers::BY_THE_SELLER, country: 'AE', of: ['seller_id' => 4]);
        $this->assertDecided(TaxTreatment::OwedBySeller);
    }

    public function test_a_change_counts_from_its_day_and_leaves_what_was_decided(): void
    {
        $this->companyIsOn();
        $this->sellerSells();
        $this->ownerSays(about: TaxAnswers::SELLER_GOODS, answer: TaxAnswers::BY_OUR_COMPANY, country: 'AE');
        $this->artisan('odoo:taxes:decide');
        $before = OdooTaxDecision::query()->orderBy('id')->get()->toJson();

        $this->ownerSays(about: TaxAnswers::SELLER_GOODS, answer: TaxAnswers::BY_THE_SELLER, country: 'AE', from: now()->addDays(5)->toDateString());
        $this->order(id: 802, as: ['seller_is' => 'seller', 'seller_id' => 4]);
        $this->artisan('odoo:taxes:decide');
        $this->assertSame([TaxTreatment::Ordinary], $this->treatmentsOf(802), 'the change begins later');

        $this->ownerSays(about: TaxAnswers::SELLER_GOODS, answer: TaxAnswers::BY_THE_SELLER, country: 'AE', from: now()->subDay()->toDateString());
        $this->order(id: 803, as: ['seller_is' => 'seller', 'seller_id' => 4]);
        $this->artisan('odoo:taxes:decide');
        $this->assertSame([TaxTreatment::OwedBySeller], $this->treatmentsOf(803));
        $this->assertSame($before, OdooTaxDecision::query()->where('ref_id', (string) self::ORDER)->orderBy('id')->get()->toJson());
    }

    public function test_a_marketplace_split_by_the_kind_of_sale(): void
    {
        $this->companyIsOn();
        $this->saleOfTheMarket(to: 'AE');
        foreach (['' => TaxAnswers::SPLIT, TaxAnswers::OWN_GOODS => TaxAnswers::BY_OUR_COMPANY, TaxAnswers::SHIPPING => TaxAnswers::BY_THE_CHANNEL] as $kind => $answer) {
            $this->ownerSays(about: TaxAnswers::COLLECTOR, answer: $answer, country: 'AE', of: ['channel' => 'market', 'sale_kind' => $kind]);
        }
        $this->artisan('odoo:taxes:decide');

        $rows = OdooTaxDecision::query()->where('ref_type', 'channel_order')->orderBy('id')->get();
        $this->assertSame([TaxTreatment::Ordinary, TaxTreatment::CollectedByPlatform], $rows->pluck('treatment')->all());
    }

    public function test_a_marketplace_sale_to_another_country_follows_its_own_part_and_waits_when_the_place_is_not_known(): void
    {
        $this->companyIsOn();
        foreach (['' => TaxAnswers::SPLIT, TaxAnswers::OWN_GOODS => TaxAnswers::BY_OUR_COMPANY, TaxAnswers::SHIPPING => TaxAnswers::BY_OUR_COMPANY, TaxAnswers::CROSS_BORDER => TaxAnswers::BY_THE_CHANNEL] as $kind => $answer) {
            $this->ownerSays(about: TaxAnswers::COLLECTOR, answer: $answer, country: 'AE', of: ['channel' => 'market', 'sale_kind' => $kind]);
        }
        $sale = $this->saleOfTheMarket(to: null);
        $this->artisan('odoo:taxes:decide');
        $this->assertSame(['buyer_place_unknown'], OdooTaxDecision::query()->where('ref_type', 'channel_order')->distinct()->pluck('missing')->all());

        $sale->update(['snapshot' => ['destination' => ['country' => 'KW']]]);
        $this->artisan('odoo:taxes:decide');
        $this->assertSame([TaxTreatment::CollectedByPlatform], OdooTaxDecision::query()->standing()->where('ref_type', 'channel_order')->get()->pluck('treatment')->unique()->values()->all());
    }

    private function saleOfTheMarket(?string $to): ExternalOrderMapping
    {
        $account = DB::table('sales_channel_accounts')->insertGetId(['channel' => 'market', 'name' => 'A market', 'legal_entity_id' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $sale = ExternalOrderMapping::query()->create([
            'account_id' => $account, 'sales_channel' => 'market', 'external_order_id' => 'M-1', 'currency' => 'AED', 'shipping_total' => '11', 'tax_total' => '11',
            'prices_include_tax' => true, 'purchased_at' => now(), 'order_id' => self::ORDER, 'snapshot' => $to === null ? null : ['destination' => ['country' => $to]],
        ]);
        ExternalOrderLine::query()->create(['mapping_id' => $sale->id, 'external_line_id' => '1', 'quantity' => 1, 'line_total' => '120', 'discount_total' => '10', 'tax_total' => '10', 'currency' => 'AED']);
        DB::table('orders')->update(['payment_method' => 'marketplace_prepaid']);

        return $sale;
    }

    private function sellerSells(): void
    {
        DB::table('orders')->update(['seller_is' => 'seller', 'seller_id' => 4]);
    }

    private function assertOpen(string $missing): void
    {
        $this->artisan('odoo:taxes:decide');
        $this->assertSame([$missing], OdooTaxDecision::query()->standing()->distinct()->pluck('missing')->all());
    }

    private function assertDecided(TaxTreatment $treatment): void
    {
        $this->artisan('odoo:taxes:decide');
        $this->assertSame([$treatment], $this->treatmentsOf(self::ORDER));
    }

    /** @return list<TaxTreatment> */
    private function treatmentsOf(int $order): array
    {
        return OdooTaxDecision::query()->standing()->where('ref_id', (string) $order)->get()->pluck('treatment')->unique()->values()->all();
    }

    private function companyIsOn(): void
    {
        $this->taxesAreOn(self::COMPANY);
        app(TaxPolicies::class)->save(legalEntityId: self::COMPANY, answers: ['day' => TaxPolicies::PLACED]);
    }

    /** @param array<string, mixed> $as */
    private function order(int $id = self::ORDER, array $as = []): void
    {
        $this->insertOrder($id, $as + [
            'legal_entity_id' => self::COMPANY, 'order_status' => 'confirmed', 'payment_method' => 'cash_on_delivery', 'order_amount' => 308, 'discount_amount' => 33,
            'shipping_cost' => 11, 'tax_model' => 'include', 'seller_is' => 'admin', 'seller_id' => 1, 'shipping_address_data' => json_encode(['country' => 'AE']),
        ]);
        $first = ($id - self::ORDER) * 10 + 11;
        DB::table('order_details')->insert([
            ['id' => $first, 'order_id' => $id, 'product_id' => 1, 'qty' => 2, 'price' => 110, 'discount' => 0, 'tax' => 0, 'tax_model' => 'include', 'created_at' => now(), 'updated_at' => now()],
            ['id' => $first + 1, 'order_id' => $id, 'product_id' => 2, 'qty' => 1, 'price' => 120, 'discount' => 10, 'tax' => 0, 'tax_model' => 'include', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    private function refund(int $id, float $amount, string $status): void
    {
        DB::table('refund_requests')->insert([
            'id' => $id, 'order_details_id' => 11, 'customer_id' => 1, 'order_id' => self::ORDER, 'product_id' => 1, 'status' => $status, 'amount' => $amount,
            'refund_reason' => 'it broke', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
