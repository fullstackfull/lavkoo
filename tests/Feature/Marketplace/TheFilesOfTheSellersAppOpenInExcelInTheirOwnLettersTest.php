<?php

namespace Tests\Feature\Marketplace;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\Support\ReadsAFileAsExcelDoes;
use Tests\TestCase;

/**
 * A seller saves two files out of the app and opens them on a computer: the statement of the account and the products a bulk change refused. Neither had the mark Excel takes the letters from.
 */
class TheFilesOfTheSellersAppOpenInExcelInTheirOwnLettersTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use GrantsSellerMarkets;
    use ReadsAFileAsExcelDoes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheSellerLedger();
        $this->createTheSellerCentreTables();
        DB::table('business_settings')->updateOrInsert(['type' => 'language'], ['value' => json_encode([['id' => 1, 'name' => 'Arabic', 'direction' => 'rtl', 'code' => 'sa', 'status' => 1, 'default' => true]])]);
        Cache::flush();
        $this->withHeader('lang', 'ar');
    }

    protected function tearDown(): void
    {
        $this->dropTheSellerCentreTables();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_the_statement_is_read_as_it_was_written(): void
    {
        $this->insertLedgerEntry(sellerId: self::SELLER, currency: 'SAR', credit: 100, debit: 0, description: 'تسوية شهر تشرين الثاني');

        $lines = $this->linesInExcel(file: $this->sellerApi('get', 'seller-center/statement/export'));

        $this->assertMatchesRegularExpression('/^\p{Arabic}/u', $lines[0][0], 'the head of the first column is a word, with no mark before it');
        $this->assertSame('تسوية شهر تشرين الثاني', $lines[1][2]);
    }

    public function test_the_products_a_bulk_change_refused_are_read_as_they_are_called(): void
    {
        $this->insertBulkJob(id: 1, sellerId: self::SELLER, productIds: [11]);
        DB::table('seller_bulk_jobs')->where('id', 1)->update(['failures' => json_encode([['product_id' => 11, 'name' => 'كريم الورد', 'reason' => 'bulk_reason_unexpected_error']])]);

        $lines = $this->linesInExcel(file: $this->sellerApi('get', 'seller-center/bulk-jobs/1/failures'));

        $this->assertMatchesRegularExpression('/^\p{Arabic}/u', $lines[0][0]);
        $this->assertSame(['11', 'كريم الورد'], array_slice($lines[1], 0, 2));
        $this->assertMatchesRegularExpression('/^\p{Arabic}/u', $lines[1][2]);
    }

    /** @return list<list<string>> */
    private function linesInExcel(TestResponse $file): array
    {
        $written = $file->assertOk()->streamedContent();

        return array_map(static fn (string $line): array => str_getcsv($line), explode("\n", trim($this->asExcelReads(file: $written))));
    }
}
