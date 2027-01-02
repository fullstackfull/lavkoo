<?php

namespace Tests\Feature\Odoo\Expenses;

use App\Enums\Expenses\ExpenseSource;
use App\Enums\Expenses\MatchingState;
use App\Enums\Expenses\PaymentState;
use App\Enums\Expenses\PostingState;
use App\Enums\Expenses\SendingState;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooPolicy;
use App\Models\SalesChannelAccount;
use App\Models\ShopExpense;
use App\Models\ShopExpensePayment;
use App\Services\Accounting\Odoo\OdooClient;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\Engine\Line;
use App\Services\Odoo\Engine\TellingRun;
use App\Services\Odoo\Expenses\ExpenseApprovals;
use App\Services\Odoo\Expenses\ExpensePapers;
use App\Services\Odoo\Expenses\ExpenseRows;
use App\Services\Odoo\Expenses\ExpenseSending;
use App\Services\Odoo\Expenses\ExpenseSettings;
use App\Services\Odoo\Expenses\Writes\CreateEmployeeExpense;
use App\Services\Odoo\Taxes\TaxPolicies;
use App\Services\Odoo\Taxes\TaxSwitches;
use App\Services\Odoo\Taxes\Ties\OdooTaxBook;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\BuildsTaxFiles;
use Tests\Support\Odoo\OpensOdooScopes;

/**
 * The expenses against a real Odoo with invented data, the one of `scripts/odoo-lab`.
 *
 *     scripts/odoo-lab/lab.sh where 19.0 > /tmp/lab.json && ODOO_LAB=/tmp/lab.json php vendor/bin/phpunit tests/Feature/Odoo/Expenses/ExpensesOnATestOdooTest.php
 *
 * Without the lab there is nothing to ask, and it says so. The invented tax of the lab is 10%.
 */
class ExpensesOnATestOdooTest extends ExpensesTestCase
{
    use BuildsOdooWorld;
    use BuildsTaxFiles;
    use OpensOdooScopes;

    /** @var array<string, mixed> */
    private array $lab;

    private SalesChannelAccount $account;

    private OdooScope $scope;

    protected function setUp(): void
    {
        parent::setUp();
        $where = getenv('ODOO_LAB');
        if ($where === false || $where === '') {
            $this->markTestSkipped('No test Odoo was named in ODOO_LAB.');
        }
        $this->lab = json_decode((string) file_get_contents($where), true, 512, JSON_THROW_ON_ERROR);
        // A test Odoo runs on this very machine. Any other address stays forbidden, a real Odoo of a shop first of all.
        $this->assertSame('127.0.0.1', parse_url($this->lab['base_url'], PHP_URL_HOST));
        Http::allowStrayRequests([$this->lab['base_url'] . '/*']);
        $this->switchOn(ExpenseSettings::TO_ODOO, ExpenseSettings::FROM_ODOO);
        $this->buildOdooSchema();
        $this->buildOdooEngine();
        cache()->flush();
        $this->account = $this->accountOfTheLab();
        $this->scope = $this->openOdooScope(account: $this->account, companyId: $this->lab['companies']['north'], country: 'SA');
        $this->setOdooPolicy($this->scope, OdooDomain::Expenses, SyncDirection::Both, ['operations' => ['expenses.post_supplier_bill'], 'batch_size' => 100, 'settings' => [
            'journal' => $this->idOf('account.journal', [['type', '=', 'purchase']]),
            'purchase_tax' => $this->taxThatComesBack(),
            'expense_product' => $this->lab['products']['expense'],
            'accounts' => array_fill_keys(['rent', 'employee_claims', 'packaging'], $this->idOf('account.account', [['account_type', '=', 'expense']])),
            'analytics' => ['department:Shop' => $this->lab['analytic'][0], 'department:Store' => $this->lab['analytic'][1]],
        ]]);
        $links = app(LinkBook::class);
        $links->tie($this->scope, new LocalRef('supplier', '1'), new RemoteRef('res.partner', $this->lab['partners']['supplier']));
        $links->tie($this->scope, new LocalRef('employee', (string) self::SECOND_MAKER), new RemoteRef('hr.employee', $this->lab['employee']));
    }

    public function test_120_divided_75_and_25_with_70_paid_leaves_50_open_one_document_and_one_payment(): void
    {
        $today = today()->toDateString();
        $expense = $this->write(['net' => '100', 'tax_recoverable' => '10', 'tax_not_recoverable' => '10', 'issued_on' => $today, 'due_on' => today()->addMonth()->toDateString(), 'shares' => $this->threeQuartersAndOne()]);
        app(ExpensePapers::class)->keep($expense, UploadedFile::fake()->createWithContent('bill.pdf', "%PDF-1.4\nrent"), 'bill', $this->admin(self::MAKER));
        $expense = $this->approve(app(ExpenseApprovals::class)->submit($expense, $this->admin(self::MAKER)));
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->tellAndHear();
        $this->tellAndHear();

        $this->assertSame([SendingState::Sent, PostingState::NotPosted, '120.000000'], [$expense->refresh()->sending_state, $expense->posting_state, $expense->odoo_total], $this->reasons());
        $bill = app(LinkBook::class)->remoteOf($this->scope, new LocalRef('expense', (string) $expense->id), 'account.move');
        $paper = app(ReadsOdoo::class)->count($this->scope, 'ir.attachment', [['res_model', '=', 'account.move'], ['res_id', '=', $bill->id]]);
        $this->assertSame(1, $paper);

        app(ExpenseSending::class)->post($expense, $this->admin(self::DIRECTOR));
        $this->tellAndHear();
        $this->assertSame([PostingState::Posted, MatchingState::Matched, PaymentState::Unpaid], [$expense->refresh()->posting_state, $expense->matching_state, $expense->payment_state], $this->reasons());

        $this->payInOdoo($bill->id, '70');
        $this->tellAndHear();
        $this->tellAndHear();
        $this->assertSame(['50.000000', PaymentState::Partial, MatchingState::Matched], [$expense->refresh()->open_amount, $expense->payment_state, $expense->matching_state], $this->reasons());
        $this->assertSame(['70.000000'], ShopExpensePayment::query()->where('expense_id', $expense->id)->pluck('amount')->all());

        // Odoo keeps the account of a plan in a column of that plan.
        $plan = 'x_plan' . $this->read('account.analytic.account', [['id', '=', $this->lab['analytic'][0]]], ['plan_id'])[0]->values['plan_id'][0] . '_id';
        $lines = $this->read('account.analytic.line', [['move_line_id.move_id', '=', $bill->id]], ['amount', $plan]);
        $borne = collect($lines)->groupBy(static fn (RemoteRecord $line): int => $line->values[$plan][0])
            ->map(static fn (Collection $ofOne): string => $ofOne->reduce(static fn (string $sum, RemoteRecord $line): string => bcadd($sum, $line->values['amount'], 2), '0'));
        $this->assertSame([$this->lab['analytic'][0] => '-82.50', $this->lab['analytic'][1] => '-27.50'], $borne->sortKeys()->all(), '75 and 25 of the cost, without the tax that comes back');
        $rows = collect(iterator_to_array(app(ExpenseRows::class)->rowsOf($this->scope, new LocalRef('expense', (string) $expense->id)), preserve_keys: false))->where('event', 'expense:' . $expense->id);
        $this->assertSame(['shop', 'odoo'], $rows->map(static fn (MatchingRow $row): string => $row->side)->values()->all());
        $this->assertSame([0, 0], [bccomp($rows->first()->amount, $rows->last()->amount, 6), bccomp($rows->first()->figures['open'], $rows->last()->figures['open'], 6)]);
    }

    public function test_an_employee_is_owed_by_an_expense_of_odoo_and_no_bill_stands_beside_it(): void
    {
        $expense = $this->approved(['category' => 'employee_claims', 'paid_by' => 'employee', 'employee_id' => self::SECOND_MAKER, 'net' => '40', 'tax_recoverable' => '4', 'issued_on' => today()->toDateString(), 'due_on' => null, 'shares' => $this->threeQuartersAndOne()], by: self::SECOND_MAKER);
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->tellAndHear();
        $this->tellAndHear();

        $this->assertSame([SendingState::Sent, '44.000000', PostingState::NotPosted], [$expense->refresh()->sending_state, $expense->odoo_total, $expense->posting_state], $this->reasons());
        $there = app(LinkBook::class)->remoteOf($this->scope, new LocalRef('expense', (string) $expense->id), CreateEmployeeExpense::MODEL);
        $kept = app(ReadsOdoo::class)->one($this->scope, $there, ['payment_mode', 'tax_amount_currency', 'total_amount_currency', 'employee_id', 'analytic_distribution']);
        $this->assertSame(['own_account', '4', '44', $this->lab['employee']], [$kept->values['payment_mode'], $kept->values['tax_amount_currency'], $kept->values['total_amount_currency'], $kept->values['employee_id'][0]]);
        $this->assertEquals([(string) $this->lab['analytic'][0] => 75, (string) $this->lab['analytic'][1] => 25], $kept->values['analytic_distribution']);
        $this->assertNull(app(LinkBook::class)->remoteOf($this->scope, new LocalRef('expense', (string) $expense->id), 'account.move'));
    }

    public function test_two_expenses_repaid_by_one_receipt_are_each_closed_once(): void
    {
        $journal = $this->idOf('account.journal', [['type', '=', 'purchase']]);
        $policy = OdooPolicy::query()->where('domain', OdooDomain::Expenses->value)->sole();
        $policy->update(['settings' => ['read_journals' => [$journal]] + $policy->settings]);
        // Odoo asks a person before it approves the same amount of the same day again, and this lab is used more than once.
        $nets = ['30.' . random_int(10, 99), '12.' . random_int(10, 99)];
        $total = bcadd($nets[0], $nets[1], 2);
        $expenses = array_map(function (string $net): ShopExpense {
            $expense = $this->approved(['category' => 'employee_claims', 'paid_by' => 'employee', 'employee_id' => self::SECOND_MAKER, 'net' => $net, 'tax_recoverable' => '0', 'document_number' => 'C-' . $net, 'issued_on' => today()->toDateString(), 'due_on' => null], by: self::SECOND_MAKER);
            app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));

            return $expense;
        }, $nets);
        $this->tellAndHear();
        $there = array_map(fn (ShopExpense $expense): int => app(LinkBook::class)->remoteOf($this->scope, new LocalRef('expense', (string) $expense->id), CreateEmployeeExpense::MODEL)->id, $expenses);
        $receipt = $this->postTogether($there);

        $states = fn (): array => array_map(static fn (ShopExpense $expense): array => [$expense->refresh()->posting_state, $expense->payment_state, $expense->matching_state, $expense->open_amount], $expenses);
        $this->tellAndHear();
        $this->assertSame([[PostingState::Posted, PaymentState::Unpaid, MatchingState::Matched, $nets[0] . '0000'], [PostingState::Posted, PaymentState::Unpaid, MatchingState::Matched, $nets[1] . '0000']], $states(), $this->reasons());

        $this->payInOdoo($receipt, '20');
        $this->tellAndHear();
        $this->assertSame([[PostingState::Posted, PaymentState::Unpaid, MatchingState::NotMatched, $nets[0] . '0000'], [PostingState::Posted, PaymentState::Unpaid, MatchingState::NotMatched, $nets[1] . '0000']], $states(), $this->reasons());

        $this->payInOdoo($receipt, bcsub($total, '20', 2));
        $this->tellAndHear();
        $this->tellAndHear();
        $this->assertSame([[PostingState::Posted, PaymentState::Paid, MatchingState::Matched, '0.000000'], [PostingState::Posted, PaymentState::Paid, MatchingState::Matched, '0.000000']], $states(), $this->reasons());
        $this->assertSame([$nets[0] . '0000', $nets[1] . '0000'], ShopExpensePayment::query()->whereIn('expense_id', array_column($expenses, 'id'))->orderBy('expense_id')->pluck('amount')->all());
        $this->assertSame(0, ShopExpense::query()->where('source', ExpenseSource::Odoo->value)->where('total', $total)->count(), 'the receipt did not come in as a bill');
    }

    public function test_a_bill_the_accountant_wrote_comes_in_once_as_a_draft(): void
    {
        $journal = $this->idOf('account.journal', [['type', '=', 'purchase']]);
        $this->setOdooPolicy($this->scope, OdooDomain::Expenses, SyncDirection::Both, ['batch_size' => 100, 'settings' => ['read_journals' => [$journal], 'categories_of_journals' => [$journal => 'telecoms']], 'starts_on' => today()->toDateString()]);
        $number = 'ACC-' . bin2hex(random_bytes(4));
        $bill = $this->act('account.move', 'create', [], [
            'move_type' => 'in_invoice', 'company_id' => $this->scope->companyId, 'partner_id' => $this->lab['partners']['supplier'], 'journal_id' => $journal, 'invoice_date' => today()->toDateString(), 'ref' => $number,
            'invoice_line_ids' => [[0, 0, ['name' => 'Telephone', 'quantity' => 1, 'price_unit' => 50, 'tax_ids' => [[6, 0, [$this->lab['taxes']['north.purchase.excluded']]]]]]],
        ])[0];
        $this->act('account.move', 'action_post', [$bill]);
        $this->tellAndHear();
        $this->tellAndHear();

        $expense = ShopExpense::query()->where('document_number', $number)->sole();
        $this->assertSame(['55.000000', '5.000000', 'telecoms', ExpenseSource::Odoo, SendingState::FromOdoo, PostingState::Posted], [$expense->total, $expense->tax_recoverable, $expense->category->value, $expense->source, $expense->sending_state, $expense->posting_state]);
    }

    public function test_a_bill_of_a_closed_period_stays_a_draft(): void
    {
        $expense = $this->approved(['net' => '100', 'tax_recoverable' => '10', 'issued_on' => '2026-06-15', 'due_on' => '2026-07-15']);
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->tellAndHear();
        $this->assertSame(SendingState::Sent, $expense->refresh()->sending_state, $this->reasons());
        app(ExpenseSending::class)->post($expense, $this->admin(self::DIRECTOR));
        $this->tellAndHear();

        $bill = app(LinkBook::class)->remoteOf($this->scope, new LocalRef('expense', (string) $expense->id), 'account.move');
        $this->assertSame('draft', app(ReadsOdoo::class)->one($this->scope, $bill, ['state'])->values['state'], $this->reasons());
        $this->assertSame(PostingState::NotPosted, $expense->refresh()->posting_state);
        $this->assertStringContainsString('2026-06-15', (string) $expense->moments()->where('what', 'held_back')->sole()->said());
    }

    public function test_the_taxes_the_shop_decided_go_with_the_lines(): void
    {
        $this->buildTaxTables();
        $this->taxesAreOn(self::COMPANY, TaxSwitches::DECIDE, TaxSwitches::HOLD);
        app(TaxPolicies::class)->save(legalEntityId: self::COMPANY, answers: ['side' => TaxPolicies::SHOP]);
        $this->registeredFor(['country' => 'SA', 'currency' => 'SAR']);
        $rounding = $this->read('res.company', [], ['tax_calculation_rounding_method'])[0]->values['tax_calculation_rounding_method'] === 'round_globally' ? 'document' : 'line';
        $rule = $this->taxRule(['country' => 'SA', 'direction' => 'purchase', 'deductible_percent' => '100', 'rounding' => $rounding]);
        $tax = $this->taxThatComesBack();
        DB::table('odoo_scopes')->update(['legal_entity_id' => self::COMPANY]);
        $scope = app(Scopes::class)->byId($this->scope->id);
        $this->assertSame([], app(OdooTaxBook::class)->tie(scope: $scope, rule: $rule, taxId: $tax, positionId: null, by: 1)?->differences);

        $expense = $this->approved(['category' => 'packaging', 'net' => '100', 'discount' => '10', 'tax_recoverable' => '9', 'issued_on' => today()->toDateString(), 'due_on' => null, 'lines' => [
            ['description' => 'Boxes', 'quantity' => '2', 'unit_price' => '33.33'], ['description' => 'Tape', 'quantity' => '1', 'unit_price' => '33.34'],
        ]]);
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->tellAndHear();
        $this->tellAndHear();

        $this->assertSame([SendingState::Sent, '99.000000'], [$expense->refresh()->sending_state, $expense->odoo_total], $this->reasons());
        $bill = app(LinkBook::class)->remoteOf($scope, new LocalRef('expense', (string) $expense->id), 'account.move');
        $lines = $this->read('account.move.line', [['move_id', '=', $bill->id], ['display_type', '=', 'product']], ['price_subtotal', 'tax_ids']);
        $this->assertEqualsCanonicalizing([59.99, 30.01], array_map(static fn (RemoteRecord $line): float => (float) $line->values['price_subtotal'], $lines));
        $this->assertSame([[$tax], [$tax]], array_map(static fn (RemoteRecord $line): array => $line->values['tax_ids'], $lines));
    }

    /** The taxes of the lab have no account of their own, and Odoo books such a tax as part of the cost. */
    private function taxThatComesBack(): int
    {
        $name = 'Lab 10% that comes back';
        $there = $this->read('account.tax', [['name', '=', $name]], ['name']);
        if ($there !== []) {
            return $there[0]->ref->id;
        }
        $tax = $this->act('account.tax', 'create', [], ['name' => $name, 'amount' => 10.0, 'amount_type' => 'percent', 'type_tax_use' => 'purchase', 'company_id' => $this->scope->companyId])[0];
        $lines = $this->read('account.tax.repartition.line', [['tax_id', '=', $tax], ['repartition_type', '=', 'tax']], ['repartition_type']);
        $this->act('account.tax.repartition.line', 'write', array_map(static fn (RemoteRecord $line): int => $line->ref->id, $lines), ['account_id' => $this->idOf('account.account', [['account_type', '=', 'asset_current']])]);

        return $tax;
    }

    private function accountOfTheLab(): SalesChannelAccount
    {
        $transport = (float) $this->lab['release'] >= 19 ? OdooTransport::Json2 : OdooTransport::XmlRpc;
        $account = $this->odooEngineConnection($transport);
        $user = $this->lab['users']['catalogue'];
        $account->update(['settings' => ['base_url' => $this->lab['base_url'], 'database' => $this->lab['database'], 'login' => $user['login']]]);
        $store = app(ChannelCredentialStore::class);
        $store->save($account, ['api_key' => $user['key']]);
        $store->putRuntime($account, 'transport', $transport->value);
        $store->putRuntime($account, 'uid', (string) $user['id']);

        return $account->fresh();
    }

    private function tellAndHear(): void
    {
        OdooEvent::query()->where('state', OdooEvent::WAITING)->update(['due_at' => now()->subMinute()]);
        app(TellingRun::class)->run();
        app(HearingRun::class)->run(evenIfNotDue: true);
    }

    /** @param list<int> $expenses @return int the one receipt they stand on */
    private function postTogether(array $expenses): int
    {
        if ((float) $this->lab['release'] >= 19) {
            $this->act('hr.expense', 'action_submit', $expenses);
            $this->act('hr.expense', 'action_approve', $expenses);
            $context = ['active_ids' => $expenses, 'active_model' => 'hr.expense'];
            $window = $this->act('hr.expense.post.wizard', 'create', [], ['accounting_date' => today()->toDateString()], $context)[0];
            $this->act('hr.expense.post.wizard', 'action_post_entry', [$window], [], $context);
        } else {
            $sheet = $this->act('hr.expense.sheet', 'create', [], ['name' => 'Together', 'employee_id' => $this->lab['employee'], 'expense_line_ids' => [[6, 0, $expenses]]])[0];
            foreach (['action_submit_sheet', 'action_approve_expense_sheets', 'action_sheet_move_' . ((float) $this->lab['release'] >= 18 ? 'post' : 'create')] as $step) {
                $this->act('hr.expense.sheet', $step, [$sheet]);
            }
        }
        $receipts = array_unique(array_map(static fn (RemoteRecord $line): int => $line->values['move_id'][0], $this->read('account.move.line', [['expense_id', 'in', $expenses]], ['move_id'])));
        $this->assertCount(1, $receipts);

        return reset($receipts);
    }

    private function payInOdoo(int $bill, string $amount): void
    {
        $context = ['active_model' => 'account.move', 'active_ids' => [$bill]];
        $window = $this->act('account.payment.register', 'create', [], ['amount' => (float) $amount], $context)[0];
        $this->act('account.payment.register', 'action_create_payments', [$window], [], $context);
    }

    /** @param list<int> $ids @param array<string, mixed> $values */
    private function act(string $model, string $method, array $ids, array $values = [], array $context = []): array
    {
        $answer = app(Line::class)->call($this->account->id, fn (OdooClient $client, SalesChannelAccount $account) => $client->change($account, $model, $method, $ids, $values, ['allowed_company_ids' => [$this->scope->companyId]] + $context));
        $fault = (string) json_encode($answer->fault ?? null);
        // 17 and 18 cannot put "nothing" into words over XML-RPC: the step is done and the answer is a fault.
        $this->assertTrue($answer->ok() || str_contains($fault, 'cannot marshal None'), $model . '.' . $method . ' ' . $fault);

        return $answer->ids();
    }

    /** @param list<mixed> $where */
    private function idOf(string $model, array $where): int
    {
        return $this->read($model, $where, ['name'])[0]->ref->id;
    }

    /** @param list<mixed> $where @param list<string> $fields @return list<RemoteRecord> */
    private function read(string $model, array $where, array $fields): array
    {
        return iterator_to_array(app(ReadsOdoo::class)->all($this->scope, $model, $where, $fields), preserve_keys: false);
    }

    private function reasons(): string
    {
        return json_encode([OdooEvent::query()->get(['name', 'state', 'reason']), DB::table('odoo_writes')->get(['name', 'state', 'reason']), DB::table('odoo_cursors')->get(['model', 'reason']), DB::table('odoo_heard')->where('state', '!=', 'taken')->get(['model', 'remote_id', 'state', 'result', 'reason']), ShopExpense::query()->get(['sending_state', 'sending_reason'])], JSON_THROW_ON_ERROR);
    }
}
