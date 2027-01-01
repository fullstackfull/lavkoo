<?php

namespace Tests\Feature\Odoo\Channels;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooApproval;
use App\Models\Odoo\OdooEvent;
use App\Services\Odoo\Channels\Odoo\SettlementsToOdoo;
use App\Services\Odoo\Channels\Statements\StatementBook;
use App\Services\Odoo\Engine\Approvals;
use App\Services\Odoo\Engine\TellingRun;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Odoo\StandsOnFakeOdoo;

/** The draft bill of the fees in the simulated Odoo 17, 18 and 19, which refuses what those releases refuse. */
class TheBillOfFeesInOdooTest extends SettlementTestCase
{
    use StandsOnFakeOdoo {
        buildSalesChannelSchema as private buildTheTables;
    }

    private const FEES = self::HEADER . "S-9,2027-01-04,Sale,1,1000,SAR\nS-9,2027-01-04,Commission,1,-90,SAR\nS-9,2027-01-04,Storage fee,,-30,SAR\n";

    /** The pages of this part stand on the same tables, which are there already when the simulator asks for them. */
    protected function buildSalesChannelSchema(): void
    {
        if (!Schema::hasTable('sales_channel_accounts')) {
            $this->buildTheTables();
        }
    }

    private function tell(int $times = 1): void
    {
        foreach (range(1, $times) as $again) {
            OdooEvent::query()->update(['due_at' => null]);
            app(TellingRun::class)->run();
        }
    }

    #[DataProvider('releasesOfOdoo')]
    public function test_it_is_written_once_as_a_draft_also_when_the_answer_is_lost(string $release): void
    {
        $scope = $this->standOnFakeOdoo(release: $release, as: 'catalogue');
        $where = $this->fakeOdoo->where();
        $journal = array_key_first(array_filter(array_column($this->fakeOdoo->rows('account.journal', ['type' => 'purchase']), null, 'id'), static fn (array $row): bool => in_array($where['companies']['north'], (array) $row['company_id'], true)));
        $product = $where['products']['cream'];
        $this->setOdooPolicy($scope, OdooDomain::Settlements, SyncDirection::ToOdoo, ['settings' => [
            'document' => SettlementsToOdoo::DRAFT_BILL, 'partners' => ['a marketplace' => $where['partners']['supplier']], 'journal' => $journal, 'products' => ['commission' => $product, 'storage' => $product],
        ]]);
        app(StatementBook::class)->approve($this->take($this->source(), self::FEES), 1);
        $this->tell();
        $this->assertSame('needs_approval', OdooEvent::sole()->reason);
        $this->fakeOdoo->assertNothingWritten();
        app(Approvals::class)->decide(approvalId: OdooApproval::sole()->id, isGiven: true, adminId: 1);

        $this->fakeOdoo->loseTheAnswer('account.move.create');
        $this->tell(5);
        $this->assertSame([OdooEvent::TOLD, null], [OdooEvent::sole()->state, OdooEvent::sole()->reason]);
        $bills = array_values($this->fakeOdoo->rows('account.move', ['ref' => 'S-9']));
        $this->assertCount(1, $bills);
        $this->assertSame(['in_invoice', 'draft'], [$bills[0]['move_type'], $bills[0]['state']]);
        $this->assertEquals(120, (float) $bills[0]['amount_untaxed']);
        $this->assertSame([], $this->fakeOdoo->ordersLeft());
    }
}
