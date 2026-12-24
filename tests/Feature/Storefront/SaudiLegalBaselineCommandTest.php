<?php

namespace Tests\Feature\Storefront;

use App\Models\StorefrontLegalDocument;
use App\Services\Storefront\StorefrontLegalPublisher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\TestCase;

/**
 * "The Saudi baseline pages exist as SA version 1 with their dates" (I2-01, i:455), proved on made-up pages: the command records each of the six pages the Saudi site serves as Saudi
 * Arabia's version 1, from the day named for that text, and refuses to guess what only a person can say — the language, the day of a text, who wrote it and who approved it. That the
 * real pages were recorded is a run on the real database, by a person, and no test here says it happened.
 */
class SaudiLegalBaselineCommandTest extends TestCase
{
    use BuildsAuditLogTable;

    private const COMMAND = 'gcc:storefront:saudi-legal-baseline';

    /** The page of each type, and the day its text took effect: never the day the page was last saved, which is LAST_SAVED for all of them. */
    private const PAGES = [
        'terms' => ['terms-and-conditions', '2021-03-04'],
        'privacy' => ['privacy-policy', '2021-04-05'],
        'refund' => ['refund-policy', '2022-05-06'],
        'return' => ['return-policy', '2022-06-07'],
        'cancellation' => ['cancellation-policy', '2023-07-08'],
        'shipping' => ['shipping-policy', '2024-08-09'],
    ];

    private const LAST_SAVED = '2025-10-11 12:13:14';

    protected function setUp(): void
    {
        parent::setUp();

        // The legal store is its own two migrations and the test database is built from the migrations this programme adds, so they are
        // run here the way StorefrontLegalReadinessTest runs them: the importer writes into that table and there is nothing to measure
        // without it.
        Schema::dropIfExists('storefront_legal_documents');
        foreach (['2026_11_23_120000_create_storefront_legal_documents_table.php', '2026_11_24_100000_add_effective_window_to_storefront_legal_documents.php'] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }

        Schema::dropIfExists('business_pages');
        Schema::create('business_pages', static function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->string('slug')->nullable();
            $table->longText('description')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::dropIfExists('admins');
        Schema::create('admins', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->boolean('status')->default(1);
        });
        DB::table('admins')->insert([['id' => 7, 'name' => 'The author', 'status' => 0], ['id' => 8, 'name' => 'The approver', 'status' => 1]]);

        Schema::dropIfExists('audit_logs');
        $this->buildAuditLogTable();

        foreach (self::PAGES as $type => [$slug]) {
            DB::table('business_pages')->insert([
                'title' => $type, 'slug' => $slug, 'description' => $this->textOf(type: $type), 'status' => 1, 'created_at' => '2020-01-02 03:04:05', 'updated_at' => self::LAST_SAVED,
            ]);
        }
    }

    protected function tearDown(): void
    {
        foreach (['business_pages', 'storefront_legal_documents', 'admins', 'audit_logs'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    private function textOf(string $type): string
    {
        return "The Saudi {$type} as served today.";
    }

    /** @return array<string, mixed> everything a person says to write all six, with what the test changes */
    private function everythingSaid(array $changed = [], array $withoutADayFor = []): array
    {
        $days = array_map(static fn (string $type): string => "{$type}=" . self::PAGES[$type][1], array_values(array_diff(array_keys(self::PAGES), $withoutADayFor)));

        return array_filter(
            $changed + ['--apply' => true, '--locale' => 'ar', '--author' => '7', '--approver' => '8', '--effective-from' => $days],
            static fn (mixed $value): bool => $value !== null,
        );
    }

    /** @return array{int, string} the exit code and what was printed */
    private function runWith(array $options): array
    {
        $exitCode = Artisan::call(self::COMMAND, $options);

        return [$exitCode, Artisan::output()];
    }

    private function writtenTypes(): array
    {
        return StorefrontLegalDocument::query()->orderBy('id')->pluck('document_type')->all();
    }

    public function test_the_six_saudi_pages_exist_as_sa_version_one_each_with_its_own_date(): void
    {
        $pagesBefore = DB::table('business_pages')->orderBy('id')->get()->toArray();

        [$exitCode] = $this->runWith($this->everythingSaid());

        $this->assertSame(0, $exitCode);
        $this->assertEqualsCanonicalizing(array_keys(self::PAGES), $this->writtenTypes());

        foreach (self::PAGES as $type => [$slug, $day]) {
            $text = StorefrontLegalDocument::query()->where('document_type', $type)->sole();

            $this->assertSame(['SA', 'ar', 1, StorefrontLegalDocument::STATUS_PUBLISHED], [$text->country_code, $text->locale, $text->version, $text->status], $type);
            $this->assertSame([$this->textOf(type: $type), hash('sha256', $this->textOf(type: $type))], [$text->body, $text->body_hash], $type);
            $this->assertSame([7, 8], [$text->created_by, $text->approved_by], "{$type} counts only when someone other than its author approved it");
            $this->assertSame(
                array_fill(0, 3, "{$day} 00:00:00"),
                [$text->approved_at->format('Y-m-d H:i:s'), $text->published_at->format('Y-m-d H:i:s'), $text->effective_from->format('Y-m-d H:i:s')],
                "{$type} is in force since its own day, not since the page was last saved nor since the import ran",
            );

            $line = DB::table('audit_logs')->where('action', 'storefront.legal_text.baseline_recorded')->where('subject_id', (string) $text->id)->sole();
            $context = json_decode((string) $line->context, true);
            $this->assertSame([8, 7, 'SA', $type, "business_pages/{$slug}"], [$context['admin_id'], $context['author'], $context['storefront'], $context['document_type'], $context['source']]);
        }

        $this->assertEquals($pagesBefore, DB::table('business_pages')->orderBy('id')->get()->toArray(), 'the importer edited the pages the live site serves');
    }

    public function test_a_second_run_writes_nothing_even_in_another_language(): void
    {
        $this->runWith($this->everythingSaid());
        $after = [StorefrontLegalDocument::query()->get()->toArray(), DB::table('audit_logs')->count()];

        $this->assertSame(0, $this->runWith($this->everythingSaid())[0]);
        $this->assertSame(0, $this->runWith($this->everythingSaid(changed: ['--locale' => 'en']))[0]);

        $this->assertSame($after, [StorefrontLegalDocument::query()->get()->toArray(), DB::table('audit_logs')->count()], 'a second run wrote something');
    }

    public function test_a_dry_run_writes_nothing_and_prints_the_day_a_page_was_saved_as_a_proposal_only(): void
    {
        [$exitCode, $printed] = $this->runWith(['--effective-from' => ['terms=2021-03-04']]);

        $this->assertSame(0, $exitCode);
        $this->assertSame([], $this->writtenTypes(), 'a dry run wrote a legal text');
        $this->assertStringContainsString('last saved (a proposal, not its date)', $printed);
        $this->assertStringContainsString('2025-10-11', $printed);
        $this->assertStringContainsString('1 of 6 would be recorded', $printed, 'the day a page was saved was taken for the day its text took effect');
    }

    public function test_a_page_nobody_named_a_day_for_is_refused_by_name_and_the_others_are_written(): void
    {
        DB::table('business_pages')->where('slug', 'refund-policy')->update(['created_at' => null, 'updated_at' => null]);

        [$exitCode, $printed] = $this->runWith($this->everythingSaid(withoutADayFor: ['refund', 'privacy']));

        $this->assertSame(1, $exitCode);
        $this->assertSame(['terms', 'return', 'cancellation', 'shipping'], $this->writtenTypes());
        $this->assertStringContainsString('refund was not recorded', $printed);
        $this->assertStringContainsString('refund-policy', $printed);
        $this->assertStringContainsString('privacy was not recorded', $printed);
    }

    public function test_a_page_that_is_switched_off_is_refused_by_name_and_the_others_are_written(): void
    {
        DB::table('business_pages')->where('slug', 'privacy-policy')->update(['status' => 0]);

        [$exitCode, $printed] = $this->runWith($this->everythingSaid());

        $this->assertSame(1, $exitCode);
        $this->assertNotContains('privacy', $this->writtenTypes(), 'a page the website does not serve was recorded as a text in force');
        $this->assertCount(5, $this->writtenTypes());
        $this->assertStringContainsString('The page privacy-policy is switched off', $printed);
    }

    public function test_the_page_the_website_serves_is_recorded_when_an_older_one_of_the_same_type_is_switched_off(): void
    {
        DB::table('business_pages')->where('slug', 'privacy-policy')->update(['status' => 0]);
        DB::table('business_pages')->insert(['slug' => 'privacy', 'description' => 'The served one.', 'status' => 1]);

        $this->assertSame(0, $this->runWith($this->everythingSaid())[0]);
        $this->assertSame('The served one.', StorefrontLegalDocument::query()->where('document_type', 'privacy')->sole()->body);
    }

    public function test_an_empty_page_and_a_missing_one_are_nothing_to_record(): void
    {
        DB::table('business_pages')->where('slug', 'refund-policy')->update(['description' => '   ']);
        DB::table('business_pages')->where('slug', 'shipping-policy')->delete();

        $this->assertSame(0, $this->runWith($this->everythingSaid())[0]);
        $this->assertSame(['terms', 'privacy', 'return', 'cancellation'], $this->writtenTypes());
    }

    #[DataProvider('whatOnlyAPersonCanSay')]
    public function test_it_writes_nothing_until_a_person_has_said_what_the_pages_do_not(array $changed, string $reason): void
    {
        [$exitCode, $printed] = $this->runWith($this->everythingSaid(changed: $changed));

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString($reason, $printed);
        $this->assertSame([], $this->writtenTypes());
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public static function whatOnlyAPersonCanSay(): array
    {
        return [
            'no language' => [['--locale' => null], '--locale is required'],
            'a language that is not two letters' => [['--locale' => 'arabic'], '--locale is required'],
            'no author' => [['--author' => null], '--author is required'],
            'no approver' => [['--approver' => null], '--approver is required'],
            'an approver nobody knows' => [['--approver' => '99'], 'There is no admin 99'],
            'one person twice' => [['--approver' => '7'], 'Name two people'],
            'a day that does not exist' => [['--effective-from' => ['terms=2024-02-30']], 'is not a day that has come'],
            'a day that has not come' => [['--effective-from' => ['terms=2037-01-01']], 'is not a day that has come'],
            'a day before the column can hold one' => [['--effective-from' => ['terms=1969-12-31']], 'is not a day that has come'],
            'a day with no type' => [['--effective-from' => ['2024-02-03']], 'names no document type'],
            'two days for one text' => [['--effective-from' => ['terms=2024-02-03', 'terms=2024-02-04']], 'twice'],
        ];
    }

    public function test_production_is_refused_unless_told_twice(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'production');

        [$exitCode, $printed] = $this->runWith($this->everythingSaid());

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('--allow-production', $printed);
        $this->assertSame([], $this->writtenTypes());

        $this->assertSame(0, $this->runWith($this->everythingSaid(changed: ['--allow-production' => true]))[0]);
        $this->assertCount(6, $this->writtenTypes());
    }

    public function test_a_text_whose_audit_line_cannot_be_written_is_not_recorded(): void
    {
        Schema::drop('audit_logs');

        try {
            Artisan::call(self::COMMAND, $this->everythingSaid());
            $this->fail('the text was recorded without its trace');
        } catch (\Throwable) {
            $this->assertSame([], $this->writtenTypes());
        }
    }

    public function test_only_a_storefront_that_keeps_its_old_documents_has_texts_from_before_the_store(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(StorefrontLegalPublisher::class)->recordTextServedBeforeTheStore(
            country: 'KW', documentType: 'terms', locale: 'ar', body: 'A text', author: 7, approver: 8, inForceSince: now()->subYear(), source: 'a test',
        );
    }
}
