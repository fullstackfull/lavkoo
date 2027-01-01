<?php

namespace Tests\Support\Concurrency;

use App\Models\Admin;
use App\Models\Odoo\Matching\MatchingProposal;
use App\Models\Odoo\Matching\MatchingRun;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Matching\Contracts\TakesCorrections;
use App\Services\Odoo\Matching\MatchingRefused;
use App\Services\Odoo\Matching\MatchingRuns;
use App\Services\Odoo\Matching\Proposals;
use Tests\Feature\Odoo\Matching\FakeMatchingRows;
use Tests\Feature\Odoo\Matching\FakeMatchingScopes;

/** The operations of tests/Feature/Odoo/Matching/TwoAtOnceTest.php. */
final class OdooMatchingOperations
{
    public const EVENTS = 60;

    /** @param array<string, mixed> $args */
    public static function compare(array $args): string
    {
        $scope = self::world();
        try {
            return app(MatchingRuns::class)->run(scope: $scope, purpose: MatchingRun::BY_HAND, period: new MatchingPeriod(from: '2027-03-01', until: '2027-03-31', timezone: 'Asia/Riyadh'))->state;
        } catch (MatchingRefused) {
            return 'refused';
        }
    }

    /** @param array{proposal: int, by: int} $args */
    public static function answer(array $args): string
    {
        self::world();
        try {
            app(Proposals::class)->answer(MatchingProposal::query()->findOrFail($args['proposal']), true, Admin::query()->findOrFail($args['by']));
        } catch (MatchingRefused) {
            return 'refused';
        }

        return 'answered';
    }

    public static function world(): OdooScope
    {
        $scope = new OdooScope(id: 1, installation: 'test', accountId: 11, database: 'books', companyId: 1, legalEntityId: 1, storefrontCountry: 'SA');
        app()->instance(Scopes::class, new FakeMatchingScopes([$scope]));
        $source = new FakeMatchingRows(kind: 'channel_settlements', needs: ['shop', 'odoo']);
        $row = static fn (string $side, int $number, string $amount): MatchingRow => new MatchingRow(
            side: $side, event: "payout:$number", reference: "$side $number", currency: 'SAR', amount: $amount, happenedOn: '2027-03-10', figures: [],
            local: $side === 'shop' ? new LocalRef(type: 'payout', id: (string) $number) : null, remote: $side === 'odoo' ? new RemoteRef(model: 'account.move', id: $number) : null, isFinal: true,
        );
        $source->rows[1] = [];
        foreach (range(1, self::EVENTS) as $number) {
            array_push($source->rows[1], $row('shop', $number, '100'), $row('odoo', $number, $number === 1 ? '95' : '100'));
        }
        app()->instance(FakeMatchingRows::class, $source);
        app()->tag([FakeMatchingRows::class], ['odoo.matching', TakesCorrections::TAG]);

        return $scope;
    }
}
