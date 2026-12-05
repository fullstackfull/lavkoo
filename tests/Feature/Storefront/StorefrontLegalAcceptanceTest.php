<?php

namespace Tests\Feature\Storefront;

use App\Models\StorefrontLegalAcceptance;
use App\Services\Storefront\StorefrontLegalAcceptanceRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\TestCase;

/**
 * An acceptance is kept only for the document types the configuration asks to accept explicitly. It names the text's version and hash, so
 * it stays provable after a later version, and identity is kept only when the privacy policy allows it.
 */
class StorefrontLegalAcceptanceTest extends TestCase
{
    use BuildsStorefrontLegalDocuments;

    private const ACCEPTANCE_MIGRATION = '2026_11_24_110000_create_storefront_legal_acceptances_table.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontLegalDocumentsTable();
        if (!Schema::hasTable('storefront_legal_acceptances')) {
            $migration = require database_path('migrations/' . self::ACCEPTANCE_MIGRATION);
            $migration->up();
        }

        DB::table('storefront_legal_acceptances')->delete();
    }

    private function recorder(): StorefrontLegalAcceptanceRecorder
    {
        return app(StorefrontLegalAcceptanceRecorder::class);
    }

    private function requireExplicitAcceptanceFor(string ...$types): void
    {
        config(['gcc.storefronts.legal.explicit_acceptance' => $types]);
    }

    public function test_nothing_is_recorded_for_a_type_that_does_not_need_explicit_acceptance(): void
    {
        $this->publishRequiredLegalDocuments(country: 'AE');

        $this->assertNull($this->recorder()->recordIfRequired('AE', 'terms', 'ar', customerId: 7));
        $this->assertSame(0, StorefrontLegalAcceptance::query()->count());
    }

    public function test_an_explicit_acceptance_records_the_current_text_version_and_its_hash(): void
    {
        $this->requireExplicitAcceptanceFor('terms');
        $this->publishRequiredLegalDocuments(country: 'AE');

        $acceptance = $this->recorder()->recordIfRequired('AE', 'terms', 'ar');

        $this->assertSame('AE', $acceptance->storefront_country);
        $this->assertSame('terms', $acceptance->document_type);
        $this->assertSame('ar', $acceptance->locale);
        $this->assertSame(1, $acceptance->document_version);
        $this->assertSame(hash('sha256', 'Approved ar text for terms'), $acceptance->document_hash);
    }

    /**
     * The three parts of the criterion that no assertion held: the TEXT ID (an acceptance names the row it accepted, not only its
     * version and hash -- two installations can share a version number, and the id is what a later reader follows back to the body),
     * the ORDER ID when one is given, and the TIME. Without the id a receipt points at nothing; without the order id a checkout
     * acceptance cannot be told from a browsing one.
     */
    public function test_an_acceptance_names_the_text_row_the_order_and_the_moment_it_was_accepted(): void
    {
        $this->requireExplicitAcceptanceFor('terms');
        $this->publishRequiredLegalDocuments(country: 'AE');
        $acceptedText = DB::table('storefront_legal_documents')
            ->where(['country_code' => 'AE', 'document_type' => 'terms', 'locale' => 'ar'])
            ->value('id');
        $moment = CarbonImmutable::parse('2026-11-30 09:15:00');

        $acceptance = $this->recorder()->recordIfRequired('AE', 'terms', 'ar', orderId: 100042, acceptedAt: $moment);

        $this->assertSame((int) $acceptedText, (int) $acceptance->legal_document_id);
        $this->assertSame(100042, (int) $acceptance->order_id);
        $this->assertSame($moment->toDateTimeString(), CarbonImmutable::parse($acceptance->fresh()->accepted_at)->toDateTimeString());
    }

    /** The order id is a record of a checkout, never invented: an acceptance taken while browsing names no order. */
    public function test_an_acceptance_taken_without_an_order_names_none(): void
    {
        $this->requireExplicitAcceptanceFor('terms');
        $this->publishRequiredLegalDocuments(country: 'AE');

        $this->assertNull($this->recorder()->recordIfRequired('AE', 'terms', 'ar')->order_id);
    }

    public function test_the_acceptance_records_the_newest_effective_text_not_a_superseded_one(): void
    {
        $this->requireExplicitAcceptanceFor('terms');
        $this->publishRequiredLegalDocuments(country: 'AE');
        $this->publishLegalDocument(country: 'AE', type: 'terms', locale: 'ar', overrides: ['version' => 2, 'effective_from' => now()->subHour()]);

        $acceptance = $this->recorder()->recordIfRequired('AE', 'terms', 'ar');

        $this->assertSame(2, $acceptance->document_version);
    }

    public function test_identity_is_not_kept_unless_the_privacy_policy_allows_it(): void
    {
        $this->requireExplicitAcceptanceFor('terms');
        $this->publishRequiredLegalDocuments(country: 'AE');

        $acceptance = $this->recorder()->recordIfRequired('AE', 'terms', 'ar', customerId: 7, guestId: 'guest-123');

        $this->assertNull($acceptance->customer_id);
        $this->assertNull($acceptance->guest_hash);
    }

    public function test_when_identity_is_allowed_a_guest_is_kept_only_as_a_hash(): void
    {
        $this->requireExplicitAcceptanceFor('terms');
        config(['gcc.storefronts.legal.store_identity' => true]);
        $this->publishRequiredLegalDocuments(country: 'AE');

        $acceptance = $this->recorder()->recordIfRequired('AE', 'terms', 'ar', guestId: 'guest-123');

        $this->assertSame(hash('sha256', 'guest-123'), $acceptance->guest_hash);
        $this->assertStringNotContainsString('guest-123', (string) $acceptance->guest_hash);
    }

    public function test_an_acceptance_keeps_its_text_when_a_later_version_supersedes_it(): void
    {
        $this->requireExplicitAcceptanceFor('terms');
        $this->publishRequiredLegalDocuments(country: 'AE');
        $acceptance = $this->recorder()->recordIfRequired('AE', 'terms', 'ar');

        $this->publishLegalDocument(
            country: 'AE',
            type: 'terms',
            locale: 'ar',
            overrides: [
                'version' => 2,
                'effective_from' => now()->subHour(),
                'body' => 'A new text',
                'body_hash' => hash('sha256', 'A new text'),
            ],
        );

        $kept = StorefrontLegalAcceptance::query()->findOrFail($acceptance->id);
        $this->assertSame(1, $kept->document_version);
        $this->assertSame(hash('sha256', 'Approved ar text for terms'), $kept->document_hash);
    }

    public function test_nothing_is_accepted_when_no_effective_text_exists(): void
    {
        $this->requireExplicitAcceptanceFor('terms');

        $this->expectException(RuntimeException::class);

        $this->recorder()->recordIfRequired('AE', 'terms', 'ar');
    }

    /**
     * The receipt cannot be rewritten afterwards (A2-V2).
     *
     * The model's own comment said a row is written once and never updated, and that was all it was: every column was fillable and nothing
     * stopped an update or a delete, so the one record of what a customer was shown and agreed to -- the version, and the hash of the text
     * -- could be changed by any code holding the row. A receipt that can be changed is not a receipt, and this is the one a regulator or a
     * court would be shown.
     */
    public function test_an_acceptance_cannot_be_changed_afterwards(): void
    {
        $this->requireExplicitAcceptanceFor('terms');
        $this->publishRequiredLegalDocuments(country: 'AE');
        $acceptance = $this->recorder()->recordIfRequired('AE', 'terms', 'ar');

        foreach ([['document_version' => 99], ['document_hash' => hash('sha256', 'something else')], ['accepted_at' => now()->subYear()]] as $change) {
            try {
                StorefrontLegalAcceptance::query()->findOrFail($acceptance->id)->update($change);
                $this->fail('a legal acceptance was changed: ' . json_encode($change));
            } catch (RuntimeException $refused) {
                $this->assertStringContainsString('cannot be changed', $refused->getMessage());
            }
        }

        $kept = StorefrontLegalAcceptance::query()->findOrFail($acceptance->id);
        $this->assertSame(1, $kept->document_version, 'the version the customer was shown');
        $this->assertSame(hash('sha256', 'Approved ar text for terms'), $kept->document_hash, 'and the hash of the text itself');
    }

    /** Nor deleted: it is the only record that this customer agreed to this text at all. */
    public function test_an_acceptance_cannot_be_deleted(): void
    {
        $this->requireExplicitAcceptanceFor('terms');
        $this->publishRequiredLegalDocuments(country: 'AE');
        $acceptance = $this->recorder()->recordIfRequired('AE', 'terms', 'ar');

        try {
            StorefrontLegalAcceptance::query()->findOrFail($acceptance->id)->delete();
            $this->fail('a legal acceptance was deleted');
        } catch (RuntimeException $refused) {
            $this->assertStringContainsString('cannot be deleted', $refused->getMessage());
        }

        $this->assertSame(1, StorefrontLegalAcceptance::query()->where('id', $acceptance->id)->count());
    }

    /** A correction is a new acceptance, which is the only correction that keeps the first answer readable. */
    public function test_a_correction_is_recorded_as_a_second_acceptance(): void
    {
        $this->requireExplicitAcceptanceFor('terms');
        $this->publishRequiredLegalDocuments(country: 'AE');
        $first = $this->recorder()->recordIfRequired('AE', 'terms', 'ar');

        $second = $this->recorder()->recordIfRequired('AE', 'terms', 'ar');

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, StorefrontLegalAcceptance::query()->count(), 'both answers are readable');
    }

    public function test_the_acceptance_names_the_legal_entity_from_configuration(): void
    {
        $this->requireExplicitAcceptanceFor('terms');
        config(['gcc.storefronts.legal.legal_entity' => 'Example Holdings LLC']);
        $this->publishRequiredLegalDocuments(country: 'AE');

        $acceptance = $this->recorder()->recordIfRequired('AE', 'terms', 'ar');

        $this->assertSame('Example Holdings LLC', $acceptance->legal_entity);
    }
}
