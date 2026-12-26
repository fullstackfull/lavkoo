<?php

namespace Tests\Feature\Theme;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The list of pages asked for the name an owner had typed as if it were a word of the panel, so opening it wrote that name into the language
 * file of the platform, and a page named after a known word was shown under another name. Only the pages the platform itself has are translated.
 */
class TheNameAnOwnerGaveAPageIsNotAWordOfThePanelTest extends TestCase
{
    public function test_the_name_an_owner_typed_is_shown_as_it_was_typed(): void
    {
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
        });
        preg_match('/<div class="fw-bold">.*\$page\[\'title\'\].*<\/div>/', (string) file_get_contents(resource_path('views/admin-views/app-builder/pages.blade.php')), $name);
        $shown = static fn (string $kind): string => strip_tags(Blade::render($name[0], ['page' => ['kind' => $kind, 'title' => 'order_status']], deleteCachedView: true));

        $this->assertSame('order_status', $shown('custom'));
        $this->assertSame(translate('order_status'), $shown('system'));
        $this->assertNotSame('order_status', $shown('system'));
    }
}
