<?php

namespace Tests\Feature\Odoo\Trade;

use App\Enums\Odoo\OdooDomain;
use App\Models\Admin;
use App\Models\Odoo\TradeQuestion;
use App\Models\Odoo\TradeUnit;
use App\Models\Product;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Trade\Questions\TradeBoard;
use App\Services\Odoo\Trade\Questions\TradeWords;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsTradeWithOdoo;

/** The base case ends every test by checking that the page wrote no words of its own into the language files. */
class ThePageOfTheTradeTest extends AdminPagesTestCase
{
    use BuildsStaffScopeWorld;
    use BuildsTradeWithOdoo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTheTrade();
        $this->tieUnitAndCategory();
    }

    public function test_while_nothing_is_open_the_page_says_so_and_no_other_page_names_it(): void
    {
        $this->odoo->scopes = [];
        $this->lamp();

        $this->get(route('admin.accounting.odoo.trade.index'))->assertOk()->assertSee(translate('odoo_trade_not_open'));
        $this->get(route('admin.accounting.odoo.trade.units'))->assertOk()->assertSee(translate('odoo_trade_not_open'));
        $this->post(route('admin.accounting.odoo.trade.units.tie'), ['unit' => 'kg', 'remote' => 1])->assertNotFound();
        $this->assertSame('', trim(view('admin-views.product.partials.file._odoo', ['product' => Product::withoutGlobalScopes()->first()])->render()));
        $this->assertStringNotContainsString('odoo/trade', view('admin-views.accounting.odoo._books-menu', ['books' => []])->render());
    }

    public function test_with_the_connection_off_the_board_asks_the_database_nothing(): void
    {
        $this->app->forgetInstance(Scopes::class);
        config(['odoo.enabled' => false]);
        DB::enableQueryLog();

        $this->assertSame([[], []], [app(TradeBoard::class)->scopes(), app(TradeBoard::class)->standingOf(productId: 1, country: 'SA')]);
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_a_question_is_read_and_answered_from_the_page(): void
    {
        $this->lamp();
        $template = $this->articleThere(['OTHER']);
        $this->hear($template);
        $asked = TradeQuestion::sole();

        $this->get(route('admin.accounting.odoo.trade.index'))->assertOk()->assertSee('Article there')->assertSee(TradeWords::why('nothing_here_has_its_code'));
        $this->post(route('admin.accounting.odoo.trade.tie', ['question' => $asked->id, 'scope' => 1]), ['seen' => $asked->fingerprint, 'number' => 1])->assertRedirect();

        $this->assertSame(TradeQuestion::CLOSED, $asked->fresh()->state);
        $this->assertSame($template->id, $this->odoo->remoteOf(scope: $this->scope, local: new LocalRef(type: 'product', id: '1'), model: 'product.template')->id);
        $shown = view('admin-views.product.partials.file._odoo', ['product' => Product::withoutGlobalScopes()->first()])->render();
        $this->assertStringContainsString('SHOP-C1-PRODUCT-1', $shown);
    }

    public function test_variants_without_a_common_code_are_paired_in_a_second_step(): void
    {
        $this->lampOfManyKinds();
        $template = $this->articleThere(['X1', 'X2']);
        $this->hear($template);
        $asked = TradeQuestion::sole();
        $address = route('admin.accounting.odoo.trade.tie', ['question' => $asked->id, 'scope' => 1]);

        $this->from(route('admin.accounting.odoo.trade.index'))->followingRedirects()->post($address, ['seen' => $asked->fingerprint, 'number' => 2])->assertOk()->assertSee('name="pairs[', false)->assertSee('Dark Red-X-L');
        [$first, $second] = array_keys($this->odoo->records['product.product']);
        $this->post($address, ['seen' => $asked->fingerprint, 'target' => 2, 'pairs' => [$first => 'Black-S', $second => '-']])->assertRedirect();

        $this->assertSame($first, $this->odoo->remoteOf(scope: $this->scope, local: new LocalRef(type: 'product', id: '2', line: 'Black-S'), model: 'product.product')->id);
        $this->assertNull($this->odoo->localOf(scope: $this->scope, remote: new RemoteRef(model: 'product.product', id: $second), type: 'product'));
    }

    public function test_both_values_of_a_conflict_are_shown_and_every_line_needs_an_answer(): void
    {
        $asked = TradeQuestion::create($this->row(kind: 'conflict', reason: 'both_sides_changed_it', details: ['local' => ['type' => 'product', 'id' => '1', 'line' => ''], 'fields' => [
            'category' => ['shop' => '7', 'odoo' => '8', 'agreed' => null], 'weight' => ['shop' => '0.5', 'odoo' => '0.75', 'agreed' => null],
        ]]));
        $address = route('admin.accounting.odoo.trade.choose', ['question' => $asked->id, 'scope' => 1]);

        $this->get(route('admin.accounting.odoo.trade.index', ['kind' => 'conflict']))->assertOk()->assertSee('0.75')->assertSee(translate('odoo_trade_field_weight'));
        $this->post($address, ['seen' => $asked->fingerprint, 'sides' => ['weight' => 'odoo']])->assertRedirect();
        $this->assertToastContains(translate('odoo_trade_no_a_side_is_missing'));
        $this->assertSame(TradeQuestion::OPEN, $asked->fresh()->state);
        $this->post($address, ['seen' => $asked->fingerprint, 'sides' => ['weight' => 'odoo', 'category' => 'shop']])->assertRedirect();
        $this->assertSame(['sides' => ['weight' => 'odoo', 'category' => 'shop']], $asked->fresh()->decision);
    }

    public function test_a_question_of_another_scope_is_not_there(): void
    {
        $this->odoo->scopes[] = new OdooScope(id: 2, installation: 'shop', accountId: 5, database: 'books', companyId: 2, storefrontCountry: 'KW');
        $asked = TradeQuestion::create($this->row(kind: 'tie', reason: 'nothing_here_has_its_code'));

        $this->post(route('admin.accounting.odoo.trade.decide', ['question' => $asked->id, 'scope' => 2]), ['seen' => $asked->fingerprint, 'answer' => 'apart'])->assertNotFound();
        $this->post(route('admin.accounting.odoo.trade.decide', ['question' => $asked->id]), ['seen' => $asked->fingerprint, 'answer' => 'apart'])->assertNotFound();
        $this->assertSame(TradeQuestion::OPEN, $asked->fresh()->state);
    }

    public function test_an_employee_of_one_country_works_with_the_scope_of_its_company_alone(): void
    {
        $this->runStaffScopeMigration();
        Schema::dropIfExists('legal_entities');
        (require database_path('migrations/2026_11_27_100000_create_legal_entities_table.php'))->up();
        foreach ([1 => 'SA', 2 => 'KW'] as $id => $country) {
            DB::table('legal_entities')->insert(['id' => $id, 'country' => $country, 'legal_name' => "Example {$country}"]);
            DB::table('odoo_scopes')->insert(['id' => $id, 'account_id' => 5, 'database_id' => 1, 'company_id' => $id, 'legal_entity_id' => $id, 'storefront_country' => $country]);
        }
        $this->odoo->scopes = array_map(static fn (int $id, string $country): OdooScope => new OdooScope(id: $id, installation: 'shop', accountId: 5, database: 'books', companyId: $id, legalEntityId: $id, storefrontCountry: $country), [1, 2], ['SA', 'KW']);
        DB::table('admins')->insert(['id' => 40, 'name' => 'Hand', 'email' => 'hand@example.test', 'admin_role_id' => 4]);
        $this->giveCountries(adminId: 40, countries: ['KW']);
        $this->switchStaffScopesOn();
        $this->actingAs(Admin::findOrFail(40), 'admin');
        $saudi = TradeQuestion::create(['label' => 'Of the Saudi shop'] + $this->row(kind: 'tie', reason: 'nothing_here_has_its_code'));
        $own = TradeQuestion::create(['scope_id' => 2, 'label' => 'Of their own shop'] + $this->row(kind: 'tie', reason: 'nothing_here_has_its_code'));
        $this->lamp();
        DB::table('products')->update(['storefront_country' => 'SA']);

        $this->get(route('admin.accounting.odoo.trade.index'))->assertOk()->assertSee('Of their own shop')->assertDontSee('Of the Saudi shop');
        $this->get(route('admin.accounting.odoo.trade.index', ['scope' => 1]))->assertNotFound();
        foreach ([[1, $saudi], [2, $saudi]] as [$scope, $question]) {
            $this->post(route('admin.accounting.odoo.trade.decide', ['question' => $question->id, 'scope' => $scope]), ['seen' => $question->fingerprint, 'answer' => 'apart'])->assertNotFound();
        }
        $this->post(route('admin.accounting.odoo.trade.tie', ['question' => $own->id, 'scope' => 2]), ['seen' => $own->fingerprint, 'number' => 1])->assertRedirect();
        $this->assertToastContains(translate('odoo_trade_no_it_is_not_there'));
        $this->post(route('admin.accounting.odoo.trade.decide', ['question' => $own->id, 'scope' => 2]), ['seen' => $own->fingerprint, 'answer' => 'apart'])->assertRedirect();
        $this->assertSame([TradeQuestion::OPEN, TradeQuestion::DECIDED], [$saudi->fresh()->state, $own->fresh()->state]);
        Schema::dropIfExists('legal_entities');
    }

    public function test_units_are_read_and_tied(): void
    {
        $this->odoo->put(model: 'uom.uom', values: ['name' => 'Kilogram', 'factor' => '1', 'parent_path' => '12/'], id: 12);

        $this->post(route('admin.accounting.odoo.trade.units.read', ['scope' => 1]))->assertRedirect();
        $this->assertSame('Kilogram', TradeUnit::where('remote_id', 12)->sole()->name);
        $this->get(route('admin.accounting.odoo.trade.units'))->assertOk()->assertSee('Kilogram');
        $this->post(route('admin.accounting.odoo.trade.units.tie', ['scope' => 1]), ['unit' => 'kg', 'remote' => 12])->assertRedirect();
        $this->assertSame(12, $this->odoo->remoteOf(scope: $this->scope, local: new LocalRef(type: 'unit', id: 'kg'), model: 'uom.uom')->id);
    }

    public function test_every_reason_the_code_names_has_its_words(): void
    {
        $unknown = TradeWords::why('a reason nobody wrote');
        $code = implode('', array_map(file_get_contents(...), glob(app_path('Services/Odoo/Trade/{Catalogue,Prices,Partners}/*.php'), GLOB_BRACE)));
        preg_match_all("/'((?:a|an|another|both|finer|it|its|no|nobody|nothing|odoo|one|several|the)_[a-z_]{8,})'/", $code, $found);
        $this->assertGreaterThan(30, count(array_unique($found[1])));
        $without = array_filter(array_unique($found[1]), static fn (string $reason): bool => TradeWords::why($reason) === $unknown);

        $this->assertSame([], array_values($without));
    }

    public function test_every_address_asks_for_the_sign_in_and_the_permission(): void
    {
        $addresses = collect(Route::getRoutes()->getRoutes())->filter(static fn ($route): bool => str_starts_with((string) $route->getName(), 'admin.accounting.odoo.trade.'));

        $this->assertCount(9, $addresses);
        foreach ($addresses as $address) {
            $this->assertContains('admin', $address->middleware());
            $this->assertContains('module:operational_costs', $address->middleware());
        }
    }

    /** @param list<string> $codes */
    private function articleThere(array $codes): RemoteRef
    {
        $template = $this->odoo->put(model: 'product.template', values: ['name' => 'Article there', 'sale_ok' => true, 'weight' => '0']);
        foreach ($codes as $code) {
            $this->odoo->put(model: 'product.product', values: ['product_tmpl_id' => [$template->id, 'Article'], 'default_code' => $code, 'barcode' => false, 'display_name' => "Kind {$code}"]);
        }

        return $template;
    }

    /** @param array<string, mixed> $details @return array<string, mixed> */
    private function row(string $kind, string $reason, array $details = []): array
    {
        return ['scope_id' => 1, 'domain' => OdooDomain::Catalogue->value, 'kind' => $kind, 'model' => 'product.template', 'remote_id' => 70, 'local_type' => '', 'local_id' => '', 'local_line' => '', 'label' => 'Lamp', 'reason' => $reason, 'details' => $details, 'fingerprint' => sha1($reason), 'state' => 'open'];
    }
}
