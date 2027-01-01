<?php

namespace Tests\Support\Concurrency;

use App\Enums\Payments\PaymentState;
use App\Models\PaymentSettlementDifference;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\FrozenRoute;
use App\Services\Payments\Settlements\Contracts\ProviderStatements;
use App\Services\Payments\Settlements\Data\MoneyTaken;
use App\Services\Payments\Settlements\DifferenceBook;
use App\Services\Payments\Settlements\Enums\LineKind;
use App\Services\Payments\Settlements\MoneyOfPayments;
use App\Services\Payments\Settlements\NotSettled;
use App\Services\Payments\Settlements\StatementsBesidePayments;
use Carbon\CarbonImmutable;
use Tests\Support\PaymentSettlements\StatementsInMemory;

/** What one process does with the settlement of a payment while another does the same. */
final class SettlementOfPaymentsOperations
{
    /** @param array{source: int, now: string} $args @return int the lines this process tied */
    public static function look(array $args): int
    {
        CarbonImmutable::setTestNow($args['now']);
        $statements = new StatementsInMemory();
        $statements->state($args['source'], 'S1', [[LineKind::Receipt, '100', 'ref-A'], [LineKind::Fee, '-5', 'ref-A'], [LineKind::Receipt, '200', 'ref-B'], [LineKind::Fee, '-3', 'ref-B']]);
        $statements->transfer($args['source'], 'S1', '292', '290');
        app()->instance(ProviderStatements::class, $statements);

        return app(StatementsBesidePayments::class)->look($args['source']);
    }

    /** @param array{account: int, profile: int, now: string} $args @return int|null the record of the payment */
    public static function take(array $args): ?int
    {
        CarbonImmutable::setTestNow($args['now']);
        $attempt = new Attempt(
            id: 'A', paymentRequestId: 'pay-A', orderGroupId: null, state: PaymentState::cases()[0], providerReference: 'ref-A',
            route: new FrozenRoute(
                market: 'AE', company: 1, gateway: 'ziina', accountId: $args['account'], assignmentId: 1, externalMerchant: 'M-1', region: null, environment: 'live', credentialsVersion: 1,
                settlementProfileId: $args['profile'], settingsVersion: 1, amount: '100', currency: 'AED', units: null, channel: 'web',
            ),
        );

        return app(MoneyOfPayments::class)->taken(new MoneyTaken(attempt: $attempt, at: CarbonImmutable::parse('2026-12-05 10:00:00')))?->id;
    }

    /** @param array{difference: int, admin: int} $args */
    public static function agree(array $args): bool
    {
        try {
            app(DifferenceBook::class)->agree(difference: PaymentSettlementDifference::findOrFail($args['difference']), by: $args['admin']);

            return true;
        } catch (NotSettled) {
            return false;
        }
    }
}
