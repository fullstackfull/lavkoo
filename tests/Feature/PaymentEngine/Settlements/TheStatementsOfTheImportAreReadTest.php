<?php

namespace Tests\Feature\PaymentEngine\Settlements;

use App\Models\ChannelBankLine;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementSource;
use App\Models\PaymentSettlementDifference;
use App\Models\PaymentSettlementItem;
use App\Models\PaymentSettlementShare;
use App\Models\PaymentSettlementTie;
use App\Services\Odoo\Channels\Bank\BankBook;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Channels\NotTaken;
use App\Services\Odoo\Channels\Statements\PayoutBook;
use App\Services\Odoo\Channels\Statements\SourcesOfStatements;
use App\Services\Odoo\Channels\Statements\StatementBook;
use App\Services\Odoo\Channels\Statements\StatementReader;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Settlements\Contracts\ProviderStatements;
use App\Services\Payments\Settlements\Enums\DifferenceKind;
use App\Services\Payments\Settlements\StatementsBesidePayments;
use App\Services\Payments\Settlements\StatementsOfTheImport;

/** The real import and the real bank book of "Channels", with invented files. Until that part is on this branch only the first of these can run. */
class TheStatementsOfTheImportAreReadTest extends SettlementTestCase
{
    private const HEADER = "Statement Number,Date,Reference,Gross,Fee,Currency\n";

    private const FILE = self::HEADER . "S-1,2026-12-05,ref-A,100,-3,AED\nS-1,2026-12-05,ref-B,120,-4,AED\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->forgetInstance(ProviderStatements::class);
    }

    public function test_before_the_import_is_here_nothing_was_stated(): void
    {
        $statements = app(ProviderStatements::class);
        $this->assertInstanceOf(StatementsOfTheImport::class, $statements);
        $this->assertSame([[], [], []], [$statements->of(self::SOURCE), $statements->lines('1'), $statements->transfers('1')]);
    }

    public function test_a_statement_counts_once_it_is_approved_and_the_same_file_by_another_name_adds_nothing(): void
    {
        $source = $this->theImportWithTwoPayments();
        $statement = $this->take($source, self::FILE);
        $this->assertSame(0, $this->lookAt($source), 'Nobody approved it yet.');

        app(StatementBook::class)->approve(statement: $statement, by: 2);
        $this->assertSame(4, $this->lookAt($source));
        try {
            $this->take($source, self::FILE, name: 'renamed.csv');
            $this->fail('The import took the same lines twice.');
        } catch (NotTaken) {
            $this->assertSame(1, ChannelStatement::query()->count());
        }
        $this->assertSame(0, $this->lookAt($source));
        $this->assertSame(4, PaymentSettlementTie::query()->counted()->count());
    }

    public function test_both_references_and_what_the_customer_was_shown_are_read_and_an_instalment_fee_is_a_share(): void
    {
        $source = $this->theImportWithTwoPayments();
        $this->approved($source, "Statement Number,Date,Order Id,Transaction Id,Gross,Fee,Instalment Fee,Currency,Original Currency,Original Amount\n"
            . "S-1,2026-12-05,A,ref-A,97,-3,-5,AED,SAR,100\nS-1,2026-12-05,B,not-told-before,119,-4,0,AED,KWD,10\n");
        $this->lookAt($source);

        $of = static fn (string $attempt) => PaymentSettlementItem::query()->where('attempt_key', $attempt)->sole()->ties()->counted();
        $this->assertSame([['receipt', 'provider_reference'], ['fee', 'provider_reference'], ['instalment_share', 'provider_reference']], $of('A')->orderBy('id')->get()->map(static fn (PaymentSettlementTie $tie): array => [$tie->kind->value, $tie->tied_by])->all());
        $this->assertSame('our_reference', $of('B')->first()->tied_by, 'A number of the provider nobody told us before is found by ours.');
        $this->assertSame(['SAR', 100.0, 'KWD', 10.0], [$of('A')->where('kind', 'receipt')->value('original_currency'), (float) $of('A')->where('kind', 'receipt')->value('original_amount'),
            $of('B')->where('kind', 'receipt')->value('original_currency'), (float) $of('B')->where('kind', 'receipt')->value('original_amount')]);
    }

    public function test_a_payment_that_stands_in_two_statements_is_counted_once(): void
    {
        $source = $this->theImportWithTwoPayments();
        $this->approved($source, self::FILE);
        $this->lookAt($source);

        $overlaps = $this->take($source, self::HEADER . "S-2,2026-12-05,ref-B,120,-4,AED\nS-2,2026-12-06,ref-C,50,-3,AED\n");
        foreach ($overlaps->lines()->where('may_repeat', true)->get() as $line) {
            app(StatementBook::class)->decideRepeat(line: $line, isTheSame: true, by: 2);
        }
        app(StatementBook::class)->approve(statement: $overlaps->refresh(), by: 2);
        $this->lookAt($source);

        $this->assertSame(4, PaymentSettlementTie::query()->counted()->count());
        $this->assertSame(2, PaymentSettlementItem::query()->where('provider_reference', 'ref-B')->sole()->ties()->counted()->count());
    }

    public function test_a_transfer_counts_when_the_bank_shows_all_of_it_and_what_is_short_stays_open(): void
    {
        $source = $this->theImportWithTwoPayments();
        $statement = $this->approved($source, self::FILE);
        $payout = app(PayoutBook::class)->announce(source: $source, reference: 'P-1', amount: '213', on: '2026-12-06', parts: [$statement->id => '213'], by: 1);
        $this->lookAt($source);
        $this->assertSame(['97.000000', '116.000000'], PaymentSettlementShare::query()->orderBy('item_id')->pluck('amount')->map(static fn (mixed $amount): string => bcadd((string) $amount, '0', 6))->all());
        $this->assertEquals(0, PaymentSettlementShare::query()->sum('arrived'), 'An announcement is no money.');

        $bank = app(BankBook::class)->open(told: ['name' => 'The bank', 'currency' => 'AED', 'storefront_country' => 'AE'], by: 1);
        $file = app(BankBook::class)->take(account: $bank, file: $this->file("Date,Description,Amount\n2026-12-07,First,211\n2026-12-08,Rest,2\n"), name: 'bank.csv', told: [], by: 1);
        [$first, $rest] = ChannelBankLine::query()->where('file_id', $file->id)->orderBy('line')->get()->all();
        app(BankBook::class)->payout(line: $first, payout: $payout, told: [], by: 1);
        $this->lookAt($source);
        $this->assertEquals([DifferenceKind::Fee->value => '-1', DifferenceKind::TransferShort->value => '-2'], $this->openDifferences(), 'The fee of B is one more than its rules say, and the transfer two short.');
        $this->assertSame(0, PaymentSettlementShare::query()->whereNotNull('arrived')->count(), 'Whose the missing two are is not known.');

        app(BankBook::class)->payout(line: $rest, payout: $payout, told: [], by: 1);
        $this->lookAt($source);
        $this->assertSame(2, PaymentSettlementShare::query()->whereNotNull('arrived')->count());
        $this->assertEquals([DifferenceKind::Fee->value => '-1'], $this->openDifferences(), 'The two that came do not settle the fee.');
    }

    public function test_a_statement_that_was_taken_back_is_no_longer_read(): void
    {
        $source = $this->theImportWithTwoPayments();
        $statement = $this->take($source, self::FILE);
        $statements = app(ProviderStatements::class);
        app(StatementBook::class)->takeBack(statement: $statement);

        $this->assertSame([[], [], []], [$statements->of((int) $source->id), $statements->lines((string) $statement->id), $statements->transfers((string) $statement->id)]);
    }

    /** @return array<string, string> by its kind */
    private function openDifferences(): array
    {
        return PaymentSettlementDifference::query()->whereNotNull('in_force')->orderBy('kind')->get()
            ->mapWithKeys(static fn (PaymentSettlementDifference $one): array => [$one->kind->value => bcadd((string) $one->difference, '0', 0)])->all();
    }

    private function theImportWithTwoPayments(): ChannelStatementSource
    {
        if (!class_exists(StatementBook::class)) {
            $this->markTestSkipped('The general import is on claude/odoo-channels and not on this branch yet.');
        }
        foreach (['2027_07_06_100000_create_the_settlements_of_channels', '2027_07_06_100100_create_the_bank_lines_of_companies'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        $this->app->forgetInstance(EngineTables::class);
        $this->turn(ChannelMoney::STATEMENTS, true);
        $this->turn(ChannelMoney::BANK, true);
        $source = app(SourcesOfStatements::class)->open(told: ['name' => 'A gateway', 'template' => 'gateway_statement', 'currency' => 'AED', 'storefront_country' => 'AE'], by: 1);
        $account = $this->account();
        $profile = $this->profile($account, says: ['statement_source_id' => $source->id]);
        $this->taken($this->attempt($account, 'A', '100', profile: $profile));
        $this->taken($this->attempt($account, 'B', '120', profile: $profile));

        return $source;
    }

    private function take(ChannelStatementSource $source, string $content, string $name = 'week.csv'): ChannelStatement
    {
        return app(StatementBook::class)->take(source: $source, file: app(StatementReader::class)->read(source: $source, file: $this->file($content), told: []), name: $name, by: 1)[0];
    }

    private function file(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'settlement') . '.csv';
        file_put_contents($path, $content);
        $this->beforeApplicationDestroyed(static fn () => @unlink($path));

        return $path;
    }

    private function approved(ChannelStatementSource $source, string $content): ChannelStatement
    {
        $statement = $this->take($source, $content);
        app(StatementBook::class)->approve(statement: $statement, by: 2);

        return $statement->refresh();
    }

    private function lookAt(ChannelStatementSource $source): int
    {
        return app(StatementsBesidePayments::class)->look((int) $source->id);
    }
}
