<?php

namespace Tests\Feature\PaymentEngine\Settlements;

use App\Enums\OperationalCosts\CostComponent;
use App\Enums\OperationalCosts\CostState;
use App\Models\OdooPosting;
use App\Models\OperationalCostEntry;
use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooOutbox;
use App\Services\Accounting\Odoo\OdooPostingRun;
use App\Services\OperationalCosts\Contributors\PaymentFeeContributor;
use App\Services\OperationalCosts\Sales\SaleDocumentReader;
use App\Services\Payments\Settlements\Enums\LineKind;
use App\Services\Payments\Settlements\SettlementSwitches;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\CreatesOperationalCostData;

/**
 * The fee of a provider is the one amount of a settlement that reaches Odoo, by way of the running costs. Odoo is away while the hourly look goes on.
 *
 * The Odoo here keeps what it was given, so a fee that is entered twice is seen in its books and not only in ours.
 */
class TheFeeIsInTheBooksOnceThoughOdooWasDownTest extends SettlementTestCase
{
    use BuildsOdooWorld;
    use CreatesOperationalCostData;

    private SalesChannelAccount $connection;

    private string $odooIs = 'up';

    /** @var list<string> the references of what stands in its books */
    private array $entered = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['payment_method', 'transaction_ref', 'order_group_id'] as $column) {
            if (!Schema::hasColumn('orders', $column)) {
                Schema::table('orders', static fn ($table) => $table->string($column)->nullable());
            }
        }
        $this->turn(SettlementSwitches::COSTS, true);
        $this->buildOdooSchema();
        Sleep::fake();
        config(['odoo.enabled' => true, 'odoo.external_writes_enabled' => true, 'odoo.draft_creation_enabled' => true]);
        $this->connection = $this->odooConnection();
        $this->mapOdooComponent(CostComponent::PaymentGateway->value);
        Http::fake([self::ODOO_OBJECT => fn (Request $request) => $this->odooAnswers($request)]);
    }

    private function odooAnswers(Request $request): mixed
    {
        if ($this->odooIs === 'down') {
            throw new ConnectionException('cURL error 7: Failed to connect');
        }
        $reference = OdooPosting::query()->pluck('odoo_ref')->sole(static fn (string $reference): bool => str_contains($request->body(), $reference));
        if (!str_contains($request->body(), '<string>create</string>')) {
            return Http::response($this->odooXml(in_array($reference, $this->entered, true) ? [['id' => 501, 'name' => 'BILL/1', 'state' => 'draft']] : []));
        }
        $this->entered[] = $reference;
        if ($this->odooIs === 'silent') {
            $this->odooIs = 'down';
            throw new ConnectionException('cURL error 28: Operation timed out');
        }

        return Http::response($this->odooXml(501));
    }

    /** What the clock does in an hour: the look at the settlements, the costs of the order, the queue and its run. */
    private function anHour(): void
    {
        $this->look();
        app(PaymentFeeContributor::class)->contribute(app(SaleDocumentReader::class)->forOrder(900));
        $fee = OperationalCostEntry::query()->where('cost_component', CostComponent::PaymentGateway->value)->effective()->sole();
        $this->assertSame(CostState::Actual, $fee->state);
        app(OdooOutbox::class)->enqueue($fee, self::ODOO_COMPANY);
        app(OdooPostingRun::class)->drain($this->connection, $this->odooPreflight(currencies: ['SAR' => self::ODOO_CURRENCY_ID, 'AED' => self::ODOO_FOREIGN_CURRENCY_ID]));
        $this->travel(1)->hours();
    }

    /** @return array<string, array{0: string, 1: int, 2: string}> how it is away, what it entered by then, and what becomes of the row */
    public static function waysToBeAway(): array
    {
        return [
            'nobody answers, and it is entered afterwards' => ['down', 0, OdooPosting::POSTED],
            'it enters the fee and its answer is lost, so a person looks and no run enters it again' => ['silent', 1, OdooPosting::NEEDS_REVIEW],
        ];
    }

    #[DataProvider('waysToBeAway')]
    public function test_the_fee_is_entered_once(string $away, int $enteredByThen, string $becomes): void
    {
        $profile = $this->profile($account = $this->account());
        $this->storefrontSale(orderId: 900, storedPrice: 40, createdAt: '2026-12-05 10:00:00');
        DB::table('orders')->where('id', 900)->update(['payment_method' => 'ziina', 'transaction_ref' => 'ref-A', 'order_group_id' => 'def-order-group']);
        $this->taken($this->attempt($account, 'A', '100', profile: $profile));
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '100', 'ref-A'], [LineKind::Fee, '-3.5', 'ref-A']]);

        $this->odooIs = $away;
        $this->anHour();
        $this->assertCount($enteredByThen, $this->entered);
        $this->odooIs = 'down';
        $this->anHour();
        $this->assertSame(0, OdooPosting::query()->where('state', OdooPosting::POSTED)->count());

        $this->odooIs = 'up';
        array_map(fn () => $this->anHour(), range(1, 12));

        $this->assertCount(1, $this->entered);
        $this->assertSame([$becomes], OdooPosting::query()->pluck('state')->all());
    }
}
