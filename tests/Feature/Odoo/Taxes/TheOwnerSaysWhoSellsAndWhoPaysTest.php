<?php

namespace Tests\Feature\Odoo\Taxes;

use App\Http\Middleware\ModulePermissionMiddleware;
use App\Models\Admin;
use App\Models\OdooTaxAnswer;
use App\Models\OdooTaxPartyRegistration;
use App\Models\OdooTaxSellingCompany;
use App\Services\Odoo\Taxes\Who\TaxAnswers;
use App\Services\Odoo\Taxes\Who\WhoPaysSuggestions;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsTaxFiles;

/** Every answer about who sells and who pays is given in the panel, from a day on, and none is given by the program itself. */
class TheOwnerSaysWhoSellsAndWhoPaysTest extends AdminPagesTestCase
{
    use BuildsTaxFiles;

    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_11_27_100000_create_legal_entities_table.php'))->up();
        $this->buildTaxTables();
        $this->turnLegalEntitiesOn();
        $this->registerEntity('AE');
        foreach (['sellers', 'shops'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('sellers', static function (Blueprint $table): void {
            $table->id();
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('shops', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->string('name');
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        foreach (['legal_entities', 'sellers', 'shops'] as $table) {
            Schema::dropIfExists($table);
        }
        parent::tearDown();
    }

    protected function middlewareToDisable(): array
    {
        return array_values(array_diff(parent::middlewareToDisable(), [ModulePermissionMiddleware::class]));
    }

    public function test_the_page_opens_for_every_country_and_answers_nothing_by_itself(): void
    {
        foreach (app(WhoPaysSuggestions::class)->countries() as $country) {
            $this->get(route('admin.accounting.odoo.taxes.who', ['country' => $country]))->assertOk();
        }
        $this->page()->assertSee(translate('tax_offered_not_saved'))->assertSee(translate('tax_suggested'))->assertSee('helpcenter.noon.partners');

        $this->assertSame(0, OdooTaxAnswer::query()->count());
        $this->assertSame(0, OdooTaxSellingCompany::query()->count());
    }

    public function test_a_country_the_shops_do_not_know_is_not_found(): void
    {
        $this->get(route('admin.accounting.odoo.taxes.who', ['country' => 'ZZ']))->assertNotFound();
        $this->send('side', ['side' => 'odoo'], 'ZZ')->assertNotFound();
        $this->post(route('admin.accounting.odoo.taxes.who.side'), ['side' => 'odoo', 'begins_on' => '2026-01-01'])->assertNotFound();
    }

    public function test_an_employee_without_the_module_changes_nothing(): void
    {
        $this->actingAs(Admin::query()->findOrFail(4), 'admin');
        $this->send('side', ['side' => 'odoo']);
        $this->send('company', ['storefront' => 'AE', 'legal_name' => 'Made up']);

        $this->assertSame(0, OdooTaxAnswer::query()->count());
        $this->assertSame(0, OdooTaxSellingCompany::query()->count());
    }

    public function test_several_companies_are_written_and_one_is_chosen_and_changed_later(): void
    {
        foreach (['First that was made up', 'Second that was made up'] as $name) {
            $this->send('company', ['storefront' => 'AE', 'legal_name' => $name, 'registered_in' => 'XX', 'books_company' => self::COMPANY])->assertSessionHasNoErrors();
        }
        $this->assertNull($this->standing(TaxAnswers::SELLING_COMPANY, ['storefront' => 'AE']), 'writing a company down does not choose it');

        $this->send('choose', ['storefront' => 'AE', 'company' => 1])->assertSessionHasNoErrors();
        $this->send('choose', ['storefront' => 'AE', 'company' => 2, 'begins_on' => '2026-07-01'])->assertSessionHasNoErrors();

        $this->assertSame('1', $this->standing(TaxAnswers::SELLING_COMPANY, ['storefront' => 'AE'], '2026-06-30'));
        $this->assertSame('2', $this->standing(TaxAnswers::SELLING_COMPANY, ['storefront' => 'AE'], '2026-07-01'));
        $this->page()->assertSee('First that was made up')->assertSee('Second that was made up');
        $this->send('choose', ['storefront' => 'AE', 'company' => 99])->assertSessionHasErrors('company');
        $this->send('company', ['storefront' => 'AE', 'legal_name' => ''])->assertSessionHasErrors('legal_name');
    }

    public function test_every_option_of_a_channel_is_kept_and_an_unknown_one_is_refused(): void
    {
        foreach (TaxAnswers::COLLECTORS as $answer) {
            $this->send('channel', ['channel' => 'noon', 'answer' => $answer])->assertSessionHasNoErrors();
            $this->assertSame($answer, $this->standing(TaxAnswers::COLLECTOR, ['channel' => 'noon']));
        }
        $this->send('channel', ['channel' => 'noon', 'answer' => 'somebody'])->assertSessionHasErrors('answer');
        $this->send('channel', ['channel' => 'website', 'answer' => TaxAnswers::BY_THE_CHANNEL])->assertSessionHasErrors('answer');
        $this->send('channel', ['channel' => 'a-new_one', 'answer' => TaxAnswers::BY_THE_CHANNEL])->assertSessionHasNoErrors();
        $this->send('channel', ['channel' => 'Not A Name', 'answer' => TaxAnswers::BY_THE_CHANNEL])->assertSessionHasErrors('channel');
        $this->page()->assertSee('a-new_one');
    }

    public function test_a_split_channel_keeps_an_answer_for_each_part(): void
    {
        $this->send('channel', ['channel' => 'amazon', 'answer' => TaxAnswers::SPLIT, 'parts' => ['own_goods' => 'company', 'cross_border' => 'channel', 'shipping' => '']])->assertSessionHasNoErrors();

        $this->assertSame('company', $this->standing(TaxAnswers::COLLECTOR, ['channel' => 'amazon', 'sale_kind' => 'own_goods']));
        $this->assertSame('channel', $this->standing(TaxAnswers::COLLECTOR, ['channel' => 'amazon', 'sale_kind' => 'cross_border']));
        $this->assertNull($this->standing(TaxAnswers::COLLECTOR, ['channel' => 'amazon', 'sale_kind' => 'shipping']));
        $this->send('channel', ['channel' => 'amazon', 'answer' => TaxAnswers::SPLIT, 'parts' => ['gifts' => 'company']])->assertSessionHasErrors('parts');
        $this->send('channel', ['channel' => 'amazon', 'answer' => TaxAnswers::SPLIT, 'parts' => ['own_goods' => 'split']])->assertSessionHasErrors('parts.own_goods');
    }

    public function test_the_same_answer_twice_is_one_row_and_a_change_is_another(): void
    {
        $this->send('side', ['side' => 'odoo']);
        $this->send('side', ['side' => 'odoo']);
        $this->assertToastContains(translate('tax_answer_stands_already'));
        $this->send('side', ['side' => 'shop', 'begins_on' => '2026-05-01']);

        $this->assertSame(2, OdooTaxAnswer::query()->count());
        $this->assertSame(['odoo', 'shop'], [app(TaxAnswers::class)->sideOn('AE', '2026-04-30'), app(TaxAnswers::class)->sideOn('AE', '2026-05-01')]);
        $this->assertSame('shop', app(TaxAnswers::class)->sideOn('SA', '2026-05-01'), 'the shop works it out where nobody chose');
    }

    public function test_the_sellers_without_a_registration_are_named_only_when_the_answer_needs_it(): void
    {
        $this->seller(4, 'Shop that was made up');
        $this->page()->assertDontSee('Shop that was made up');
        $this->send('sellers', ['answer' => TaxAnswers::BY_REGISTRATION])->assertSessionHasNoErrors();
        $this->page()->assertSee(translate('tax_sellers_without_a_registration'))->assertSee('Shop that was made up');

        $this->send('registration', ['party' => 'seller', 'party_id' => 4, 'state' => 'registered'])->assertSessionHasErrors('number');
        config(['app.key' => 'base64:' . base64_encode(random_bytes(32))]);
        $this->send('registration', ['party' => 'seller', 'party_id' => 4, 'state' => 'registered', 'number' => 'INVENTED-7'])->assertSessionHasNoErrors();

        $this->assertSame('INVENTED-7', OdooTaxPartyRegistration::query()->sole()->number);
        $this->assertStringNotContainsString('INVENTED-7', (string) DB::table('odoo_tax_party_registrations')->value('number'));
        $this->assertStringNotContainsString('INVENTED-7', DB::table('audit_logs')->get()->toJson());
        $this->page()->assertDontSee('Shop that was made up')->assertDontSee('INVENTED-7');
    }

    public function test_one_seller_gets_an_answer_and_loses_it_again(): void
    {
        $this->seller(4, 'Shop that was made up');
        $this->send('sellers', ['answer' => TaxAnswers::BY_OUR_COMPANY]);
        $this->send('sellers', ['answer' => TaxAnswers::BY_THE_SELLER, 'seller_id' => 4])->assertSessionHasNoErrors();
        $this->page()->assertSee('Shop that was made up');

        $this->send('sellers', ['answer' => TaxAnswers::AS_THE_REST, 'seller_id' => 4]);
        $this->assertSame(TaxAnswers::AS_THE_REST, $this->standing(TaxAnswers::SELLER_GOODS, ['seller_id' => 4]));
        $this->send('sellers', ['answer' => TaxAnswers::BY_THE_SELLER, 'seller_id' => 99])->assertSessionHasErrors('seller_id');
    }

    public function test_what_was_found_has_a_source_a_day_and_words_and_suggests_only_what_can_be_chosen(): void
    {
        $rows = collect(app(WhoPaysSuggestions::class)->countries())->flatMap(static fn (string $country): array => app(WhoPaysSuggestions::class)->all($country));
        $this->assertNotEmpty($rows);
        foreach ($rows as $row) {
            $this->assertStringStartsWith('https://', $row['url']);
            $this->assertNotEmpty($row['words']);
            $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d$/', $row['seen_on']);
            $this->assertSame('seen_in_a_search', $row['reading'], 'no page was opened');
            $this->assertContains($row['suggestion'], $row['about'] === TaxAnswers::COLLECTOR ? TaxAnswers::COLLECTORS : [null, ...TaxAnswers::DEBTORS]);
        }
    }

    public function test_the_tables_are_not_dropped_while_an_answer_is_in_them(): void
    {
        $this->send('side', ['side' => 'odoo']);
        $this->expectException(\RuntimeException::class);
        (require database_path('migrations/2027_07_08_100200_say_who_sells_and_who_owes_the_tax.php'))->down();
    }

    private function page(): TestResponse
    {
        return $this->get(route('admin.accounting.odoo.taxes.who', ['country' => 'AE']))->assertOk();
    }

    /** @param array<string, mixed> $with */
    private function send(string $what, array $with, string $country = 'AE'): TestResponse
    {
        return $this->post(route('admin.accounting.odoo.taxes.who.' . $what, ['country' => $country]), $with + ['begins_on' => '2026-01-01']);
    }

    /** @param array<string, mixed> $of */
    private function standing(string $about, array $of, string $day = '2026-06-15'): ?string
    {
        return app(TaxAnswers::class)->on(about: $about, country: 'AE', day: $day, of: $of);
    }

    private function seller(int $id, string $shop): void
    {
        DB::table('sellers')->insert(['id' => $id, 'status' => 'approved']);
        DB::table('shops')->insert(['seller_id' => $id, 'name' => $shop]);
    }
}
