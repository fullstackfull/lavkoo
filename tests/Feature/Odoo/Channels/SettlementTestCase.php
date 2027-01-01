<?php

namespace Tests\Feature\Odoo\Channels;

use App\Models\ChannelBankAccount;
use App\Models\ChannelBankLine;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementSource;
use App\Services\Odoo\Channels\Bank\BankBook;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Channels\FiguresOfStatements;
use App\Services\Odoo\Channels\SettlementFigures;
use App\Services\Odoo\Channels\Statements\ReadFile;
use App\Services\Odoo\Channels\Statements\SourcesOfStatements;
use App\Services\Odoo\Channels\Statements\StatementBook;
use App\Services\Odoo\Channels\Statements\StatementReader;
use App\Services\Platform\Policy;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\LanguageFiles;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/** The world of the settlements: every account, number and amount is invented, and no call leaves. */
abstract class SettlementTestCase extends AdminPagesTestCase
{
    private const MIGRATIONS = ['2027_07_06_100000_create_the_settlements_of_channels.php', '2027_07_06_100100_create_the_bank_lines_of_companies.php'];

    private const TABLES = [
        'channel_bank_uses', 'channel_bank_lines', 'channel_bank_accounts', 'channel_payout_parts', 'channel_payouts', 'channel_statement_lines', 'channel_statements', 'channel_statement_files', 'channel_statement_sources',
    ];

    private const SECONDS_FOR_ANOTHER_RUN = 5;

    protected const HEADER = "Statement Number,Date,Type,Order ID,Amount,Currency\n";

    /** 1,000 sold, 100 given back, 90 commission, 30 of other fees, 50 held back: 730 are owed. */
    protected const A_WEEK = self::HEADER
        . "S-1,2027-01-04,Sale,1001,600,SAR\n"
        . "S-1,2027-01-04,Sale,1002,400,SAR\n"
        . "S-1,2027-01-05,Refund,1002,-100,SAR\n"
        . "S-1,2027-01-05,Commission,1001,-90,SAR\n"
        . "S-1,2027-01-06,Storage fee,,-30,SAR\n"
        . "S-1,2027-01-07,Reserve,,-50,SAR\n";

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::MIGRATIONS as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
        $this->switch(ChannelMoney::STATEMENTS, ChannelMoney::BANK);
    }

    protected function tearDown(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
        $written = $this->wordsThisTestWrote();
        // Past the check of AdminPagesTestCase, which compares the files themselves and so blames a test for what another run wrote meanwhile.
        TestCase::tearDown();
        $this->assertSame([], $written, 'a word without a translation was written into resources/lang');
    }

    /**
     * A word of another run in this tree goes away when that run puts the files back, a word of this test does not.
     *
     * @return array<string, list<string>>
     */
    private function wordsThisTestWrote(): array
    {
        $until = microtime(true) + self::SECONDS_FOR_ANOTHER_RUN;
        do {
            $isAlone = LanguageFiles::otherLiveRuns() === [];
            $written = LanguageFiles::keysWritten();
            $mayBeOfAnother = $written !== [] && !$isAlone && microtime(true) < $until;
            if ($mayBeOfAnother) {
                usleep(50000);
            }
        } while ($mayBeOfAnother);

        return $written;
    }

    protected function switch(string ...$on): void
    {
        foreach ([ChannelMoney::STATEMENTS, ChannelMoney::BANK, ChannelMoney::COSTS] as $switch) {
            WalletTables::setSetting($switch, in_array($switch, $on, true) ? '1' : '0');
        }
        $this->app->forgetInstance(Policy::class);
    }

    protected function source(array $with = []): ChannelStatementSource
    {
        return app(SourcesOfStatements::class)->open(told: $with + ['name' => 'A marketplace', 'template' => 'any_marketplace', 'currency' => 'SAR', 'storefront_country' => 'SA'], by: 1);
    }

    protected function bank(array $with = []): ChannelBankAccount
    {
        return app(BankBook::class)->open(told: $with + ['name' => 'The bank', 'currency' => 'SAR', 'storefront_country' => 'SA'], by: 1);
    }

    protected function file(string $content, string $name = 'file.csv'): string
    {
        $path = sys_get_temp_dir() . '/settlement-' . bin2hex(random_bytes(8)) . '-' . $name;
        file_put_contents($path, $content);
        $this->beforeApplicationDestroyed(static fn () => @unlink($path));

        return $path;
    }

    protected function read(ChannelStatementSource $source, string $content, array $told = []): ReadFile
    {
        return app(StatementReader::class)->read(source: $source, file: $this->file($content), told: $told);
    }

    protected function take(ChannelStatementSource $source, string $content, array $told = [], string $name = 'week.csv'): ChannelStatement
    {
        return app(StatementBook::class)->take(source: $source, file: $this->read($source, $content, $told), name: $name, by: 1)[0];
    }

    protected function figures(ChannelStatement $statement): SettlementFigures
    {
        return app(FiguresOfStatements::class)->of($statement);
    }

    /** @return list<ChannelBankLine> */
    protected function bankLines(ChannelBankAccount $account, string $lines, string $header = "Date,Description,Amount\n", array $told = []): array
    {
        $file = app(BankBook::class)->take(account: $account, file: $this->file($header . $lines), name: 'bank.csv', told: $told, by: 1);

        return ChannelBankLine::query()->where('file_id', $file->id)->orderBy('line')->get()->all();
    }
}
