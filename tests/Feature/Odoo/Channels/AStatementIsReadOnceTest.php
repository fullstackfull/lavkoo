<?php

namespace Tests\Feature\Odoo\Channels;

use App\Models\ChannelPayout;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementFile;
use App\Models\ChannelStatementLine;
use App\Services\Odoo\Channels\MovementGroup;
use App\Services\Odoo\Channels\MovementKind;
use App\Services\Odoo\Channels\NotTaken;
use App\Services\Odoo\Channels\Statements\StatementBook;
use App\Services\Odoo\Channels\Statements\StatementReader;
use App\Services\Odoo\Channels\Statements\StatementTemplates;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/** What a file of a source holds, in every way they write it, and that a line of it counts once. */
class AStatementIsReadOnceTest extends SettlementTestCase
{
    private function isRefused(callable $what): string
    {
        try {
            $what();
        } catch (NotTaken $refusal) {
            return $refusal->getMessage();
        }
        $this->fail('it was taken');
    }

    /** Each source as it is known to write: 1,000 sold with 90 commission leave 910, whatever the signs and the columns. */
    public static function sources(): array
    {
        return [
            'amazon' => ['amazon_settlement_v2', "settlement-id\tsettlement-start-date\tsettlement-end-date\tdeposit-date\ttotal-amount\tcurrency\ttransaction-type\torder-id\tamount-type\tamount-description\tamount\n"
                . "77\t2027-01-01\t2027-01-14\t2027-01-16\t910.00\tSAR\t\t\t\t\t\n77\t\t\t\t\tSAR\tOrder\tA-1\tItemPrice\tPrincipal\t1000.00\n77\t\t\t\t\tSAR\tOrder\tA-1\tItemFees\tCommission\t-90.00\n", '77'],
            'trendyol' => ['trendyol_account', "Statement No,Date,Transaction Type,Order Number,Sale Amount,Commission Amount,Seller Revenue,Currency\n77,2027-01-02,Sale,T-1,1000,90,910,SAR\n", '77'],
            'noon' => ['noon_statement_detail', "statement_nr,statement_date,order_nr,transaction_type,offer_price,referral_fee,total_payment,currency_code\n77,2027-01-02,N-1,Order,1000,-90,910,SAR\n", '77'],
            'gateway' => ['gateway_statement', "Settlement No,Date,Order ID,Type,Gross,Fee,Net,Currency\n77,2027-01-02,1,Payment,1000,90,910,SAR\n", '77'],
            'carrier' => ['carrier_statement', "Statement No,Date,Order ID,COD Amount,COD Fee,Net Payable,Currency\n77,2027-01-02,1,1000,90,910,SAR\n", '77'],
            'another' => ['any_marketplace', "Statement No;Date;Type;Order ID;Amount;Currency\n77;2027-01-02;Sale;1;1.000,00;SAR\n77;2027-01-02;Commission;1;-90,00;SAR\n", '77'],
        ];
    }

    #[DataProvider('sources')]
    public function test_every_source_says_the_same_in_its_own_way(string $template, string $file, string $number): void
    {
        $figures = $this->figures($statement = $this->take($this->source(['template' => $template]), $file));

        $this->assertSame([$number, '910.000000', '1000.000000', '-90.000000', 0], [
            $statement->number, $figures->payable()->toStorage(), $figures->of(MovementGroup::Sale)->toStorage(), $figures->of(MovementGroup::Fee)->toStorage(), $figures->linesAside,
        ]);
        $this->assertTrue($figures->canBeApproved());
    }

    public function test_the_preview_writes_nothing_and_says_what_it_found(): void
    {
        $read = $this->read($this->source(), "Statement Number,Date,Type,Order ID,Amount,Colour\nS-1,2027-01-04,Sale,1,100,red\nS-1,2027-01-04,Moon tax levy,1,-7,red\n");

        $this->assertSame([['colour'], ['Moon tax levy' => 1], 'type'], [$read->unused, $read->unknown, $read->columns['label']]);
        $this->assertSame([0, 0], [ChannelStatement::count(), ChannelStatementFile::count()]);
    }

    public function test_an_unknown_fee_stands_under_no_heading_until_a_person_names_it(): void
    {
        $source = $this->source();
        $statement = $this->take($source, self::HEADER . "S-1,2027-01-04,Sale,1,100,SAR\nS-1,2027-01-04,Handling of moonlight,1,-7,SAR\n");
        $figures = $this->figures($statement);
        $this->assertSame(['93.000000', '0.000000', '-7.000000', 1], [$figures->payable()->toStorage(), $figures->of(MovementGroup::Fee)->toStorage(), $figures->aside->toStorage(), $figures->linesAside]);
        $book = app(StatementBook::class);
        $this->isRefused(static fn () => $book->approve($statement, 1));

        $this->assertSame(1, $book->decideKind(source: $source, label: 'Handling of moonlight', kind: MovementKind::Packaging, by: 1));
        $book->approve($statement, 1);
        $this->assertSame('-7.000000', $this->figures($statement)->kind(MovementKind::Packaging)->toStorage());

        $next = $this->take($source->fresh(), self::HEADER . "S-2,2027-01-14,Handling of  Moonlight,2,-3,SAR\n", name: 'next.csv');
        $this->assertSame(MovementKind::Packaging, $next->lines()->sole()->kind);
    }

    public function test_the_same_file_under_another_name_or_in_another_format_is_the_same_file(): void
    {
        $source = $this->source();
        $this->take($source, self::A_WEEK);
        $lines = array_filter(explode("\n", self::A_WEEK));
        $mixed = $lines[0] . "\n" . implode("\n", array_reverse(array_slice($lines, 1))) . "\n";
        $excel = sys_get_temp_dir() . '/settlement-' . bin2hex(random_bytes(8)) . '.xlsx';
        $writer = new Writer();
        $writer->openToFile($excel);
        foreach ($lines as $line) {
            $writer->addRow(Row::fromValues(explode(',', $line)));
        }
        $writer->close();
        $this->beforeApplicationDestroyed(static fn () => @unlink($excel));

        foreach ([$this->file(self::A_WEEK), $this->file($mixed), $excel] as $again) {
            $read = app(StatementReader::class)->read(source: $source, file: $again);
            $this->assertStringContainsString('week.csv', $this->isRefused(static fn () => app(StatementBook::class)->take(source: $source, file: $read, name: 'renamed.csv', by: 1)));
        }
        $this->assertSame([1, 6, 1], [ChannelStatement::count(), ChannelStatementLine::count(), ChannelStatementFile::count()]);
    }

    public function test_a_file_that_overlaps_brings_only_what_is_new_where_the_source_does_not_number(): void
    {
        $source = $this->source();
        $header = "Date,Type,Order ID,Amount\n";
        $this->take($source, $header . "2027-01-01,Sale,1,100\n2027-01-02,Sale,2,200\n2027-01-02,Sale,2,200\n", ['number' => 'January, first']);
        $second = $this->take($source, $header . "2027-01-02,Sale,2,200\n2027-01-02,Sale,2,200\n2027-01-03,Sale,3,300\n", ['number' => 'January, second', 'payable' => '700'], 'second.csv');

        $this->assertSame(['300.000000', null], [$this->figures($second)->payable()->toStorage(), $second->payable_stated]);
        $this->assertSame([1, 2], [ChannelStatementFile::latest('id')->first()->lines_taken, ChannelStatementFile::latest('id')->first()->lines_known]);
        $this->assertSame(4, ChannelStatementLine::count(), 'two equal lines of one file are two');
    }

    public function test_the_same_line_in_two_numbered_statements_waits_for_a_person(): void
    {
        $source = $this->source();
        $this->take($source, self::HEADER . "S-1,2027-01-04,Subscription,,-99,SAR\nS-1,2027-01-04,Sale,1,500,SAR\n");
        $second = $this->take($source, self::HEADER . "S-2,2027-01-04,Subscription,,-99,SAR\nS-2,2027-01-14,Sale,2,500,SAR\n", name: 'second.csv');
        $this->assertSame([1, false], [$this->figures($second)->linesThatMayRepeat, $this->figures($second)->canBeApproved()]);

        app(StatementBook::class)->decideRepeat(line: $second->lines()->where('may_repeat', true)->sole(), isTheSame: true, by: 1);
        $this->assertSame(['500.000000', true], [$this->figures($second)->payable()->toStorage(), $this->figures($second)->canBeApproved()]);
    }

    public function test_a_number_that_is_here_with_other_lines_is_not_written_over(): void
    {
        $source = $this->source();
        $statement = $this->take($source, self::A_WEEK);
        $other = self::HEADER . "S-1,2027-01-04,Sale,1001,601,SAR\n";
        $this->isRefused(fn () => $this->take($source, $other, name: 'corrected.csv'));
        $this->assertSame([1, 6], [ChannelStatement::count(), ChannelStatementLine::count()]);

        app(StatementBook::class)->takeBack($statement);
        $this->assertSame('601.000000', $this->figures($this->take($source, $other, name: 'corrected.csv'))->payable()->toStorage());
    }

    public function test_what_was_taken_back_may_come_again(): void
    {
        $source = $this->source();
        foreach (range(1, 5) as $time) {
            $statement = $this->take($source, self::A_WEEK);
            $this->assertSame('730.000000', $this->figures($statement)->payable()->toStorage());
            app(StatementBook::class)->takeBack($statement);
        }
        $this->assertSame(0, ChannelStatement::query()->inForce()->count());
    }

    /** @return array<string, array{0: string}> */
    public static function unclear(): array
    {
        return [
            'a figure that is a thousand or one' => [self::HEADER . "S-1,2027-01-04,Sale,1,\"1,234\",SAR\n"],
            'a figure that is a word' => [self::HEADER . "S-1,2027-01-04,Sale,1,many,SAR\n"],
            'a day of two months' => [self::HEADER . "S-1,03/04/2027,Sale,1,10,SAR\n"],
            'another currency' => [self::HEADER . "S-1,2027-01-04,Sale,1,10,SAR\nS-1,2027-01-04,Sale,1,10,AED\n"],
            'no number' => ["Date,Type,Amount\n2027-01-04,Sale,10\n"],
            'fees with no sign and nothing beside them' => ["Statement No,Date,Gross,Fee\n1,2027-01-04,100,9\n"],
            'no column of an amount' => ["Statement No,Date,Type\n1,2027-01-04,Sale\n"],
            'nothing at all' => [''],
        ];
    }

    #[DataProvider('unclear')]
    public function test_what_may_mean_two_things_is_refused_and_not_guessed(string $file): void
    {
        $source = $this->source(['template' => str_contains($file, 'Gross') ? 'gateway_statement' : 'any_marketplace']);
        $read = $this->read($source, $file);

        $this->assertFalse($read->canBeTaken());
        $this->assertNotSame([], $read->refusals);
        $this->isRefused(static fn () => app(StatementBook::class)->take(source: $source, file: $read, name: 'x.csv', by: 1));
        $this->assertSame(0, ChannelStatementFile::count());
    }

    public function test_a_net_amount_and_its_parts_are_not_added_and_the_rest_is_set_aside(): void
    {
        $file = "Statement No,Date,Order ID,Gross,Fee,VAT,Net,Type\n1,2027-01-04,1,100,10,1.50,88.50,Payment\n1,2027-01-04,2,100,10,1.50,85.50,Payment\n";
        $figures = $this->figures($this->take($this->source(['template' => 'gateway_statement']), $file));

        $this->assertSame(['174.000000', '200.000000', '-20.000000', '-3.000000', '-3.000000'], [
            $figures->payable()->toStorage(), $figures->of(MovementGroup::Sale)->toStorage(), $figures->of(MovementGroup::Fee)->toStorage(), $figures->kind(MovementKind::FeeTax)->toStorage(), $figures->aside->toStorage(),
        ]);
    }

    public function test_a_total_that_differs_from_the_paper_stays_a_difference(): void
    {
        $statement = $this->take($this->source(), self::A_WEEK, ['payable' => '731']);
        $this->assertFalse($this->figures($statement)->agreesWithThePaper());
        $this->isRefused(static fn () => app(StatementBook::class)->approve($statement, 1));
        $this->assertSame('730.000000', $this->figures($statement)->payable()->toStorage());
    }

    public function test_a_transfer_on_the_statement_is_a_payout_and_no_sale(): void
    {
        $statement = $this->take($this->source(), self::A_WEEK . "S-1,2027-01-10,Payout,BANK-7,-700,SAR\n");
        $figures = $this->figures($statement);

        $this->assertSame(['730.000000', '700.000000', '30.000000', '1000.000000'], [$figures->payable()->toStorage(), $figures->announced->toStorage(), $figures->closing()->toStorage(), $figures->of(MovementGroup::Sale)->toStorage()]);
        $this->assertSame(['700.000000', '2027-01-10'], [Money::of(ChannelPayout::sole()->amount)->toStorage(), ChannelPayout::sole()->announced_on->toDateString()]);
    }

    public function test_who_pays_for_a_discount_and_who_ships_are_said_or_left_open(): void
    {
        $statement = $this->take($this->source(), "Statement No,Date,Type,Order ID,Amount,Fulfillment\n1,2027-01-04,Sale,1,100,FBN\n1,2027-01-04,Seller coupon,1,-5,FBP\n1,2027-01-04,Noon promo,2,-6,\n1,2027-01-04,Discount,3,-7,\n");
        $this->assertSame([['channel', null], ['seller', 'seller'], [null, 'channel'], [null, null]], $statement->lines()->orderBy('line')->get()->map(static fn ($line): array => [$line->fulfilled_by, $line->funded_by])->all());
    }

    public function test_a_break_in_the_middle_leaves_nothing_behind(): void
    {
        $source = $this->source();
        $read = $this->read($source, self::A_WEEK);
        ChannelPayout::creating(static fn () => throw new RuntimeException('cut'));
        try {
            app(StatementBook::class)->take(source: $source, file: $this->read($source, self::A_WEEK, ['paid_on' => '2027-01-10']), name: 'a.csv', by: 1);
            $this->fail('it went through');
        } catch (RuntimeException) {
        } finally {
            ChannelPayout::flushEventListeners();
        }
        $this->assertSame([0, 0, 0], [ChannelStatement::count(), ChannelStatementLine::count(), ChannelStatementFile::count()]);
        app(StatementBook::class)->take(source: $source, file: $read, name: 'a.csv', by: 1);
        $this->assertSame(1, ChannelStatement::count());
    }

    public function test_two_at_once_are_stopped_by_the_table_itself(): void
    {
        $line = $this->take($this->source(), self::A_WEEK)->lines()->first();
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('channel_statement_lines')->insert(array_diff_key($line->getRawOriginal(), ['id' => null]));
    }

    public function test_two_accounts_and_two_countries_are_never_one_source(): void
    {
        $saudi = $this->source(['name' => 'Here']);
        $kuwaiti = $this->source(['name' => 'Here', 'storefront_country' => 'KW', 'currency' => 'KWD']);
        $this->take($saudi, self::A_WEEK);
        $this->take($kuwaiti, str_replace('SAR', 'KWD', self::A_WEEK));
        $this->assertSame(2, ChannelStatement::count());
        $this->isRefused(fn () => $this->source(['name' => 'here']));
    }

    public function test_no_template_says_it_was_compared_with_its_source(): void
    {
        foreach (app(StatementTemplates::class)->all() as $template) {
            $this->assertNull($template->checkedOn, $template->key . ' says it was checked: write down in docs/odoo/channels.md against which page');
        }
    }
}
