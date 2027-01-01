<?php

namespace Tests\Feature\Odoo\Trade;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\TradeQuestion;
use App\Models\ShippingAddress;
use App\Models\Supplier;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Trade\Partners\TellsPartners;
use App\Services\Privacy\ClosedAccounts;
use App\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsTradeWithOdoo;
use Tests\TestCase;

class PartnersGoBothWaysTest extends TestCase
{
    use BuildsTradeWithOdoo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTheTrade();
        DB::table('users')->insert(['id' => 5, 'f_name' => 'Example', 'l_name' => 'Buyer', 'name' => 'Example Buyer', 'email' => 'buyer@example.test', 'phone' => '+966500000001', 'wallet_balance' => 70]);
        $this->odoo->put(model: 'res.country', values: ['code' => 'KW'], id: 120);
    }

    public function test_somebody_who_bought_nothing_is_not_told(): void
    {
        $this->tellTheCustomer();
        $this->assertSame([], $this->odoo->writes);

        DB::table('orders')->insert(['id' => 1, 'customer_id' => '5', 'is_guest' => 0]);
        $this->tellTheCustomer();
        $this->assertSame([['name' => 'Example Buyer', 'customer_rank' => 1, 'ref' => 'SHOP-C1-CUSTOMER-5', 'company_id' => 1]], array_column($this->odoo->writes, 'values'));
    }

    public function test_a_customer_of_two_markets_is_one_partner_of_the_company(): void
    {
        $this->odoo->settings['every_customer'] = true;
        $this->tellTheCustomer();
        $this->scope = new OdooScope(id: 2, installation: 'shop', accountId: 5, database: 'books', companyId: 1, storefrontCountry: 'KW');
        $this->tellTheCustomer();

        $this->assertCount(1, $this->odoo->records['res.partner']);
        $this->assertNotNull($this->odoo->remoteOf(scope: $this->scope, local: TellsPartners::ofCustomer(5), model: 'res.partner'));
    }

    public function test_an_address_is_a_contact_under_its_customer(): void
    {
        $this->addressInKuwait();
        DB::table('orders')->insert(['id' => 1, 'customer_id' => '5', 'is_guest' => 0, 'shipping_address' => 8]);
        for ($time = 0; $time < 10; $time++) {
            $this->tell(domain: OdooDomain::Partners, name: TellsPartners::ADDRESS_CHANGED, type: 'customer_address', id: 8);
        }

        $this->assertCount(2, $this->odoo->records['res.partner']);
        [$parent, $address] = [array_key_first($this->odoo->records['res.partner']), array_values($this->odoo->records['res.partner'])[1]];
        $this->assertSame([$parent, 'delivery', 'Street 4', 'Salmiya', 120], [$address['parent_id'], $address['type'], $address['street'], $address['city'], $address['country_id']]);
        $this->assertArrayNotHasKey('zip', $address);
    }

    public function test_odoo_changes_an_address_and_a_name_but_never_how_somebody_signs_in(): void
    {
        $this->odoo->settings = ['every_customer' => true, 'names_from_odoo' => true, 'contact_of_customers' => true];
        $this->addressInKuwait();
        DB::table('orders')->insert(['id' => 1, 'customer_id' => '5', 'is_guest' => 0, 'shipping_address' => 8]);
        $this->tell(domain: OdooDomain::Partners, name: TellsPartners::ADDRESS_CHANGED, type: 'customer_address', id: 8);
        $customer = $this->remote('customer', 5);
        $address = $this->remote('customer_address', 8);
        $this->assertSame(InboundResult::Echo, $this->hear($customer));
        $this->odoo->edit(ref: $customer, values: ['name' => 'Another Name', 'email' => 'other@example.test', 'phone' => '+966500000009', 'active' => false]);
        $this->odoo->edit(ref: $address, values: ['street' => 'Street 5']);

        $this->assertSame(InboundResult::Updated, $this->hear($customer));
        $this->assertSame(InboundResult::Updated, $this->hear($address));

        $row = DB::table('users')->first();
        $this->assertSame(['Another', 'Name', 'buyer@example.test', '+966500000001', '70'], [$row->f_name, $row->l_name, $row->email, $row->phone, bcadd((string) $row->wallet_balance, '0', 0)]);
        $this->assertSame('Street 5', ShippingAddress::find(8)->address);
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_a_partner_of_odoo_never_becomes_a_customer(): void
    {
        $stranger = $this->odoo->put(model: 'res.partner', values: ['name' => 'Somebody', 'email' => 'somebody@example.test', 'supplier_rank' => 0]);

        $this->assertSame(InboundResult::OutOfScope, $this->hear($stranger));
        $this->assertSame([1, 0, 0], [DB::table('users')->count(), DB::table('suppliers')->count(), TradeQuestion::count()]);
    }

    public function test_an_account_that_was_closed_is_put_away_there_and_its_name_is_not_written_over(): void
    {
        $this->odoo->settings['every_customer'] = true;
        $this->tellTheCustomer();
        $partner = $this->remote('customer', 5);
        $this->odoo->events = [];

        User::find(5)->forceFill(['email' => 'closed-5' . ClosedAccounts::EMAIL_DOMAIN, 'f_name' => 'deleted', 'l_name' => ''])->save();
        $this->assertSame(['customer.gone'], array_column($this->odoo->events, 'name'));
        $this->tell(domain: OdooDomain::Partners, name: TellsPartners::CUSTOMER_GONE, type: 'customer', id: 5);

        $there = $this->odoo->records['res.partner'][$partner->id];
        $this->assertSame(['Example Buyer', false], [$there['name'], $there['active']]);
        $this->assertSame(InboundResult::OutOfScope, $this->hear($partner));
    }

    public function test_a_supplier_goes_both_ways_and_that_of_a_seller_goes_nowhere(): void
    {
        $supplier = Supplier::create(['name' => 'Lamp works', 'email' => 'lamps@example.test', 'status' => 'active']);
        Supplier::create(['name' => 'Of a seller', 'seller_id' => 3, 'status' => 'active']);
        $this->assertSame(['supplier.changed'], array_column($this->odoo->events, 'name'));
        $this->tellTheSupplier($supplier->id);
        $this->tellTheSupplier($supplier->id + 1);
        $this->assertCount(1, $this->odoo->records['res.partner']);
        $partner = $this->remote('supplier', $supplier->id);
        $this->assertSame(InboundResult::Echo, $this->hear($partner));

        $this->odoo->edit(ref: $partner, values: ['phone' => '+96522000000', 'active' => false]);
        $this->assertSame(InboundResult::Updated, $this->hear($partner));
        $this->assertSame(['+96522000000', 'inactive'], [$supplier->fresh()->phone, $supplier->fresh()->status]);
    }

    public function test_a_supplier_nobody_tied_is_proposed_and_one_like_ours_is_not_made_twice(): void
    {
        $this->odoo->settings['bring_in_suppliers'] = true;
        Supplier::create(['name' => 'Lamp works', 'tax_number' => 'TAX-1', 'status' => 'active']);
        $alike = $this->odoo->put(model: 'res.partner', values: ['name' => 'Lamp Works Company', 'vat' => 'TAX-1', 'supplier_rank' => 2]);
        $new = $this->odoo->put(model: 'res.partner', values: ['name' => 'Glass works', 'supplier_rank' => 1]);
        $ofAnother = $this->odoo->put(model: 'res.partner', values: ['name' => 'Elsewhere', 'supplier_rank' => 1, 'company_id' => [9, 'Other']]);

        $this->assertSame([InboundResult::NeedsTying, InboundResult::Created, InboundResult::OutOfScope], [$this->hear($alike), $this->hear($new), $this->hear($ofAnother)]);
        $this->assertSame(InboundResult::Echo, $this->hear($new));
        $this->assertSame(['Lamp works', 'Glass works'], Supplier::pluck('name')->all());
    }

    private function addressInKuwait(): void
    {
        DB::table('shipping_addresses')->insert(['id' => 8, 'customer_id' => '5', 'contact_person_name' => 'Example Buyer', 'address' => 'Street 4', 'city' => 'Salmiya', 'country' => 'Kuwait', 'phone' => '+96550000001']);
    }

    private function remote(string $type, int $id): RemoteRef
    {
        return $this->odoo->remoteOf(scope: $this->scope, local: new LocalRef(type: $type, id: (string) $id), model: 'res.partner');
    }

    private function tellTheCustomer(): void
    {
        $this->tell(domain: OdooDomain::Partners, name: TellsPartners::CUSTOMER_CHANGED, type: 'customer', id: 5);
    }

    private function tellTheSupplier(int $id): void
    {
        $this->tell(domain: OdooDomain::Partners, name: TellsPartners::SUPPLIER_CHANGED, type: 'supplier', id: $id);
    }
}
