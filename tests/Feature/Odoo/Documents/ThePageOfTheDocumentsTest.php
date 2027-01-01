<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\OdooDomain;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\OdooDocument;
use App\Models\Odoo\OdooInstallation;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Documents\Desk\DocumentWords;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\SalesChannels\Exceptions\ChannelUnavailableException;
use App\Services\Staff\StaffCountryScope;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsLegalEntityWorld;
use Tests\Support\BuildsOdooDocuments;
use Tests\Support\BuildsStaffScopeWorld;

class ThePageOfTheDocumentsTest extends AdminPagesTestCase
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
        (require database_path('migrations/2027_07_04_100000_create_the_odoo_documents.php'))->up();
        $this->buildAuditLogTable();
        $this->connectTo(isSeventeen: false);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('legal_entities');
        parent::tearDown();
    }

    protected function middlewareToDisable(): array
    {
        return array_values(array_diff(parent::middlewareToDisable(), [ModulePermissionMiddleware::class]));
    }

    public function test_it_says_how_many_wait_and_why(): void
    {
        $this->document(['ref_id' => '100', 'state' => 'waiting', 'reason' => DocumentWaits::NO_JOURNAL]);
        $this->document(['ref_id' => '101', 'state' => 'waiting', 'reason' => 'a_word_nobody_wrote', 'reason_about' => 'x:7']);
        $this->document(['ref_id' => '102', 'state' => 'posted', 'number' => 'INV/2027/00007', 'currency' => 'KWD', 'amount_told' => '1.235', 'amount_total' => '1.235']);

        $this->get(route('admin.accounting.odoo.documents.index'))->assertOk()
            ->assertSee(DocumentWords::reason(DocumentWaits::NO_JOURNAL))->assertSee('a_word_nobody_wrote')->assertSee('x:7')->assertSee('INV/2027/00007')->assertSee('KWD 1.235');
        $this->get(route('admin.accounting.odoo.documents.index', ['reason' => DocumentWaits::NO_JOURNAL]))->assertOk()->assertSee('#100')->assertDontSee('INV/2027/00007');
        $this->get(route('admin.accounting.odoo.documents.index', ['state' => 'posted']))->assertOk()->assertSee('INV/2027/00007')->assertDontSee('#100');
    }

    public function test_it_opens_before_the_tables_are_there_and_while_odoo_is_off(): void
    {
        $this->document(['state' => 'waiting']);
        OdooInstallation::query()->update(['is_on' => false]);
        $this->get(route('admin.accounting.odoo.documents.index'))->assertOk()->assertSee(translate('odoo_documents_are_off'))->assertDontSee(translate('odoo_ask_about_it_again'));
        $this->post(route('admin.accounting.odoo.documents.ask-again', 1))->assertRedirect();
        $this->assertSame(0, DB::table('odoo_events')->count());

        Schema::drop('odoo_documents');
        $this->get(route('admin.accounting.odoo.documents.index'))->assertOk()->assertSee(translate('odoo_no_documents_here'));
    }

    public function test_what_waits_is_asked_again_and_what_is_posted_is_not(): void
    {
        $waits = $this->document(['state' => 'waiting', 'reason' => DocumentWaits::NO_JOURNAL]);
        $posted = $this->document(['ref_id' => '102', 'state' => 'posted']);

        $this->post(route('admin.accounting.odoo.documents.ask-again', $posted))->assertRedirect();
        $this->assertSame(0, DB::table('odoo_events')->count());
        $this->post(route('admin.accounting.odoo.documents.ask-again', $waits))->assertRedirect();
        $this->assertGreaterThan(0, DB::table('odoo_events')->count());
        $this->assertSame([], $this->sent(), 'a request of a browser writes nothing into Odoo');
    }

    public function test_an_employee_without_the_module_sees_and_does_nothing(): void
    {
        $document = $this->document(['state' => 'waiting', 'number' => 'INV/9']);
        $this->actingAs(Admin::query()->findOrFail(4), 'admin');

        $this->assertStringNotContainsString('INV/9', (string) $this->get(route('admin.accounting.odoo.documents.index'))->getContent());
        $this->post(route('admin.accounting.odoo.documents.ask-again', $document));
        $this->assertSame(0, DB::table('odoo_events')->count());
    }

    public function test_an_employee_of_one_country_sees_no_document_of_another(): void
    {
        $this->document(['ref_id' => '100', 'number' => 'OURS/1', 'state' => 'posted', 'storefront_country' => 'SA']);
        $theirs = $this->document(['ref_id' => '200', 'number' => 'THEIRS/1', 'state' => 'posted', 'storefront_country' => 'KW', 'legal_entity_id' => 2, 'odoo_model' => 'account.move', 'odoo_id' => 57]);
        $this->setting(OdooDomain::Invoicing, 'copies', true);
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        $this->runStaffScopeMigration();
        (require database_path('migrations/2026_11_27_100000_create_legal_entities_table.php'))->up();
        $this->assertSame([1, 2], [$this->registerEntity('SA')->id, $this->registerEntity('KW')->id]);
        DB::table('admins')->insert(['id' => self::RESTRICTED, 'name' => 'Hand', 'email' => 'hand@example.test', 'admin_role_id' => 5]);
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::RESTRICTED, countries: ['SA']);
        $this->actingAs(Admin::query()->findOrFail(self::RESTRICTED), 'admin');
        $this->get(route('admin.accounting.odoo.documents.index'))->assertNotFound();

        // The shared guard lets nobody restricted in until it knows the page. The page holds by itself as well.
        $this->app->instance(ScopeIntegrationsToStaffCountries::class, new class {
            public function handle(Request $request, Closure $next): mixed
            {
                app(StaffCountryScope::class)->bind($request, $request->user('admin'));

                return $next($request);
            }
        });
        $this->get(route('admin.accounting.odoo.documents.index'))->assertOk()->assertSee('OURS/1')->assertDontSee('THEIRS/1');
        $this->post(route('admin.accounting.odoo.documents.copy', $theirs))->assertNotFound();
        $this->post(route('admin.accounting.odoo.documents.ask-again', $theirs))->assertNotFound();
        $this->assertSame(0, DB::table('odoo_events')->count());
    }

    public function test_a_copy_is_the_paper_of_odoo_and_is_given_only_where_it_was_allowed(): void
    {
        $invoice = $this->document(['state' => 'posted', 'odoo_model' => 'account.move', 'odoo_id' => 55]);
        $draft = $this->document(['ref_id' => '103', 'state' => 'draft', 'odoo_model' => 'account.move', 'odoo_id' => 56]);
        $odoo = $this->mock(ReadsOdoo::class);
        $odoo->shouldNotReceive('all');
        $this->post(route('admin.accounting.odoo.documents.copy', $invoice))->assertNotFound();
        $this->setting(OdooDomain::Invoicing, 'copies', true);
        $this->post(route('admin.accounting.odoo.documents.copy', $draft))->assertNotFound();

        $paper = static fn (mixed $file): RemoteRecord => new RemoteRecord(ref: new RemoteRef(model: 'account.move', id: 55), values: ['invoice_pdf_report_file' => $file]);
        $odoo->shouldReceive('one')->times(4)->andReturn($paper(false), $paper(base64_encode('<html>')), $paper(base64_encode('%PDF-1.7 made up')))->byDefault();
        $address = route('admin.accounting.odoo.documents.copy', $invoice);
        $this->post($address)->assertRedirect();
        $this->post($address)->assertRedirect();
        $this->assertSame(0, AuditLog::query()->where('action', 'odoo.documents.copy')->count());
        $copy = $this->post($address)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('%PDF-1.7 made up', $copy->getContent());
        $this->assertStringContainsString('no-store', (string) $copy->headers->get('Cache-Control'));
        $this->assertSame(1, AuditLog::query()->where('action', 'odoo.documents.copy')->count());

        $odoo->shouldReceive('one')->andThrow(new ChannelUnavailableException('odoo', 'cut'));
        $this->post($address)->assertRedirect();
    }

    public function test_every_reason_has_its_word(): void
    {
        foreach ((new ReflectionClass(DocumentWaits::class))->getConstants() as $reason) {
            $this->assertNotSame($reason, DocumentWords::reason($reason));
        }
    }

    /** @param array<string, mixed> $as */
    private function document(array $as = []): OdooDocument
    {
        return OdooDocument::query()->create($as + [
            'scope_id' => $this->scope->id, 'legal_entity_id' => 1, 'storefront_country' => 'SA', 'kind' => 'invoice', 'ref_type' => 'order', 'ref_id' => '100', 'state' => 'waiting',
            'currency' => 'SAR', 'amount_told' => '110',
        ]);
    }
}
