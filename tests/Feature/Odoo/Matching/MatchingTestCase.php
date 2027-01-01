<?php

namespace Tests\Feature\Odoo\Matching;

use App\Models\Admin;
use App\Models\ApprovalRequest;
use App\Models\Odoo\Matching\MatchingCase;
use App\Models\Odoo\Matching\MatchingItem;
use App\Models\Odoo\Matching\MatchingProposal;
use App\Models\Odoo\Matching\MatchingRun;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Matching\Data\Verdict;
use App\Services\Odoo\Matching\MatchingRefused;
use App\Services\Odoo\Matching\MatchingRuns;
use App\Services\Odoo\Matching\MatchingScopes;
use App\Services\Odoo\Matching\Proposals;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\DrivesASecondApprover;

/** Two companies, a source of rows that says what the test puts in it, and two administrators. */
abstract class MatchingTestCase extends AdminPagesTestCase
{
    use DrivesASecondApprover;

    protected const MIGRATION = 'migrations/2027_07_09_100000_create_the_odoo_matching_centre.php';
    protected const MARCH = ['2027-03-01', '2027-03-31'];

    protected FakeMatchingRows $source;
    protected OdooScope $riyadh;
    protected OdooScope $kuwait;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-04-05 09:00:00');
        $this->buildTheApprovalTables();
        (require database_path(self::MIGRATION))->up();
        DB::table('admins')->updateOrInsert(['id' => 2], ['name' => 'Second', 'email' => 'second@example.test', 'admin_role_id' => 1, 'status' => 1]);
        $this->riyadh = new OdooScope(id: 1, installation: 'test', accountId: 11, database: 'books', companyId: 1, legalEntityId: 1, storefrontCountry: 'SA');
        $this->kuwait = new OdooScope(id: 2, installation: 'test', accountId: 11, database: 'books', companyId: 2, legalEntityId: 2, storefrontCountry: 'KW');
        $this->app->instance(Scopes::class, new FakeMatchingScopes([$this->riyadh, $this->kuwait]));
        $this->source = new FakeMatchingRows(kind: 'channel_settlements', needs: ['shop', 'odoo']);
        $this->app->instance(FakeMatchingRows::class, $this->source);
        $this->app->tag([FakeMatchingRows::class], 'odoo.matching');
        $this->turnOn($this->riyadh);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, bool> $switches */
    protected function turnOn(OdooScope $scope, array $switches = ['is_on' => true]): void
    {
        app(MatchingScopes::class)->set($scope, $switches, 1);
    }

    protected function compare(?OdooScope $scope = null): MatchingRun
    {
        return app(MatchingRuns::class)->run(scope: $scope ?? $this->riyadh, purpose: MatchingRun::BY_HAND, period: new MatchingPeriod(...self::MARCH, timezone: 'Asia/Riyadh'));
    }

    /** @param array<string, string> $figures */
    protected function row(string $side, string $event, string $amount, array $figures = [], ?string $reference = null, string $currency = 'SAR', string $day = '2027-03-10', bool $isFinal = true, ?int $id = null): MatchingRow
    {
        $reference ??= "$side of $event";
        $id ??= crc32($reference) % 100000;

        return new MatchingRow(
            side: $side, event: $event, reference: $reference, currency: $currency, amount: $amount, happenedOn: $day, figures: $figures,
            local: $side === 'odoo' ? null : ($side === 'shop' ? new LocalRef(type: explode(':', $event)[0], id: explode(':', $event)[1]) : new LocalRef(type: "{$side}_record", id: (string) $id)),
            remote: $side === 'odoo' ? new RemoteRef(model: 'account.move', id: $id) : null, isFinal: $isFinal,
        );
    }

    protected function item(string $event, ?OdooScope $scope = null): MatchingItem
    {
        return MatchingItem::query()->where(['odoo_scope_id' => ($scope ?? $this->riyadh)->id, 'event_key' => Verdict::keyOf($this->source->kind(), $event)])->firstOrFail();
    }

    protected function caseOf(string $event): ?MatchingCase
    {
        return $this->item($event)->case()->first();
    }

    /** @return list<mixed> state, reason and difference in one line */
    protected function said(string $event, ?OdooScope $scope = null): array
    {
        $item = $this->item($event, $scope);

        return [$item->state->value, $item->reason, $item->difference];
    }

    protected function answer(MatchingProposal $proposal, bool $agrees = true, int $by = 2): MatchingProposal
    {
        app(Proposals::class)->answer($proposal, $agrees, Admin::query()->findOrFail($by));

        return $proposal->refresh();
    }

    protected function waitingRequests(): int
    {
        return ApprovalRequest::query()->waiting()->count();
    }

    protected function assertRefused(callable $work): void
    {
        try {
            $work();
        } catch (MatchingRefused $refused) {
            $this->assertNotSame('', $refused->getMessage());

            return;
        }
        $this->fail('it was not refused');
    }
}
