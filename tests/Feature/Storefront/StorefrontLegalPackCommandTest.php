<?php

namespace Tests\Feature\Storefront;

use App\Models\StorefrontLegalDocument;
use App\Services\Storefront\StorefrontLegalReview;
use App\Services\Storefront\StorefrontLegalReviewPack;
use App\Services\Storefront\StorefrontTaxApproval;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\Support\ComplianceClaimScanner;
use Tests\TestCase;

/**
 * gcc:storefront:legal-pack prints what a lawyer of one country is handed before the review of I2-07 is recorded: the company registered there, each required document in Arabic and
 * in English with its state and its hash, the decision on its tax and the open questions of the review pack. It reads one country, writes nothing and claims nothing.
 */
class StorefrontLegalPackCommandTest extends TestCase
{
    use ApprovesStorefrontTax;
    use BuildsStorefrontLegalDocuments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontLegalDocumentsTable();
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: 'storefront_legal_review_');
        Schema::dropIfExists('legal_entities');
        (require database_path('migrations/2026_11_27_100000_create_legal_entities_table.php'))->up();
        DB::table('legal_entities')->insert([
            ['country' => 'KW', 'legal_name' => 'The company of Kuwait W.L.L.', 'tax_registration_number' => null, 'commercial_registration_number' => 'CR-778', 'status' => 1],
            ['country' => 'QA', 'legal_name' => 'The company of Qatar W.L.L.', 'tax_registration_number' => null, 'commercial_registration_number' => 'CR-991', 'status' => 1],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('legal_entities');

        parent::tearDown();
    }

    /** @return array{int, string} */
    private function packOf(string $country, array $options = []): array
    {
        $exitCode = Artisan::call('gcc:storefront:legal-pack', ['country' => $country] + $options);

        return [$exitCode, Artisan::output()];
    }

    private function hashOf(string $type, string $locale, int $version = 1): string
    {
        return StorefrontLegalDocument::query()->where(['country_code' => 'KW', 'document_type' => $type, 'locale' => $locale, 'version' => $version])->sole()->body_hash;
    }

    public function test_it_prints_the_company_the_documents_the_tax_and_the_questions_of_one_country_and_writes_nothing(): void
    {
        $this->publishRequiredLegalDocuments(country: 'KW', withheldType: 'shipping', reviewed: false);
        $this->publishLegalDocument(country: 'KW', type: 'terms', locale: 'ar', overrides: ['version' => 2, 'status' => 'approved', 'body' => 'Waiting words', 'body_hash' => hash('sha256', 'Waiting words'), 'published_at' => null, 'effective_from' => null]);
        $this->publishLegalDocument(country: 'QA', type: 'terms', locale: 'ar', overrides: ['body_hash' => hash('sha256', 'Qatari words')]);
        $this->approveNoTaxFor('KW');
        app(StorefrontLegalReview::class)->record(country: 'KW', reviewedBy: 'A firm', reference: 'Opinion 1', reviewedOn: '2026-11-10', textHashes: [$this->hashOf(type: 'privacy', locale: 'en')]);
        $before = $this->everythingStored();

        [$exitCode, $printed] = $this->packOf(country: 'kw');

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('The company of Kuwait W.L.L.', $printed);
        $this->assertStringContainsString('CR-778', $printed);
        $this->assertStringContainsString('tax registration: (not given)', $printed);

        foreach (['terms', 'privacy', 'refund', 'return', 'cancellation'] as $type) {
            foreach (['ar', 'en'] as $locale) {
                $this->assertMatchesRegularExpression("/^  {$type} \({$locale}\): version 1, in force since \d{4}-\d{2}-\d{2}, .*hash {$this->hashOf(type: $type, locale: $locale)}$/m", $printed);
            }
        }
        $this->assertStringContainsString('  shipping (ar): ' . StorefrontLegalReviewPack::NOT_WRITTEN, $printed);
        $this->assertStringContainsString('  shipping (en): ' . StorefrontLegalReviewPack::NOT_WRITTEN, $printed);
        $this->assertStringContainsString('  terms (ar): version 2, approved, not published, named by no review, hash ' . hash('sha256', 'Waiting words'), $printed);
        $this->assertMatchesRegularExpression('/^  privacy \(en\): .*named by a review/m', $printed);
        $this->assertSame(
            13,
            preg_match_all('/^  (?:terms|privacy|refund|return|cancellation|shipping) \((?:ar|en)\):/m', $printed),
            'each of the twelve texts has its own line, and the waiting version one more',
        );
        $this->assertMatchesRegularExpression('/on record: ' . StorefrontTaxApproval::DECISION_NO_TAX . ' \(approved\), by .+, written in .+/', $printed);

        preg_match_all('/^\d+\. (.+)$/m', $this->questionsOfTheReviewPack(), $questions);
        $this->assertGreaterThan(5, count($questions[1]));
        foreach ($questions[1] as $question) {
            $this->assertStringContainsString($question, $printed);
        }

        $this->assertStringNotContainsString('Qatar', $printed, 'a lawyer of one country is handed the company of another');
        $this->assertStringNotContainsString(hash('sha256', 'Qatari words'), $printed);
        $this->assertStringNotContainsString('Waiting words', $printed, 'the words are printed only when they are asked for');
        $this->assertSame([], (new ComplianceClaimScanner())->claimsIn(text: $printed));
        $this->assertEquals($before, $this->everythingStored(), 'a command that only reads wrote something');

        $this->assertStringContainsString('Waiting words', $this->packOf(country: 'KW', options: ['--words' => true])[1]);
    }

    public function test_a_country_nobody_prepared_is_handed_with_what_is_missing_named(): void
    {
        DB::table('legal_entities')->where('country', 'BH')->delete();

        [$exitCode, $printed] = $this->packOf(country: 'BH');

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('No company is registered for this country.', $printed);
        $this->assertSame(12, substr_count($printed, StorefrontLegalReviewPack::NOT_WRITTEN));
        $this->assertStringContainsString('no decision that counts (missing)', $printed);
    }

    public function test_a_storefront_that_keeps_its_old_documents_and_one_that_is_not_configured_have_no_pack(): void
    {
        $this->assertSame(1, $this->packOf(country: 'SA')[0]);
        $this->assertSame(1, $this->packOf(country: 'XX')[0]);
    }

    private function questionsOfTheReviewPack(): string
    {
        $page = (string) file_get_contents(base_path(StorefrontLegalReviewPack::QUESTIONS_PAGE));

        return explode("\n## ", explode(StorefrontLegalReviewPack::QUESTIONS_HEADING, $page)[1])[0];
    }

    /** @return array<string, mixed> */
    private function everythingStored(): array
    {
        return array_map(static fn (string $table): array => DB::table($table)->orderBy('id')->get()->toArray(), array_combine(
            $tables = ['storefront_legal_documents', 'business_settings', 'audit_logs', 'legal_entities'],
            $tables,
        ));
    }
}
