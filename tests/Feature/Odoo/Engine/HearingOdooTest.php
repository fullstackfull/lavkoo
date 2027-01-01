<?php

namespace Tests\Feature\Odoo\Engine;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooCursor;
use App\Models\Odoo\OdooHeard;
use App\Models\Odoo\OdooStop;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Engine\Hearers;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\Engine\Health;
use App\Services\Odoo\Engine\PreviewRun;
use Closure;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Odoo\HearsAlone;

/** Every change in Odoo is taken in once, whatever second it was written in and wherever a reading was cut off. */
class HearingOdooTest extends OdooEngineTestCase
{
    use HearsAlone;

    /** @var list<int> */
    private array $taken = [];

    private ?Closure $onTake = null;

    protected function setUp(): void
    {
        parent::setUp();
        $take = function (RemoteRecord $record): InboundResult {
            $result = $this->onTake === null ? InboundResult::Updated : ($this->onTake)($record);
            $this->taken[] = $record->ref->id;

            return $result;
        };
        $this->app->instance('test.hearer', new class ($take) implements HearsOdoo {
            public function __construct(private readonly Closure $take)
            {
            }

            public function domain(): OdooDomain
            {
                return OdooDomain::Partners;
            }

            public function model(): string
            {
                return 'res.partner';
            }

            public function fields(OdooScope $scope): array
            {
                return ['name', 'email', 'child_ids'];
            }

            public function where(OdooScope $scope): array
            {
                return [['name', '!=', 'Not ours']];
            }

            public function alsoChangesWith(): array
            {
                return ['res.partner.bank:partner_id'];
            }

            public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
            {
                DB::table('odoo_trail')->insert(['what' => 'a careless part']);

                return $record->ref->id % 2 === 0 ? InboundResult::Created : InboundResult::NeedsTying;
            }

            public function take(OdooScope $scope, RemoteRecord $record): InboundResult
            {
                return ($this->take)($record);
            }
        });
        $this->onlyHears('test.hearer');
        $this->travelTo('2027-07-10 08:00:00 UTC');
    }

    private function open(int $batch = 100, OdooTransport $transport = OdooTransport::Json2): OdooScope
    {
        $scope = $this->scope($transport);
        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::FromOdoo, ['batch_size' => $batch]);

        return $scope;
    }

    private function partner(string $name, string $at, ?int $id = null, int $company = 1): int
    {
        $this->odoo->now = $at;

        return $this->odoo->put('res.partner', ['name' => $name, 'company_id' => $company], $id);
    }

    private function hearerOf(string $model): HearsOdoo
    {
        $hearer = $this->createStub(HearsOdoo::class);
        $hearer->method('domain')->willReturn(OdooDomain::Partners);
        $hearer->method('model')->willReturn($model);

        return $hearer;
    }

    private function hear(): array
    {
        $this->taken = [];

        return app(HearingRun::class)->run(evenIfNotDue: true);
    }

    public static function transports(): array
    {
        return ['JSON-2' => [OdooTransport::Json2], 'XML-RPC' => [OdooTransport::XmlRpc]];
    }

    #[DataProvider('transports')]
    public function test_many_records_of_one_second_are_each_taken_once_over_many_pages(OdooTransport $transport): void
    {
        $this->open(batch: 3, transport: $transport);
        foreach (range(1, 11) as $one) {
            $ids[] = $this->partner('P' . $one, sprintf('2027-07-10 07:00:00.%06d', 900000 - $one));
        }
        $ids[] = $this->partner('Later', '2027-07-10 07:00:01.000001');
        $this->partner('Of the other company', '2027-07-10 07:00:00.5', company: 2);
        $this->partner('Not ours', '2027-07-10 07:00:00.6');

        $this->assertSame(['updated' => 12], $this->hear());
        $this->assertEqualsCanonicalizing($ids, $this->taken);
        $this->assertSame(['as_before' => 12], $this->hear());
        $this->assertSame([], $this->taken);
    }

    public function test_a_reading_that_was_cut_off_goes_on_where_it_was(): void
    {
        $this->open(batch: 2);
        foreach (range(1, 6) as $one) {
            $this->partner('P' . $one, '2027-07-10 07:00:00.1');
        }
        $pages = 0;
        $this->odoo->beforeAnswer = function (string $model, string $method) use (&$pages): void {
            if ($model === 'res.partner' && $method === 'search_read' && ++$pages === 3) {
                throw new RuntimeException('the server was switched off');
            }
        };
        $this->hear();
        $first = $this->taken;
        $this->assertCount(4, $first);
        $this->assertNotNull(OdooCursor::query()->where('model', 'res.partner')->sole()->walk);
        $this->hear();
        $this->assertCount(2, $this->taken);
        $this->assertSame([], array_intersect($first, $this->taken));
    }

    public function test_a_change_while_it_reads_and_one_that_was_saved_late_are_not_missed(): void
    {
        $this->open(batch: 2);
        $first = $this->partner('A', '2027-07-10 07:00:00.1');
        $this->partner('B', '2027-07-10 07:30:00.1');
        $this->hear();
        // Begun before the last reading and saved after it: it carries the time it was begun.
        $late = $this->partner('Late', '2027-07-10 07:25:00.1');
        $this->partner('A again', '2027-07-10 07:31:00.1', $first);
        $this->assertSame(['updated' => 2, 'as_before' => 1], collect($this->hear())->sortKeysDesc()->all());
        $this->assertEqualsCanonicalizing([$late, $first], $this->taken);
    }

    public function test_a_line_that_changed_brings_its_document_and_the_daily_whole_what_no_date_tells(): void
    {
        $this->open();
        $id = $this->partner('A', '2027-07-01 07:00:00.1');
        $this->partner('B', '2027-07-10 07:59:00.1');
        $this->hear();
        $this->odoo->now = '2027-07-10 08:01:00.1';
        $line = $this->odoo->put('res.partner.bank', ['acc_number' => '1', 'partner_id' => $id, 'company_id' => 1]);
        $this->odoo->records['res.partner'][$id]['child_ids'] = [$line];
        $this->hear();
        $this->assertSame([$id], $this->taken);

        $this->odoo->records['res.partner'][$id]['child_ids'] = [];
        unset($this->odoo->records['res.partner.bank'][$line]);
        $this->hear();
        $this->assertSame([], $this->taken);
        $this->travel(25)->hours();
        $this->hear();
        $this->assertSame([$id], $this->taken);
    }

    public function test_one_that_fails_holds_up_no_other_and_is_tried_again(): void
    {
        $this->open();
        $bad = $this->partner('Bad', '2027-07-10 07:00:00.1');
        $good = $this->partner('Good', '2027-07-10 07:01:00.1');
        $isBroken = true;
        $this->onTake = function (RemoteRecord $record) use ($bad, &$isBroken): InboundResult {
            DB::table('odoo_trail')->insert(['what' => 'taken ' . $record->ref->id]);
            if ($isBroken && $record->ref->id === $bad) {
                throw new RuntimeException('broken');
            }

            return InboundResult::Updated;
        };
        $this->assertSame(['failed' => 1, 'updated' => 1], $this->hear());
        $this->assertSame(['taken ' . $good], DB::table('odoo_trail')->pluck('what')->all());
        $isBroken = false;
        $this->travel(10)->minutes();
        $this->hear();
        $this->assertSame([$bad], $this->taken);
        $this->assertSame(0, OdooHeard::query()->where('state', '!=', OdooHeard::TAKEN)->count());
    }

    public function test_what_is_not_read_is_not_gone(): void
    {
        $this->open();
        $id = $this->partner('A', '2027-07-10 07:00:00.1');
        $this->hear();
        $this->odoo->records['res.partner'] = [];
        $this->travel(25)->hours();
        $this->assertSame([], $this->hear());
        $this->assertSame([OdooHeard::TAKEN, $id], [OdooHeard::query()->sole()->state, OdooHeard::query()->sole()->remote_id]);
    }

    public function test_nothing_is_read_before_a_person_saw_the_preview_nor_while_it_is_stopped(): void
    {
        $scope = $this->open();
        $this->partner('A', '2027-07-10 07:00:00.1');
        $calls = count($this->odoo->calls);
        foreach ([['previewed_at' => null], ['starts_on' => null], ['direction' => 'to_odoo'], ['direction' => 'off']] as $closed) {
            $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::FromOdoo)->update($closed);
            $this->assertSame([], $this->hear());
        }
        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::FromOdoo);
        OdooStop::query()->create(['level' => 'domain', 'of' => 'partners']);
        $this->assertSame([], $this->hear());
        $this->assertCount($calls, $this->odoo->calls);
        $this->assertSame(0, OdooHeard::query()->count());
    }

    public function test_a_preview_counts_and_changes_nothing(): void
    {
        $scope = $this->open();
        foreach (range(1, 5) as $one) {
            $this->partner('P' . $one, '2027-07-10 07:00:00.1', $one);
        }
        $found = app(PreviewRun::class)->run($scope, OdooDomain::Partners);

        $this->assertSame([true, 5, ['needs_tying' => 3, 'created' => 2]], [$found['is_whole'], $found['read'], $found['results']]);
        $this->assertSame(['res.partner,2', 'res.partner,4'], $found['examples']['created']);
        $this->assertSame([0, 0, []], [DB::table('odoo_trail')->count(), OdooHeard::query()->count(), $this->taken]);
    }

    public function test_a_model_this_release_has_not_is_left_out_and_named_and_the_others_are_read(): void
    {
        $scope = $this->open();
        $this->app->instance('test.absent', $this->hearerOf('res.partner.category'));
        $this->onlyHears('test.absent', 'test.hearer');
        $this->partner('P1', '2027-07-10 07:00:00.1');

        $found = app(PreviewRun::class)->run($scope, OdooDomain::Partners);
        $this->assertSame([true, 1, ['res.partner.category']], [$found['is_whole'], $found['read'], $found['not_there']]);

        $this->assertSame(['updated' => 1], $this->hear());
        $absent = OdooCursor::query()->where('model', 'res.partner.category')->sole();
        $this->assertSame([HearingRun::NOT_THERE, null], [$absent->reason, $absent->claimed_at]);
        $this->assertSame(Health::WELL, app(Health::class)->of($scope)['partners']['state']);
    }

    public function test_an_incomplete_read_throws_and_never_ends_as_a_short_list(): void
    {
        $scope = $this->open();
        foreach (range(1, 5) as $one) {
            $this->partner('P' . $one, '2027-07-10 07:00:00.1');
        }
        $this->odoo->pageAtMost = 2;
        $this->assertStoppedBecause('odoo_read_was_incomplete', fn () => iterator_to_array(app(ReadsOdoo::class)->all($scope, 'res.partner', [], ['name']), false));
    }

    public function test_a_hearer_that_fails_takes_nothing_from_another_that_hears_the_same_model(): void
    {
        $scope = $this->open(batch: 3);
        $this->setOdooPolicy($scope, OdooDomain::Invoicing, SyncDirection::FromOdoo);
        $others = [];
        $isBroken = true;
        $other = $this->createStub(HearsOdoo::class);
        $other->method('domain')->willReturn(OdooDomain::Invoicing);
        $other->method('model')->willReturn('res.partner');
        $other->method('fields')->willReturn(['name']);
        $other->method('where')->willReturn([]);
        $other->method('alsoChangesWith')->willReturn([]);
        $other->method('take')->willReturnCallback(static function (OdooScope $scope, RemoteRecord $record) use (&$others, &$isBroken): InboundResult {
            if ($isBroken) {
                throw new RuntimeException('The table of this part is not there.');
            }
            $others[] = $record->ref->id;

            return InboundResult::Created;
        });
        $this->app->instance('test.other', $other);
        $this->onlyHears('test.other', 'test.hearer');
        $ids = array_map(fn (int $one): int => $this->partner('P' . $one, '2027-07-10 07:00:00.5'), range(1, 8));

        $this->assertSame(['failed' => 8, 'updated' => 8], $this->hear());
        $this->assertSame($ids, $this->taken);
        $states = static fn (OdooDomain $domain): array => OdooHeard::query()->where('domain', $domain->value)->distinct()->pluck('state')->all();
        $this->assertSame([[OdooHeard::FAILED], [OdooHeard::TAKEN]], [$states(OdooDomain::Invoicing), $states(OdooDomain::Partners)]);

        $isBroken = false;
        $this->travel(10)->minutes();
        $this->assertSame(['created' => 8, 'as_before' => 16], $this->hear());
        $this->assertSame([$ids, []], [$others, $this->taken]);
    }

    public function test_two_who_hear_the_same_for_the_same_are_refused_by_name(): void
    {
        $this->open();
        $this->app->instance('test.twin', $this->hearerOf('res.partner'));
        $this->onlyHears('test.hearer', 'test.twin');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Two hear 'partners res.partner'");
        $this->hear();
    }

    public function test_the_parts_of_the_shop_do_not_hear_the_same_for_the_same(): void
    {
        $this->refreshApplication();

        $this->assertGreaterThan(10, count(app(Hearers::class)->all()));
    }
}
