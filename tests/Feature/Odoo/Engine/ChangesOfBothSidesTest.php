<?php

namespace Tests\Feature\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooConflict;
use App\Models\SalesChannelAccount;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\WeighsChanges;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\WeighedChanges;
use App\Services\Odoo\Engine\AlreadyTied;

class ChangesOfBothSidesTest extends OdooEngineTestCase
{
    private OdooScope $scope;

    private LocalRef $local;

    private RemoteRef $remote;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scope = $this->scope();
        [$this->local, $this->remote] = [new LocalRef('customer', '7'), new RemoteRef('res.partner', 70)];
        $this->setOdooPolicy($this->scope, OdooDomain::Partners, SyncDirection::Both);
        app(LinkBook::class)->tie($this->scope, $this->local, $this->remote, ['name' => 'A', 'credit_limit' => '10.5', 'parent_id' => [3, 'Old name']]);
    }

    private function weigh(array $here, array $there): WeighedChanges
    {
        return app(WeighsChanges::class)->weigh($this->scope, OdooDomain::Partners, $this->local, $this->remote, $here, $there);
    }

    public function test_an_echo_is_no_change_however_it_is_spelled(): void
    {
        $this->assertTrue($this->weigh(['name' => 'A', 'credit_limit' => '10.500', 'parent_id' => 3, 'email' => null], ['name' => 'A', 'credit_limit' => '10.5', 'parent_id' => [3, 'New name'], 'email' => false])->isNothing());
    }

    public function test_each_side_brings_the_fields_it_alone_changed(): void
    {
        $weighed = $this->weigh(['name' => 'B', 'credit_limit' => '10.5'], ['name' => 'A', 'credit_limit' => '99']);
        $this->assertEquals(new WeighedChanges(take: ['credit_limit' => '99'], tell: ['name' => 'B'], inConflict: []), $weighed);
    }

    public function test_a_field_changed_on_both_goes_to_the_named_side_or_to_a_person(): void
    {
        $this->assertSame(['name'], $this->weigh(['name' => 'B'], ['name' => 'C'])->inConflict);
        $this->weigh(['name' => 'B'], ['name' => 'C']);
        $conflict = OdooConflict::query()->sole();
        $this->assertSame(['B', 'C', 'A', 'open'], [$conflict->here, $conflict->there, $conflict->agreed, $conflict->state]);

        $conflict->update(['state' => 'odoo']);
        $this->assertSame(['name' => 'C'], $this->weigh(['name' => 'B'], ['name' => 'C'])->take);
        // The decision was between those two values. Another one is a question of its own.
        $this->assertSame(['name'], $this->weigh(['name' => 'B'], ['name' => 'D'])->inConflict);

        $this->setOdooPolicy($this->scope, OdooDomain::Partners, SyncDirection::Both, ['fields' => ['name' => ['decides' => 'shop']]]);
        $this->assertSame(['name' => 'B'], $this->weigh(['name' => 'B'], ['name' => 'D'])->tell);
    }

    public function test_a_direction_that_is_closed_carries_nothing(): void
    {
        $this->setOdooPolicy($this->scope, OdooDomain::Partners, SyncDirection::Both, ['fields' => ['name' => ['direction' => 'from_odoo']]]);
        $this->assertTrue($this->weigh(['name' => 'B'], ['name' => 'A'])->isNothing());
    }

    public function test_a_second_tie_of_either_side_is_refused(): void
    {
        app(LinkBook::class)->tie($this->scope, $this->local, $this->remote, ['name' => 'Z']);
        $this->assertSame('Z', app(LinkBook::class)->lastAgreed($this->scope, $this->local, 'res.partner')['name']);
        foreach ([[new LocalRef('customer', '8'), $this->remote], [$this->local, new RemoteRef('res.partner', 71)]] as [$local, $remote]) {
            try {
                app(LinkBook::class)->tie($this->scope, $local, $remote);
                $this->fail('It was tied a second time.');
            } catch (AlreadyTied) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_reference_names_the_shop_and_fits(): void
    {
        $names = app(NamesReferences::class);
        $order = new LocalRef('order', '100', version: 'a');
        $second = $this->openOdooScope(SalesChannelAccount::query()->withoutGlobalScopes()->findOrFail($this->scope->accountId), country: 'AE');

        $this->assertMatchesRegularExpression('/^[A-Z2-9]{5}-1-ORDER-100$/', $names->referenceOf($this->scope, $order));
        $this->assertNotSame($names->referenceOf($this->scope, $order), $names->referenceOf($second, $order));
        $this->assertSame($names->referenceOf($this->scope, $this->local), $names->referenceOf($second, $this->local));
        $this->assertSame($names->referenceOf($this->scope, $order), $names->referenceOf($this->scope, new LocalRef('order', '100', version: 'b')));
        $long = $names->referenceOf($this->scope, new LocalRef('channel_order', str_repeat('9', 60)), longest: 32);
        $this->assertLessThanOrEqual(32, strlen($long));
    }
}
