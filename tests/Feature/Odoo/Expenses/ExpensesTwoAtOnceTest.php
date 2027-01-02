<?php

namespace Tests\Feature\Odoo\Expenses;

use App\Exceptions\ExpenseRefusedException;
use App\Models\ShopExpense;
use App\Models\ShopExpenseContract;
use App\Services\Odoo\Expenses\ExpenseApprovals;
use App\Services\Odoo\Expenses\ExpenseBook;
use App\Services\Odoo\Expenses\ExpenseContracts;
use App\Services\Odoo\Expenses\ExpensePayments;
use App\Services\Odoo\Expenses\ExpenseSeal;
use App\Services\Odoo\Expenses\ExpenseSettings;
use App\Services\Odoo\Expenses\ExpensesOnThePhone;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Several hands at the same moment, each a process with a connection of its own. SQLite in memory has one connection, so this is asked of MySQL and MariaDB alone. */
class ExpensesTwoAtOnceTest extends ExpensesTestCase
{
    private const HANDS = 6;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() === 'sqlite' || !function_exists('pcntl_fork')) {
            $this->markTestSkipped('needs a database server and pcntl');
        }
    }

    public function test_one_transfer_written_down_by_six_hands_is_one_payment(): void
    {
        $bill = $this->approved();
        $said = $this->atOnce(fn (): int => app(ExpensePayments::class)->record($bill, ['amount' => '70', 'paid_on' => '2027-03-05', 'reference' => 'TR-1'], $this->admin(self::MANAGER))->id);

        $this->assertCount(1, array_unique($said));
        $this->assertSame([1, '50'], [DB::table('shop_expense_payments')->count(), (string) (float) $bill->refresh()->open_amount]);
    }

    public function test_six_transfers_at_once_never_pay_more_than_the_bill(): void
    {
        $bill = $this->approved();
        $said = $this->atOnce(fn (int $hand): int => app(ExpensePayments::class)->record($bill, ['amount' => '50', 'paid_on' => '2027-03-05', 'reference' => "TR-{$hand}"], $this->admin(self::MANAGER))->id);

        $this->assertCount(4, array_keys($said, 'expense_no_more_than_what_is_open', true));
        $this->assertSame([2, '20'], [DB::table('shop_expense_payments')->count(), (string) (float) $bill->refresh()->open_amount]);
    }

    public function test_one_form_sent_six_times_at_once_is_one_expense(): void
    {
        $said = $this->atOnce(fn (): int => app(ExpensesOnThePhone::class)->write(
            admin: $this->admin(self::MAKER), country: 'SA', typed: $this->typed(), papers: [], paperKind: 'bill', requestKey: 'one', isHandedIn: true,
        )['expense']->id);

        $this->assertSame([1, 1], [ShopExpense::query()->count(), count(array_unique($said))]);
    }

    public function test_the_same_paper_handed_in_by_six_hands_at_once_waits_once(): void
    {
        $drafts = array_map(fn (int $hand): ShopExpense => $this->write(), range(0, self::HANDS - 1));
        $this->atOnce(fn (int $hand): string => app(ExpenseApprovals::class)->submit($drafts[$hand], $this->admin(self::MAKER))->state->value);

        $this->assertSame(1, ShopExpense::query()->where('state', 'submitted')->count());
    }

    public function test_an_amount_changed_while_it_is_approved_is_never_approved_unread(): void
    {
        foreach (range(1, 5) as $round) {
            $expense = app(ExpenseApprovals::class)->submit($this->write(['document_number' => "N-{$round}"]), $this->admin(self::MAKER));
            $seal = ExpenseSeal::of(expense: $expense);
            $this->atOnce(fn (int $hand): string => ($hand === 0
                ? app(ExpenseApprovals::class)->approve($expense, $this->admin(self::MANAGER), $seal)
                : app(ExpenseBook::class)->change(expense: $expense, typed: $this->typed(['document_number' => "N-{$round}", 'net' => '900']), admin: $this->admin(self::MAKER), version: $expense->version))->state->value, hands: 2);

            $now = $expense->refresh();
            $this->assertTrue($now->state->value !== 'approved' || (float) $now->net === 100.0, "{$now->state->value} at {$now->net}");
        }
    }

    public function test_the_scheduler_run_by_six_servers_writes_one_draft_of_the_month(): void
    {
        $this->switchOn(ExpenseSettings::CONTRACTS);
        ShopExpenseContract::query()->create([
            'name' => 'Software', 'country' => 'SA', 'nature' => 'running', 'category' => 'subscriptions', 'supplier_id' => 2, 'party_name' => 'Advertising house', 'currency' => 'SAR', 'net' => '30',
            'tax_recoverable' => '0', 'tax_not_recoverable' => '0', 'every' => 'month', 'starts_on' => '2027-03-01', 'days_to_pay' => 10, 'is_active' => true,
        ])->forceFill(['created_at' => '2027-03-01'])->save();
        $made = $this->atOnce(static fn (): int => app(ExpenseContracts::class)->run(CarbonImmutable::parse('2027-03-20')));

        $this->assertSame([1, 1], [array_sum($made), ShopExpense::query()->count()]);
    }

    /** @param Closure(int): (int|string) $work @return list<int|string> what each hand was answered, or the reason it was refused */
    private function atOnce(Closure $work, int $hands = self::HANDS): array
    {
        $folder = sys_get_temp_dir() . '/hands-' . getmypid() . '-' . uniqid();
        mkdir($folder);
        $start = microtime(true) + 1.5;
        DB::disconnect();
        $children = [];
        foreach (range(0, $hands - 1) as $hand) {
            $child = pcntl_fork();
            if ($child === 0) {
                try {
                    DB::reconnect();
                    usleep((int) max(0, ($start - microtime(true)) * 1_000_000));
                    $answer = $work($hand);
                } catch (ExpenseRefusedException $refused) {
                    $answer = $refused->reason;
                } catch (Throwable $broken) {
                    $answer = 'broke: ' . $broken->getMessage();
                }
                file_put_contents("{$folder}/{$hand}", serialize($answer));
                posix_kill(getmypid(), SIGKILL);
            }
            $children[] = $child;
        }
        foreach ($children as $child) {
            pcntl_waitpid($child, $status);
        }
        DB::reconnect();
        $said = array_map(static fn (int $hand): int|string => unserialize((string) file_get_contents("{$folder}/{$hand}")), range(0, $hands - 1));
        array_map(unlink(...), glob("{$folder}/*"));
        rmdir($folder);
        $this->assertSame([], array_values(array_filter($said, static fn (int|string $one): bool => str_starts_with((string) $one, 'broke'))));

        return $said;
    }
}
