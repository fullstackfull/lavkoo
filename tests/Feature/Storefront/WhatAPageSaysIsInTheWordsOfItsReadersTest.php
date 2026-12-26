<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use App\Services\Storefront\ProductPageSignalsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The review board's findings on the words of a page: a language by its own name, a date in the language of the page, and no hurry that is not real. */
class WhatAPageSaysIsInTheWordsOfItsReadersTest extends TestCase
{
    private const TABLES = ['stock_clearance_products', 'stock_clearance_setups', 'flash_deal_products', 'flash_deals'];

    protected function tearDown(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_a_language_is_offered_by_the_name_its_readers_know(): void
    {
        $this->assertSame('العربية', languageNameForItsReaders(code: 'sa', name: 'Arabic'));
        $this->assertSame('English', languageNameForItsReaders(code: 'en', name: 'english'));
        $this->assertSame('لغة المتجر', languageNameForItsReaders(code: 'sa', name: 'لغة المتجر'), 'a name the shop chose is left as it is');
    }

    public function test_a_date_is_written_in_the_language_of_the_page(): void
    {
        session()->put('local', 'sa');
        $this->assertSame('26 ديسمبر, 2026 09:54 م', dateForItsReaders(date: '2026-12-26 21:54:00', format: 'd M, Y h:i A'));

        session()->put('local', 'en');
        $this->assertSame('26 Dec, 2026 09:54 PM', dateForItsReaders(date: '2026-12-26 21:54:00', format: 'd M, Y h:i A'));
        $this->assertSame('', dateForItsReaders(date: null, format: 'd M, Y'));
    }

    public function test_only_a_discount_with_a_last_day_is_called_limited_in_time(): void
    {
        $this->buildTheDeals();
        $signals = app(ProductPageSignalsService::class);
        $product = (new Product())->forceFill(['id' => 5]);

        $this->assertFalse($signals->discountHasALastDay(product: $product), 'a discount of the product itself ends on no day');

        DB::table('flash_deals')->insert(['id' => 1, 'deal_type' => 'flash_deal', 'status' => 1, 'start_date' => now()->subDays(9), 'end_date' => now()->subDay()]);
        DB::table('flash_deal_products')->insert(['flash_deal_id' => 1, 'product_id' => 5]);
        $this->assertFalse($signals->discountHasALastDay(product: $product), 'a deal that is over makes no hurry');

        DB::table('flash_deals')->where('id', 1)->update(['end_date' => now()->addDay()]);
        $this->assertTrue($signals->discountHasALastDay(product: $product));
    }

    private function buildTheDeals(): void
    {
        Schema::create('flash_deals', static function (Blueprint $table): void {
            $table->id();
            $table->string('deal_type')->nullable();
            $table->boolean('status')->default(0);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
        });
        Schema::create('flash_deal_products', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('flash_deal_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
        });
        Schema::create('stock_clearance_setups', static function (Blueprint $table): void {
            $table->id();
            $table->boolean('is_active')->default(0);
            $table->dateTime('duration_start_date')->nullable();
            $table->dateTime('duration_end_date')->nullable();
            $table->string('offer_active_time')->nullable();
            $table->time('offer_active_range_start')->nullable();
            $table->time('offer_active_range_end')->nullable();
        });
        Schema::create('stock_clearance_products', static function (Blueprint $table): void {
            $table->id();
            $table->integer('product_id')->nullable();
            $table->integer('setup_id')->nullable();
            $table->string('added_by')->default('admin');
            $table->boolean('is_active')->default(0);
        });
    }
}
