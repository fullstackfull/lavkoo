<?php

namespace Tests\Feature\Storefront;

use App\Models\StorefrontLegalDocument;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The small check of the Saudi legal baseline importer (I2-01) — code-completion phase, so it covers what an importer of legal texts must
 * not get wrong: it writes nothing without being told to, it takes each page's OWN date, and it never makes a second version.
 */
class SaudiLegalBaselineCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The legal store is its own two migrations and the test database is built from the migrations this programme adds, so they are
        // run here the way StorefrontLegalReadinessTest runs them: the importer writes into that table and there is nothing to measure
        // without it.
        foreach (['2026_11_23_120000_create_storefront_legal_documents_table.php', '2026_11_24_100000_add_effective_window_to_storefront_legal_documents.php'] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }

        Schema::dropIfExists('business_pages');
        Schema::create('business_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->string('slug')->nullable();
            $table->longText('description')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        DB::table('business_pages')->insert([
            ['title' => 'Terms', 'slug' => 'terms-and-conditions', 'description' => 'The Saudi terms as served today.', 'created_at' => '2021-03-04 05:06:07', 'updated_at' => '2024-05-06 07:08:09'],
            ['title' => 'Privacy', 'slug' => 'privacy-policy', 'description' => 'The Saudi privacy policy.', 'created_at' => '2021-03-04 05:06:07', 'updated_at' => '2023-01-02 03:04:05'],
            ['title' => 'Refund', 'slug' => 'refund-policy', 'description' => '   ', 'created_at' => '2021-03-04 05:06:07', 'updated_at' => '2023-01-02 03:04:05'],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('business_pages');
        Schema::dropIfExists('storefront_legal_documents');

        parent::tearDown();
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $this->artisan('gcc:storefront:saudi-legal-baseline')->assertSuccessful();

        $this->assertSame(0, StorefrontLegalDocument::query()->count(), 'a dry run wrote a legal text');
    }

    public function test_it_refuses_to_write_without_a_named_approver(): void
    {
        $this->artisan('gcc:storefront:saudi-legal-baseline --apply')->assertFailed();

        $this->assertSame(0, StorefrontLegalDocument::query()->count());
    }

    public function test_it_records_each_page_with_its_own_date_and_leaves_the_pages_alone(): void
    {
        $pagesBefore = DB::table('business_pages')->orderBy('id')->get()->toArray();

        $this->artisan('gcc:storefront:saudi-legal-baseline --apply --admin=7')->assertSuccessful();

        $terms = StorefrontLegalDocument::query()->where('document_type', 'terms')->first();
        $this->assertNotNull($terms, 'the terms the Saudi site serves were not recorded');
        $this->assertSame('SA', $terms->country_code);
        $this->assertSame(1, (int) $terms->version);
        $this->assertSame(StorefrontLegalDocument::STATUS_PUBLISHED, $terms->status);
        $this->assertSame(7, (int) $terms->approved_by);
        $this->assertSame('2024-05-06 07:08:09', $terms->effective_from->format('Y-m-d H:i:s'), 'the text must take effect on the page\'s own date, not on the day of the import');
        $this->assertSame(hash('sha256', 'The Saudi terms as served today.'), $terms->body_hash);

        $this->assertNull(StorefrontLegalDocument::query()->where('document_type', 'refund')->first(), 'an empty page was recorded as a legal text');
        $this->assertNull(StorefrontLegalDocument::query()->where('document_type', 'shipping')->first(), 'a page that does not exist was recorded as a legal text');

        $this->assertEquals($pagesBefore, DB::table('business_pages')->orderBy('id')->get()->toArray(), 'the importer edited the pages the live site serves');
    }

    public function test_running_it_again_makes_no_second_version(): void
    {
        $this->artisan('gcc:storefront:saudi-legal-baseline --apply --admin=7')->assertSuccessful();
        $afterFirst = StorefrontLegalDocument::query()->count();

        $this->artisan('gcc:storefront:saudi-legal-baseline --apply --admin=7')->assertSuccessful();

        $this->assertSame($afterFirst, StorefrontLegalDocument::query()->count(), 'a second run made another version');
        $this->assertSame(1, StorefrontLegalDocument::query()->where('document_type', 'terms')->count());
    }
}
