<?php

namespace Tests\Feature\Odoo\Taxes;

use App\Models\OdooTaxKindWithoutALine;
use App\Models\OdooTaxPartySeat;
use App\Models\Supplier;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Taxes\Who\PartySeats;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsTaxFiles;
use Tests\Support\Odoo\OdooOfTheTaxTests;

class WhereASupplierIsAndWhatHasNoLineTest extends AdminPagesTestCase
{
    use BuildsTaxFiles;

    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_11_27_100000_create_legal_entities_table.php'))->up();
        $this->buildTaxTables();
        $this->turnLegalEntitiesOn();
        (require database_path('installation-tables/2026_08_09_700001_create_suppliers_table.php'))->up();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('sellers');
        Schema::dropIfExists('legal_entities');
        parent::tearDown();
    }

    public function test_the_country_of_a_supplier_is_written_in_its_form_and_changed_and_taken_back(): void
    {
        $this->post(route('admin.marketplace.suppliers.store'), ['name' => 'Cloud Ltd', 'seat_country' => 'YY'])->assertRedirect();
        $supplier = Supplier::query()->sole();
        $this->assertSame('YY', $this->seatOf($supplier));

        $this->put(route('admin.marketplace.suppliers.update', $supplier->id), ['name' => 'Cloud Ltd'])->assertRedirect();
        $this->assertSame('YY', $this->seatOf($supplier), 'a form that does not ask changes nothing');
        $this->put(route('admin.marketplace.suppliers.update', $supplier->id), ['name' => 'Cloud Ltd', 'seat_country' => 'yy1'])->assertSessionHasErrors('seat_country');
        $this->get(route('admin.marketplace.suppliers.index'))->assertOk()->assertSee(translate('tax_country_of_the_supplier'))->assertSee('value="YY"', false);

        $this->put(route('admin.marketplace.suppliers.update', $supplier->id), ['name' => 'Cloud Ltd', 'seat_country' => ''])->assertRedirect();
        $this->assertNull($this->seatOf($supplier));
    }

    public function test_the_suppliers_stand_as_they_did_while_the_table_is_not_there(): void
    {
        Schema::drop('odoo_tax_party_seats');
        $this->post(route('admin.marketplace.suppliers.store'), ['name' => 'Cloud Ltd', 'seat_country' => 'YY'])->assertRedirect();
        $this->get(route('admin.marketplace.suppliers.index'))->assertOk()->assertSee('Cloud Ltd')->assertDontSee(translate('tax_country_of_the_supplier'));
    }

    public function test_the_country_of_a_seller_is_written_from_the_page_of_the_shop(): void
    {
        Schema::create('sellers', static function (Blueprint $table): void {
            $table->id();
            $table->string('f_name')->nullable();
            $table->softDeletes();
        });
        $this->post(route('admin.accounting.odoo.taxes.who.seat', 404), ['seat_country' => 'YY'])->assertNotFound();
        DB::table('sellers')->insert(['id' => 31, 'f_name' => 'Hand']);
        $this->post(route('admin.accounting.odoo.taxes.who.seat', 31), ['seat_country' => 'YY'])->assertRedirect();
        $this->assertSame('YY', app(PartySeats::class)->countryOf(party: OdooTaxPartySeat::SELLER, partyId: 31));
        $this->assertNull(app(PartySeats::class)->countryOf(party: OdooTaxPartySeat::SUPPLIER, partyId: 31));
    }

    public function test_a_person_says_on_the_rule_that_its_kind_has_no_line_and_a_rate_is_not_asked(): void
    {
        $entity = $this->registerEntity('AE')->id;
        $scope = new OdooScope(id: 5, installation: 'here', accountId: 9, database: 'books', companyId: 3, legalEntityId: $entity);
        $this->app->instance(ReadsOdoo::class, new OdooOfTheTaxTests());
        $this->mock(Scopes::class)->shouldReceive('openFor')->andReturn([$scope]);
        $exempt = $this->taxRule(['legal_entity_id' => $entity, 'country' => 'AE', 'treatment' => 'exempt', 'rate' => null]);
        $ordinary = $this->taxRule(['legal_entity_id' => $entity, 'country' => 'AE']);

        $this->get(route('admin.accounting.odoo.taxes.rule', $ordinary->id))->assertOk()->assertDontSee(translate('tax_say_it_has_no_line'));
        $this->get(route('admin.accounting.odoo.taxes.rule', $exempt->id))->assertOk()->assertSee(translate('tax_say_it_has_no_line'));
        $this->post(route('admin.accounting.odoo.taxes.rule.no-line', $ordinary->id), ['scope' => 5, 'has_none' => 1])->assertRedirect();
        $this->post(route('admin.accounting.odoo.taxes.rule.no-line', $exempt->id), ['scope' => 6, 'has_none' => 1])->assertNotFound();
        $this->assertSame(0, OdooTaxKindWithoutALine::query()->count());

        $this->post(route('admin.accounting.odoo.taxes.rule.no-line', $exempt->id), ['scope' => 5, 'has_none' => 1])->assertRedirect();
        $this->get(route('admin.accounting.odoo.taxes.rule', $exempt->id))->assertOk()->assertSee(translate('tax_kind_has_a_line_after_all'));
        $this->post(route('admin.accounting.odoo.taxes.rule.no-line', $exempt->id), ['scope' => 5, 'has_none' => 0])->assertRedirect();
        $this->assertSame(0, OdooTaxKindWithoutALine::query()->count());
    }

    public function test_the_tables_are_not_dropped_while_something_was_said(): void
    {
        $migration = require database_path('migrations/2027_07_08_100300_say_where_a_supplier_is_and_what_needs_no_tax_line.php');
        OdooTaxPartySeat::query()->create(['party' => OdooTaxPartySeat::SUPPLIER, 'party_id' => 1, 'country' => 'YY', 'written_by' => 1]);
        try {
            $migration->down();
            $this->fail('the table was dropped');
        } catch (RuntimeException) {
            $this->assertSame(1, OdooTaxPartySeat::query()->count());
        }
        OdooTaxPartySeat::query()->delete();
        $migration->down();
        $this->assertFalse(Schema::hasTable('odoo_tax_party_seats'));
    }

    private function seatOf(Supplier $supplier): ?string
    {
        return app(PartySeats::class)->countryOf(party: OdooTaxPartySeat::SUPPLIER, partyId: $supplier->id);
    }
}
