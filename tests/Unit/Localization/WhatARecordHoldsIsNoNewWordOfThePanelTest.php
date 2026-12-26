<?php

namespace Tests\Unit\Localization;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The wallet report asked for the reference of every movement as if it were a word: opening it wrote a row into the language file of the platform
 * for each order number it listed, 725 of them for one test shop, and every later page read them all again.
 */
class WhatARecordHoldsIsNoNewWordOfThePanelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
        });
    }

    public function test_a_text_the_platform_does_not_know_is_shown_as_it_is_and_kept_nowhere(): void
    {
        $words = base_path('resources/lang/en/new-messages.php');
        $before = md5_file($words);

        $this->assertSame('refund request 4711', translateIfKnown('refund request 4711'));
        $this->assertSame('', translateIfKnown(null));
        $this->assertSame($before, md5_file($words));
    }

    public function test_a_word_of_the_platform_is_translated(): void
    {
        $this->assertSame(translate('order_status'), translateIfKnown('order status'));
        $this->assertSame('Order status', translateIfKnown('order_status'));
    }

    public function test_the_screens_that_show_what_a_record_holds_do_not_ask_for_a_word(): void
    {
        foreach (['admin-views/customer/wallet/report', 'file-exports/customer-transactions', 'layouts/vendor/partials/v2/_header', 'admin-views/theme/index', 'admin-views/theme/builder'] as $view) {
            $this->assertDoesNotMatchRegularExpression(
                "/\btranslate\((str_replace\('_',\s*' ',\s*)?\\$\w+(\['(?:reference|page)'\]|->reference|->title)/",
                (string) file_get_contents(resource_path("views/$view.blade.php")),
                $view,
            );
        }
    }
}
