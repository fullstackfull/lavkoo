<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\OdooDomain;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Odoo\OdooPolicy;
use App\Services\Odoo\Documents\Choices\ChoicesOfAScope;
use App\Services\Odoo\Documents\Choices\DocumentChoices;
use App\Services\Odoo\Documents\DocumentWaits;
use DOMAttr;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsLegalEntityWorld;
use Tests\Support\BuildsOdooDocuments;
use Tests\Support\BuildsStaffScopeWorld;

/** The page where the owner answers what the books leave open. */
class TheChoicesOfTheBooksTest extends AdminPagesTestCase
{
    use BuildsAuditLogTable;
    use BuildsLegalEntityWorld;
    use BuildsOdooDocuments, BuildsStaffScopeWorld {
        BuildsOdooDocuments::columnsOf insteadof BuildsStaffScopeWorld;
    }

    private const RESTRICTED = 71;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooSchema();
        $this->buildOdooEngine();
        $this->buildAuditLogTable();
        Schema::dropIfExists('sellers');
        Schema::create('sellers', static function (Blueprint $table): void {
            $table->id();
            $table->string('f_name');
            $table->string('l_name');
            $table->softDeletes();
        });
        DB::table('sellers')->insert(['id' => 8, 'f_name' => 'S', 'l_name' => 'H']);
        $this->connectTo(isSeventeen: false);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('legal_entities');
        Schema::dropIfExists('sellers');
        parent::tearDown();
    }

    protected function middlewareToDisable(): array
    {
        return array_values(array_diff(parent::middlewareToDisable(), [ModulePermissionMiddleware::class]));
    }

    public function test_opening_it_chooses_nothing(): void
    {
        $before = DB::table('odoo_policies')->get()->toArray();

        $this->get(route('admin.accounting.odoo.documents.choices.index'))->assertOk()->assertSee(translate('odoo_choice_nothing_saved_yet'));

        $this->assertEquals($before, DB::table('odoo_policies')->get()->toArray());
        $this->assertWaitsFor(DocumentWaits::SELLER_POLICY_NOT_SET, fn (): string => $this->choices()->ofSeller($this->scope, 8));
        foreach (array_keys(DocumentChoices::DOMAIN_OF) as $question) {
            $this->assertWaitsFor(DocumentWaits::CHOICE_NOT_MADE, fn (): string => $this->choices()->of($this->scope, $question));
        }
    }

    public function test_one_answer_can_be_saved_while_every_other_question_stays_open(): void
    {
        $page = $this->get(route('admin.accounting.odoo.documents.choices.index'))->assertOk()->getContent();
        $shown = new DOMXPath(tap(new DOMDocument(), static fn (DOMDocument $document) => @$document->loadHTML($page)));
        foreach (DocumentChoices::ANSWERS as $question => $answers) {
            $offered = array_map(static fn (DOMAttr $value): string => $value->value, [...$shown->query("//select[@name='{$question}']/option/@value")]);
            $this->assertSame(['', ...$answers], $offered, $question);
            $this->assertCount(0, $shown->query("//select[@name='{$question}']/option[@selected]"), $question);
        }

        $this->save(['seller_sales' => '', 'points' => '', 'riders' => '', 'cost_of_goods' => '', 'gifts' => 'marketing']);

        $this->assertSame('marketing', $this->choices()->of($this->scope, DocumentChoices::GIFTS));
        $this->assertWaitsFor(DocumentWaits::SELLER_POLICY_NOT_SET, fn (): string => $this->choices()->ofSeller($this->scope, 8));
        $this->assertWaitsFor(DocumentWaits::CHOICE_NOT_MADE, fn (): string => $this->choices()->of($this->scope, DocumentChoices::RIDERS));
    }

    public function test_what_is_saved_is_in_force_and_leaves_every_other_setting_as_it_was(): void
    {
        $this->save([
            'seller_sales' => 'principal', 'points' => 'when_earned', 'point_worth' => '0.005', 'gifts' => 'marketing', 'riders' => 'wage', 'cost_of_goods' => 'stock',
            'entry_journal' => 9, 'account_cash_box' => 501, 'seller_goods_tax' => 'number', 'seller_goods_tax_id' => 44,
        ])->assertSessionHasNoErrors();

        $this->assertSame('principal', $this->choices()->ofSeller($this->scope, 8));
        $this->assertSame(['when_earned', '0.005', 'wage', 501], [$this->choices()->of($this->scope, 'points'), $this->choices()->worthOfAPoint($this->scope), $this->choices()->of($this->scope, 'riders'), $this->choices()->account($this->scope, 'cash_box')]);
        $this->assertSame([7, 21, [44]], [$this->kept(OdooDomain::Invoicing)['sale_journal'], $this->kept(OdooDomain::Payments)['journal']['cash_on_delivery'], $this->kept(OdooDomain::Commissions)['seller_goods_taxes']]);
        $this->assertGreaterThan(0, AuditLog::query()->where('action', 'odoo.document_choices_saved')->count());
        $this->get(route('admin.accounting.odoo.documents.choices.index'))->assertOk()->assertDontSee(translate('odoo_choice_nothing_saved_yet'))->assertSee('value="501"', escape: false);

        $this->save(['seller_sales' => 'principal', 'riders' => ''])->assertSessionHasNoErrors();
        $this->assertWaitsFor(DocumentWaits::CHOICE_NOT_MADE, fn (): string => $this->choices()->of($this->scope, 'riders'));
    }

    public function test_one_seller_may_be_another_matter(): void
    {
        $this->save(['seller_sales' => 'principal', 'another_seller' => 8, 'another_sells' => 'agent'])->assertSessionHasNoErrors();
        $this->assertSame(['agent', 'principal'], [$this->choices()->ofSeller($this->scope, 8), $this->choices()->ofSeller($this->scope, 9)]);
        $this->get(route('admin.accounting.odoo.documents.choices.index'))->assertOk()->assertSee('of_seller[8]', escape: false);

        $this->save(['seller_sales' => 'principal', 'of_seller' => [8 => '']])->assertSessionHasNoErrors();
        $this->assertSame('principal', $this->choices()->ofSeller($this->scope, 8));
    }

    public function test_an_older_page_undoes_nothing_and_a_wrong_answer_is_not_kept(): void
    {
        $old = $this->version();
        $this->save(['riders' => 'wage']);

        $this->save(['riders' => 'service'], version: $old)->assertSessionHasErrors('version');
        $this->save(['riders' => 'whatever'])->assertSessionHasErrors('riders');
        $this->save(['points' => 'when_earned'])->assertSessionHasErrors('point_worth');
        $this->save(['another_seller' => 999, 'another_sells' => 'agent'])->assertSessionHasErrors('another_seller');

        $this->assertSame('wage', $this->choices()->of($this->scope, 'riders'));
    }

    public function test_the_names_are_read_when_somebody_asks_and_the_page_asks_nothing(): void
    {
        $this->odoo->put('account.account', ['display_name' => '501 The box', 'company_ids' => 1], 501);
        $this->odoo->put('account.journal', ['name' => 'Diary', 'type' => 'general', 'company_id' => 1], 9);
        $page = route('admin.accounting.odoo.documents.choices.index');
        $this->get($page)->assertOk()->assertDontSee('501 The box');

        $this->post(route('admin.accounting.odoo.documents.choices.names', $this->scope->id))->assertRedirect();

        $this->get($page)->assertSee('501 The box')->assertSee('Diary');
        $this->assertSame([], $this->sent());
    }

    public function test_an_employee_without_the_module_or_of_another_country_chooses_nothing(): void
    {
        $before = DB::table('odoo_policies')->get()->toArray();
        $this->actingAs(Admin::query()->findOrFail(4), 'admin');
        $this->save(['riders' => 'wage']);
        $this->assertEquals($before, DB::table('odoo_policies')->get()->toArray());

        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        $this->runStaffScopeMigration();
        (require database_path('migrations/2026_11_27_100000_create_legal_entities_table.php'))->up();
        $this->assertSame([1, 2], [$this->registerEntity('SA')->id, $this->registerEntity('KW')->id]);
        DB::table('admins')->insert(['id' => self::RESTRICTED, 'name' => 'Hand', 'email' => 'hand@example.test', 'admin_role_id' => 5]);
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::RESTRICTED, countries: ['KW']);
        $this->actingAs(Admin::query()->findOrFail(self::RESTRICTED), 'admin');
        $this->get(route('admin.accounting.odoo.documents.choices.index', ['scope' => $this->scope->id]))->assertNotFound();
        $this->save(['riders' => 'wage'])->assertNotFound();
        $this->post(route('admin.accounting.odoo.documents.choices.names', $this->scope->id))->assertNotFound();
        $this->assertEquals($before, DB::table('odoo_policies')->get()->toArray());

        $this->giveCountries(adminId: self::RESTRICTED, countries: ['SA']);
        $this->get(route('admin.accounting.odoo.documents.choices.index'))->assertOk();
        $this->save(['riders' => 'wage'])->assertSessionHasNoErrors();
        $this->assertSame('wage', $this->choices()->of($this->scope, 'riders'));
    }

    public function test_it_opens_before_the_tables_are_there(): void
    {
        Schema::drop('odoo_scopes');

        $this->get(route('admin.accounting.odoo.documents.choices.index'))->assertOk()->assertSee(translate('no_connection_with_odoo_yet'));
    }

    /** @param array<string, mixed> $answers */
    private function save(array $answers, ?string $version = null): TestResponse
    {
        return $this->post(route('admin.accounting.odoo.documents.choices.save'), $answers + ['scope' => $this->scope->id, 'version' => $version ?? $this->version()]);
    }

    private function version(): string
    {
        return app(ChoicesOfAScope::class)->version(scope: $this->scope);
    }

    /** As the next request or job reads them. */
    private function choices(): DocumentChoices
    {
        $this->app->forgetScopedInstances();

        return app(DocumentChoices::class);
    }

    private function kept(OdooDomain $domain): array
    {
        return OdooPolicy::query()->where('scope_id', $this->scope->id)->where('domain', $domain->value)->sole()->settings;
    }

    private function assertWaitsFor(string $reason, callable $ask): void
    {
        try {
            $ask();
            $this->fail('it was answered');
        } catch (DocumentWaits $because) {
            $this->assertSame($reason, $because->reason);
        }
    }
}
