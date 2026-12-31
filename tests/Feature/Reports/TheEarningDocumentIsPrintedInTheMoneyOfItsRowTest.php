<?php

namespace Tests\Feature\Reports;

use App\Http\Controllers\Admin\ReportController;
use App\Utils\BackEndHelper;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\View\View as PageView;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsReportScreenSales;

/**
 * The document an operator downloads from one line of the earning screen says what that line says, in the money that line is in; and the wallets of all
 * the shops, which stand on the vendors' earning screen, name a currency only while every sale in them was made in it (d:144).
 *
 * The document is asked for with the form the line itself holds, so a field the page does not post is a field the document does not have.
 */
class TheEarningDocumentIsPrintedInTheMoneyOfItsRowTest extends ApiAddressTestCase
{
    use BuildsReportScreenSales;

    private const DOCUMENT = 'admin-views.report.admin-earning-duration-wise-pdf';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildReportScreenWorld();
        $this->answerWithTheDocumentItself();
    }

    /** The page the route prints, before it is made a file: making the file fetches the page's stylesheet from the network. */
    private function answerWithTheDocumentItself(): void
    {
        $rendering = false;
        View::composer(self::DOCUMENT, static function (PageView $document) use (&$rendering): void {
            if (!$rendering) {
                $rendering = true;
                $html = $document->render();
                $rendering = false;
                throw new HttpResponseException(response($html));
            }
        });
    }

    /** @return iterable<string, array{0: bool}> the reading of the screen's own cards, which each line of its table is independent of */
    public static function howTheCardsAreTotalled(): iterable
    {
        yield 'as it ships' => [false];
        yield 'a block per currency' => [true];
    }

    #[DataProvider('howTheCardsAreTotalled')]
    public function test_each_line_of_the_screen_prints_its_document_in_its_own_currency(bool $aBlockPerCurrency): void
    {
        $this->setSetting('currency_model', 'single_currency');
        $this->printABlockPerCurrency(on: $aBlockPerCurrency);
        $this->thePlatformSells(orderId: 101, amount: 20.255, commission: 1.505, money: self::DINARS);
        $this->thePlatformSells(orderId: 102, amount: 90.25, commission: 4.75, money: self::RIYALS);

        $documents = array_map($this->documentOf(...), $this->linesOfTheScreen());

        $this->assertCount(2, $documents, 'the premise: one line for each currency of the period');
        foreach (['KD' => ["20.255\u{00A0}KD", "1.505\u{00A0}KD"], 'SAR' => ["90.25\u{00A0}SAR", "4.75\u{00A0}SAR"]] as $sign => $figures) {
            $itsOwn = array_values(array_filter($documents, static fn (array $figuresOf): bool => str_contains(implode($figuresOf), $sign)));
            $this->assertCount(1, $itsOwn, $sign);
            $this->assertSame($figures, [$itsOwn[0][0], $itsOwn[0][1]], 'the in-house earning and the commission');
            $this->assertCount(8, preg_grep('/\d\x{00A0}' . $sign . '$/u', $itsOwn[0]), 'not one of the eight figures is in another money');
        }
    }

    /** @return iterable<string, array{0: string}> */
    public static function howTheStoreHoldsItsMoney(): iterable
    {
        yield 'a store of one currency' => ['single_currency'];
        yield 'a store that converts by rates' => ['multi_currency'];
    }

    /** A sale that records no currency is one of the store as it ships: its document has the figures it always had. */
    #[DataProvider('howTheStoreHoldsItsMoney')]
    public function test_a_line_that_names_no_currency_prints_what_it_always_printed(string $model): void
    {
        $this->setSetting('currency_model', $model);
        $this->thePlatformSells(orderId: 101, amount: 90.256, commission: 4.756, money: self::NOTHING_RECORDED);

        [$line] = $this->linesOfTheScreen();
        $posted = $this->fieldsOf($line);

        $this->assertArrayNotHasKey('currency_code', $posted);
        $this->assertSame(
            array_map(
                static fn (string $figure): string => BackEndHelper::set_symbol(BackEndHelper::usd_to_currency($posted[$figure])),
                ['inhouse_earning', 'admin_commission', 'shipping_earn', 'deliveryman_incentive', 'discount_given', 'total_tax', 'refund_given', 'total_earning'],
            ),
            $this->documentOf($line),
        );
    }

    /** @return iterable<string, array{0: string, 1: int}> how the store holds its money, and the lines the two sales then are */
    public static function howAnUnrecordedSaleIsPrinted(): iterable
    {
        yield 'as the recorded one is, in a store of one currency' => ['single_currency', 1];
        yield 'at a rate of today, in a store that converts' => ['multi_currency', 2];
    }

    #[DataProvider('howAnUnrecordedSaleIsPrinted')]
    public function test_a_sale_that_records_no_currency_stands_with_the_shops_own_where_both_are_one_money(string $model, int $lines): void
    {
        $this->setSetting('currency_model', $model);
        $this->thePlatformSells(orderId: 101, amount: 90, commission: 4, money: self::NOTHING_RECORDED);
        $this->thePlatformSells(orderId: 102, amount: 10, commission: 1, money: self::RIYALS);

        $shown = $this->linesOfTheScreen();

        $this->assertCount($lines, $shown);
        if ($lines === 1) {
            $this->assertSame(["100.00\u{00A0}SAR", "5.00\u{00A0}SAR"], array_slice($this->documentOf($shown[0]), 0, 2));
        }
    }

    public function test_a_currency_that_is_no_code_and_a_rate_that_is_no_number_are_refused(): void
    {
        $this->openThePanel(of: 'admin');
        $complete = ['duration' => 'this_year'] + array_fill_keys(ReportController::EARNING_DOCUMENT_FIGURES, '1');

        $this->postJson(route('admin.report.admin-earning-duration-download-pdf'), $complete + ['currency_code' => 'not a code', 'currency_rate' => 'one'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['currency_code', 'currency_rate']);
    }

    // ---------------------------------------------------------------- the wallets of the shops

    /** @return iterable<string, array{0: list<array<string, mixed>>, 1: string, 2: string}> what was sold in, what the three figures end with, the chart's sign */
    public static function whatTheShopsSoldIn(): iterable
    {
        yield 'riyals alone' => [[self::RIYALS], "1,234.50\u{00A0}SAR", 'SAR'];
        yield 'sales that record nothing' => [[self::NOTHING_RECORDED], "1,234.50\u{00A0}SAR", 'SAR'];
        yield 'dinars alone' => [[self::DINARS], "1,234.500\u{00A0}KD", 'KD'];
        yield 'both' => [[self::RIYALS, self::DINARS], '1,234.500', 'Several currencies added together'];
    }

    /** @param list<array<string, mixed>> $moneys */
    #[DataProvider('whatTheShopsSoldIn')]
    public function test_the_wallets_of_all_the_shops_name_a_currency_only_while_they_are_in_one(array $moneys, string $written, string $sign): void
    {
        $this->setSetting('currency_model', 'single_currency');
        foreach ($moneys as $index => $money) {
            $this->sell(orderId: 201 + $index, amount: 10, money: $money);
        }
        DB::table('seller_wallets')->delete();
        DB::table('seller_wallets')->insert(['seller_id' => self::FIRST_VENDOR, 'total_earning' => 1234.5, 'withdrawn' => 0, 'pending_withdraw' => 0]);

        $this->openThePanel(of: 'admin');
        $page = $this->get(route('admin.report.vendor-earning'))->assertOk()->getContent();

        $this->assertStringContainsString('<b>' . $written . '</b>', $page);
        $this->assertStringContainsString('<b dir="ltr">' . (count($moneys) > 1 ? '' : $sign) . '1.2K+</b>', $page, 'the sum over the ribbon');
        $this->assertSame(count($moneys) > 1, str_contains($page, '<span>' . $sign . '</span>'), 'a sum over two currencies says that it is one');
    }

    // ---------------------------------------------------------------- reading the page

    /** An order of the platform's own goods and one of a vendor's, so that both of the first two columns hold something. */
    private function thePlatformSells(int $orderId, float $amount, float $commission, array $money): void
    {
        $this->sell(
            orderId: $orderId, amount: $amount, money: $money, order: ['seller_is' => 'admin', 'seller_id' => 1],
            settlement: ['seller_is' => 'admin', 'seller_id' => 1],
        );
        $this->sell(orderId: $orderId + 50, amount: 10, money: $money, order: ['admin_commission' => $commission], settlement: ['admin_commission' => $commission]);
    }

    /** @return list<DOMElement> the form of each line of the table */
    private function linesOfTheScreen(): array
    {
        $this->openThePanel(of: 'admin');
        $page = new DOMDocument();
        @$page->loadHTML('<?xml encoding="utf-8"?>' . $this->get(route('admin.report.admin-earning'))->assertOk()->getContent());

        return array_values(array_filter(
            iterator_to_array((new DOMXPath($page))->query('//form[@action="' . route('admin.report.admin-earning-duration-download-pdf') . '"]')),
            fn (DOMElement $form): bool => (float) $this->fieldsOf($form)['total_earning'] !== 0.0,
        ));
    }

    /** @return array<string, string> */
    private function fieldsOf(DOMElement $form): array
    {
        $fields = [];
        foreach ($form->getElementsByTagName('input') as $input) {
            $fields[$input->getAttribute('name')] = $input->getAttribute('value');
        }
        unset($fields['_token']);

        return $fields;
    }

    /** @return list<string> the eight figures of the document this line's own button asks for, in the order they are printed */
    private function documentOf(DOMElement $line): array
    {
        $html = $this->post(route('admin.report.admin-earning-duration-download-pdf'), $this->fieldsOf($line))->assertOk()->getContent();
        preg_match_all('/<td align="(?:left|right)"><span dir="ltr">\s*([^<]*\d[^<]*?)\s*</u', $html, $figures);

        return $figures[1];
    }
}
