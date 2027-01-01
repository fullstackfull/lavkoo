<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooPolicy;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Documents\Choices\ChoicesOfAScope;
use App\Services\Odoo\Documents\Choices\NamesOfTheBooks;
use App\Services\Odoo\Documents\Choices\WhatIsMissing;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\Payments\WaysOfTheShop;
use App\Services\Odoo\Documents\State\DocumentBook;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsOdooDocuments;

/** Who issues, the journals, services and the contact for guests: all from the page, and what is missing is said there. */
class WhatTheDocumentsNeedIsSetOnThePageTest extends AdminPagesTestCase
{
    use BuildsAuditLogTable;
    use BuildsOdooDocuments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooSchema();
        $this->buildOdooEngine();
        $this->buildAuditLogTable();
        Schema::dropIfExists('sellers');
        Schema::create('sellers', static function (Blueprint $table): void {
            $table->id();
            $table->softDeletes();
        });
        Schema::dropIfExists('addon_settings');
        Schema::create('addon_settings', static function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('key_name');
            $table->string('settings_type');
            $table->boolean('is_active');
            $table->text('additional_data')->nullable();
        });
        (require database_path('migrations/2027_07_04_100000_create_the_odoo_documents.php'))->up();
        $this->connectTo(isSeventeen: false);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('odoo_documents');
        Schema::dropIfExists('addon_settings');
        Schema::dropIfExists('sellers');
        parent::tearDown();
    }

    public function test_a_scope_nobody_set_up_says_all_that_is_missing_and_each_word_leads_to_its_field(): void
    {
        $this->nothingIsSet();

        $missing = $this->missing();
        $this->assertSame(['issuer', 'sale_journal', 'shipping_product', 'guest_partner'], $missing[WhatIsMissing::INVOICES]);
        $this->assertSame(['commission_journal', 'commission_product', 'commission_tax'], $missing[WhatIsMissing::COMMISSIONS]);
        $this->assertSame(['creator_journal', 'creator_product', 'creator_tax'], $missing[WhatIsMissing::CREATORS]);
        $this->assertSame(['seller_sales'], $missing[WhatIsMissing::SELLERS]);
        $this->assertSame(['journal.seller_payout', 'journal.creator_payout'], $missing[WhatIsMissing::PAYOUTS]);
        $page = $this->page()->assertOk();
        foreach (array_merge(...array_values($missing)) as $field) {
            $id = str_replace('.', '_', $field);
            $page->assertSee("href=\"#{$id}\"", escape: false)->assertSee("id=\"{$id}\"", escape: false);
        }
        $this->assertSame([], $this->sent());
    }

    public function test_everything_is_set_from_the_page_and_then_nothing_is_missing(): void
    {
        $this->nothingIsSet();

        $this->save($this->allOfIt())->assertSessionHasNoErrors();

        $this->assertSame([], array_filter($this->missing()));
        $this->assertEquals(['issuer' => 'shop', 'sale_journal' => 7, 'shipping_product' => 90, 'guest_partner' => 60, 'tills' => 'session', 'copies' => true], array_intersect_key(
            $this->kept(OdooDomain::Invoicing), array_flip(['issuer', 'sale_journal', 'shipping_product', 'guest_partner', 'tills', 'copies']),
        ));
        $this->assertSame(8, $this->kept(OdooDomain::Returns)['credit_note_journal']);
        $payments = $this->kept(OdooDomain::Payments);
        $this->assertSame([21, 31, 41], [$payments['journal']['cash_on_delivery'], $payments['refund_journal']['cash_on_delivery'], $payments['journal']['seller_payout']]);
        $commissions = $this->kept(OdooDomain::Commissions);
        $this->assertSame([[15], 'none'], [$commissions['commission_taxes'], $commissions['creator_taxes']]);
    }

    public function test_a_page_that_does_not_know_a_setting_leaves_it_and_an_emptied_field_takes_it_back(): void
    {
        $this->save(['gifts' => 'marketing'])->assertSessionHasNoErrors();
        $this->assertSame(['odoo', 7, 21], [$this->kept(OdooDomain::Invoicing)['issuer'], $this->kept(OdooDomain::Invoicing)['sale_journal'], $this->kept(OdooDomain::Payments)['journal']['cash_on_delivery']]);

        $this->save(['sale_journal' => '', 'journal' => ['cash_on_delivery' => '']])->assertSessionHasNoErrors();

        $this->assertArrayNotHasKey('sale_journal', $this->kept(OdooDomain::Invoicing));
        $this->assertArrayNotHasKey('cash_on_delivery', $this->kept(OdooDomain::Payments)['journal']);
        $this->assertSame(22, $this->kept(OdooDomain::Payments)['journal']['myfatoorah']);
        $this->assertTrue($this->kept(OdooDomain::Invoicing)['post_without_asking']);
    }

    public function test_a_wrong_answer_or_an_unknown_way_is_not_kept(): void
    {
        $before = $this->policies();

        $this->save(['issuer' => 'nobody'])->assertSessionHasErrors('issuer');
        $this->save(['journal' => ['cash_on_delivery' => 'x']])->assertSessionHasErrors('journal.cash_on_delivery');
        $this->save(['commission_tax' => 'number'])->assertSessionHasErrors('commission_tax_id');
        $this->save(['journal' => ['a_way_nobody_has' => 5, 'x.y' => 6]])->assertSessionHasNoErrors();

        $this->assertEquals($before, $this->policies());
    }

    public function test_the_ways_are_those_of_the_shop_with_the_gateways_that_are_on_and_those_a_payment_waits_for(): void
    {
        $this->gateway(name: 'stripe', isActive: 1, title: 'Cards by Stripe');
        $this->gateway(name: 'paypal', isActive: 0, title: 'PayPal');
        $this->waitingFor('old_gateway');
        $this->waitingFor('commission_journal');

        $ways = app(WaysOfTheShop::class)->of(scope: $this->scope, named: ['tabby']);

        $this->assertSame('Cards by Stripe', $ways['stripe']);
        $this->assertArrayNotHasKey('paypal', $ways);
        $this->assertArrayNotHasKey('commission_journal', $ways);
        $this->assertSame(['Old Gateway', 'Tabby'], [$ways['old_gateway'], $ways['tabby']]);
        $missing = $this->missing()[WhatIsMissing::PAYMENTS];
        $this->assertContains('journal.stripe', $missing);
        $this->assertContains('journal.old_gateway', $missing);
        $this->assertNotContains('journal.cash', $missing);
        $this->page()->assertOk()->assertSee('journal[stripe]', escape: false)->assertSee('refund_journal[stripe]', escape: false)->assertDontSee('refund_journal[seller_payout]', escape: false);
    }

    public function test_what_is_missing_follows_what_was_chosen(): void
    {
        $this->nothingIsSet();
        $this->save(['issuer' => 'outside', 'seller_sales' => 'agent', 'riders' => 'wage', 'points' => 'when_used', 'gifts' => 'discount']);

        $missing = $this->missing();

        $this->assertSame([], $missing[WhatIsMissing::INVOICES]);
        $this->assertSame(['agent_product', 'seller_share_product', 'seller_share_journal'], $missing[WhatIsMissing::SELLERS]);
        $this->assertSame(['entry_journal', 'account_cash_box', 'account_rider_cash', 'account_wallets', 'account_discounts_given'], $missing[WhatIsMissing::ENTRIES]);
    }

    public function test_each_list_holds_its_own_kind_and_a_guest_is_looked_for_by_name(): void
    {
        $this->odoo->put('account.journal', ['name' => 'Sales', 'type' => 'sale', 'company_id' => 1], 7);
        $this->odoo->put('account.journal', ['name' => 'Till', 'type' => 'cash', 'company_id' => 1], 21);
        $this->odoo->put('res.partner', ['name' => 'Walk-in guest'], 60);
        $this->odoo->put('res.partner', ['name' => 'Guests of the web'], 61);
        $this->odoo->put('res.partner', ['name' => 'Somebody Private'], 62);

        $this->post(route('admin.accounting.odoo.documents.choices.names', $this->scope->id), ['guest' => 'of the web'])->assertRedirect();

        $names = app(NamesOfTheBooks::class)->of(scope: $this->scope);
        $this->assertSame([[7 => 'Sales'], [21 => 'Till']], [$names[NamesOfTheBooks::SALE_JOURNALS], $names[NamesOfTheBooks::MONEY_JOURNALS]]);
        $this->assertSame([60 => 'Walk-in guest', 61 => 'Guests of the web'], $names[NamesOfTheBooks::GUESTS]);
        $this->page()->assertSee('Guests of the web')->assertDontSee('Somebody Private');
        $this->assertSame([], $this->sent());
    }

    /** @return array<string, mixed> */
    private function allOfIt(): array
    {
        $ways = array_keys(app(WaysOfTheShop::class)->of(scope: $this->scope));

        return [
            'issuer' => 'shop', 'sale_journal' => 7, 'credit_note_journal' => 8, 'shipping_product' => 90, 'guest_partner' => 60, 'tills' => 'session', 'copies' => '1',
            'journal' => ['cash_on_delivery' => 21, 'seller_payout' => 41] + array_fill_keys($ways, 40), 'refund_journal' => ['cash_on_delivery' => 31],
            'commission_journal' => 7, 'commission_product' => 91, 'commission_tax' => 'number', 'commission_tax_id' => 15,
            'creator_journal' => 10, 'creator_product' => 92, 'creator_tax' => 'none',
            'seller_sales' => 'principal', 'seller_goods_product' => 93, 'seller_goods_journal' => 10, 'seller_goods_tax' => 'none',
            'points' => 'when_used', 'gifts' => 'marketing', 'riders' => 'wage', 'entry_journal' => 9,
            'account_cash_box' => 501, 'account_rider_cash' => 502, 'account_wallets' => 503, 'account_marketing_cost' => 504, 'account_discounts_given' => 505,
        ];
    }

    private function nothingIsSet(): void
    {
        OdooPolicy::query()->where('scope_id', $this->scope->id)->update(['settings' => null]);
    }

    private function gateway(string $name, int $isActive, string $title): void
    {
        DB::table('addon_settings')->insert(['id' => $name, 'key_name' => $name, 'settings_type' => 'payment_config', 'is_active' => $isActive, 'additional_data' => json_encode(['gateway_title' => $title])]);
    }

    private function waitingFor(string $way): void
    {
        app(DocumentBook::class)->waits(
            scope: $this->scope, kind: DocumentKind::Payment, of: new LocalRef(type: 'payment', id: $way),
            because: new DocumentWaits(reason: DocumentWaits::NO_JOURNAL, about: $way),
        );
    }

    /** @return array<string, list<string>> */
    private function missing(): array
    {
        $this->app->forgetScopedInstances();

        return app(WhatIsMissing::class)->of(scope: $this->scope);
    }

    private function page(): TestResponse
    {
        return $this->get(route('admin.accounting.odoo.documents.choices.index'));
    }

    /** @param array<string, mixed> $answers */
    private function save(array $answers): TestResponse
    {
        return $this->post(route('admin.accounting.odoo.documents.choices.save'), $answers + ['scope' => $this->scope->id, 'version' => app(ChoicesOfAScope::class)->version(scope: $this->scope)]);
    }

    private function kept(OdooDomain $domain): array
    {
        return OdooPolicy::query()->where('scope_id', $this->scope->id)->where('domain', $domain->value)->sole()->settings;
    }

    private function policies(): array
    {
        return DB::table('odoo_policies')->orderBy('id')->get()->toArray();
    }
}
