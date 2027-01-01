<?php

namespace Tests\Feature\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooLink;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\Outbox;
use App\Services\Odoo\Engine\WriteRegister;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\Odoo\OdooInATable;
use Tests\Support\Odoo\OnePartner;

/** Several processes at the same instant, against a real MySQL or MariaDB: one record in Odoo, whatever they try. */
class TwoAtOnceTest extends OdooEngineTestCase
{
    private OdooScope $scope;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }
        OdooInATable::build();
        $this->app->tag([OnePartner::class], [WriteRegister::TAG, Outbox::TELLERS]);
        $this->app->instance('test.writes', new OnePartner());
        $this->scope = $this->scope();
        $this->setOdooPolicy($this->scope, OdooDomain::Partners, SyncDirection::ToOdoo);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(OdooInATable::TABLE);
        parent::tearDown();
    }

    public function test_one_write_by_five_processes_is_one_record(): void
    {
        $this->assertNoneFailed(ConcurrentRunner::run('odoo_engine.tell', array_fill(0, 5, ['host' => self::ODOO_HOST, 'scope' => $this->scope->id])));
        $this->assertSame([1, 1], [DB::table(OdooInATable::TABLE)->count(), OdooLink::query()->count()]);
    }

    public function test_one_write_whose_answer_every_process_loses_is_one_record(): void
    {
        $this->assertNoneFailed(ConcurrentRunner::run('odoo_engine.tell', array_fill(0, 5, ['host' => self::ODOO_HOST, 'scope' => $this->scope->id, 'lose_the_answer' => true])));
        $this->assertSame(1, DB::table(OdooInATable::TABLE)->count());
    }

    public function test_an_outbox_worked_by_four_processes_tells_each_event_once(): void
    {
        foreach (range(1, 12) as $id) {
            app(ShopOutbox::class)->record(new ShopEvent(domain: OdooDomain::Partners, name: 'customer.changed', of: new LocalRef('customer', (string) $id), orderedBy: 'group:' . $id % 3));
        }
        $this->assertNoneFailed(ConcurrentRunner::run('odoo_engine.tell', array_fill(0, 4, ['host' => self::ODOO_HOST])));
        $this->assertSame(12, OdooEvent::query()->where('state', OdooEvent::TOLD)->count());
        $this->assertSame(12, DB::table(OdooInATable::TABLE)->count());
        foreach ([0, 1, 2] as $group) {
            $told = OdooEvent::query()->where('ordered_by', 'group:' . $group)->orderBy('id')->pluck('id', 'local_id');
            $made = DB::table(OdooInATable::TABLE)->orderBy('id')->pluck('held')->map(static fn (string $held): string => str_replace('Customer ', '', json_decode($held, true)['name']))
                ->filter(static fn (string $id): bool => isset($told[$id]))->values()->all();
            $this->assertSame($told->keys()->map(strval(...))->all(), $made);
        }
    }

    /** @param list<array<string, mixed>> $reports */
    private function assertNoneFailed(array $reports): void
    {
        $this->assertSame([], array_values(array_filter($reports, static fn (array $report): bool => !$report['ok'])));
    }
}
