<?php

namespace Tests\Feature\PaymentEngine\Settlements;

use App\Models\PaymentSettlementDifference;
use App\Models\PaymentSettlementItem;
use App\Models\PaymentSettlementShare;
use App\Models\PaymentSettlementTie;
use App\Services\Payments\Settlements\DifferenceBook;
use App\Services\Payments\Settlements\Enums\DifferenceReason;
use App\Services\Payments\Settlements\Enums\DifferenceState;
use App\Services\Payments\Settlements\Enums\LineKind;
use Tests\Support\Concurrency\ConcurrentRunner;

/** Processes of their own on a real server: a lock that is not there is not seen from one connection. */
class TwoAtOnceCountAPaymentOnceTest extends SettlementTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Two at once need a real MySQL or MariaDB.');
        }
    }

    /** @param array<string, mixed> $with @return list<mixed> what each of four said */
    private function fourAtOnce(string $operation, array $with): array
    {
        $reports = ConcurrentRunner::run('settlement_of_payments.' . $operation, array_fill(0, 4, $with + ['now' => self::TODAY]));
        $this->assertSame([true, true, true, true], array_column($reports, 'ok'), json_encode($reports));

        return array_column($reports, 'result');
    }

    public function test_four_looks_at_one_statement_count_its_lines_and_its_transfer_once(): void
    {
        $account = $this->account();
        $profile = $this->profile($account);
        $this->taken($this->attempt($account, 'A', '100', profile: $profile));
        $this->taken($this->attempt($account, 'B', '200', profile: $profile));

        $tied = $this->fourAtOnce('look', ['source' => self::SOURCE]);

        sort($tied);
        $this->assertSame([0, 0, 0, 4], $tied);
        $this->assertSame(4, PaymentSettlementTie::query()->count());
        $this->assertSame(2, PaymentSettlementShare::query()->count());
        $this->assertSame(2, PaymentSettlementDifference::query()->whereNotNull('in_force')->count());
    }

    public function test_a_payment_told_by_four_at_once_is_one_payment(): void
    {
        $account = $this->account();
        $profile = $this->profile($account);

        $this->assertCount(1, array_unique($this->fourAtOnce('take', ['account' => $account->id, 'profile' => $profile->id])));
        $this->assertMoney('97', PaymentSettlementItem::query()->sole()->expected_net);
    }

    public function test_of_four_who_agree_at_once_one_is_written_down(): void
    {
        $account = $this->account();
        $this->taken($this->attempt($account, 'A', '100', profile: $this->profile($account)));
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '100', 'ref-A'], [LineKind::Fee, '-5', 'ref-A']]);
        $this->look();
        $row = PaymentSettlementDifference::query()->sole();
        app(DifferenceBook::class)->explain(difference: $row, reason: DifferenceReason::TariffChanged, note: 'x', responsible: null, by: 1);

        $agreed = $this->fourAtOnce('agree', ['difference' => $row->id, 'admin' => 2]);

        $this->assertCount(1, array_filter($agreed));
        $this->assertSame([DifferenceState::Agreed, 2], [$row->fresh()->state, $row->fresh()->approved_by]);
    }
}
