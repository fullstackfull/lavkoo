<?php

namespace Tests\Feature\Storefront;

use App\Models\StorefrontLegalDocument;
use App\Services\Storefront\StorefrontLegalPublisher;
use App\Services\Storefront\StorefrontLegalReadiness;
use App\Services\Storefront\StorefrontLegalReview;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\TestCase;

/**
 * I2-07: does a recorded review stay valid when a text it covered changes? While `gcc.storefronts.legal.review_names_the_texts` is on, a review speaks for the exact words that were
 * read. A new version waits for a review that names it, the text it replaces stays in force, and the storefront stays open throughout: a corrected comma closes no market, and nothing
 * goes live under an opinion about other words. Off, which is how it ships, a text is published on the approval of the platform alone. The names are examples, not opinions.
 */
class StorefrontLegalReviewNamesTheTextsTest extends TestCase
{
    use BuildsStorefrontLegalDocuments;

    private const AUTHOR = 11;

    private const APPROVER = 12;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontLegalDocumentsTable();
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: 'storefront_legal_review_');
        DB::table('business_settings')->where('type', 'like', 'storefront_legal_review_%')->delete();
        clearWebConfigCacheKeys();
        config(['gcc.storefronts.legal.review_names_the_texts' => true]);
    }

    private function publisher(): StorefrontLegalPublisher
    {
        return app(StorefrontLegalPublisher::class);
    }

    private function review(): StorefrontLegalReview
    {
        return app(StorefrontLegalReview::class);
    }

    private function approvedNewVersionOfTheTerms(string $body): StorefrontLegalDocument
    {
        $inForce = StorefrontLegalDocument::query()->where(['country_code' => 'KW', 'document_type' => 'terms', 'locale' => 'ar', 'status' => StorefrontLegalDocument::STATUS_PUBLISHED])->orderByDesc('version')->first();
        $draft = $this->publisher()->draftNewVersionOf(textId: $inForce->id, author: self::AUTHOR);
        $this->publisher()->edit(textId: $draft->id, body: $body, editor: self::AUTHOR);

        return $this->publisher()->approve(textId: $draft->id, approver: self::APPROVER);
    }

    /** @param list<string> $hashes */
    private function read(array $hashes, string $by = 'The first firm', string $country = 'KW'): void
    {
        $this->review()->record(country: $country, reviewedBy: $by, reference: 'Opinion of ' . $by, reviewedOn: now()->subDay()->toDateString(), textHashes: $hashes);
    }

    private function wordsInForce(): string
    {
        return (string) app(StorefrontLegalReadiness::class)->currentTextFor(countryCode: 'KW', documentType: 'terms', locale: 'ar')?->body;
    }

    private function mayStillSell(): bool
    {
        return app(StorefrontLegalReadiness::class)->isReady('KW') && $this->review()->isRecorded('KW');
    }

    public function test_a_new_version_waits_for_a_review_that_names_its_words_and_the_old_text_stays_in_force_until_then(): void
    {
        // The market sold on texts and a review from before the switch was turned on: that review names no text.
        config(['gcc.storefronts.legal.review_names_the_texts' => false]);
        $this->publishRequiredLegalDocuments(country: 'KW');
        config(['gcc.storefronts.legal.review_names_the_texts' => true]);
        $old = $this->wordsInForce();
        $this->assertTrue($this->mayStillSell(), 'turning the switch on closed a market');

        $new = $this->approvedNewVersionOfTheTerms(body: 'The terms, with a comma.');

        try {
            $this->publisher()->publish(textId: $new->id, publisher: self::APPROVER);
            $this->fail('a text nobody qualified read went live under an old opinion');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString($new->body_hash, $refusal->getMessage());
        }

        $this->assertSame($old, $this->wordsInForce());
        $this->assertTrue($this->mayStillSell(), 'a new version of a text closed the market');

        $this->read(hashes: [$new->body_hash]);
        $this->publisher()->publish(textId: $new->id, publisher: self::APPROVER);

        $this->assertSame('The terms, with a comma.', $this->wordsInForce());
        $this->assertTrue($this->mayStillSell());
    }

    public function test_an_edit_after_the_reading_waits_again(): void
    {
        config(['gcc.storefronts.legal.review_names_the_texts' => false]);
        $this->publishRequiredLegalDocuments(country: 'KW');
        config(['gcc.storefronts.legal.review_names_the_texts' => true]);
        $new = $this->approvedNewVersionOfTheTerms(body: 'The words that were read.');
        $this->read(hashes: [$new->body_hash]);
        $this->publisher()->edit(textId: $new->id, body: 'Other words.', editor: self::AUTHOR);
        $this->publisher()->approve(textId: $new->id, approver: self::APPROVER);

        $this->expectException(RuntimeException::class);
        $this->publisher()->publish(textId: $new->id, publisher: self::APPROVER);
    }

    public function test_a_later_review_adds_the_texts_it_read_and_takes_nothing_back(): void
    {
        $this->publishLegalDocument(country: 'KW', type: 'terms', locale: 'ar');
        $this->publishLegalDocument(country: 'KW', type: 'privacy', locale: 'ar');
        $terms = StorefrontLegalDocument::query()->where('document_type', 'terms')->sole();
        $privacy = StorefrontLegalDocument::query()->where('document_type', 'privacy')->sole();

        $this->read(hashes: [substr($terms->body_hash, 0, 12)]);
        $this->assertFalse($this->review()->covers($privacy));
        $this->read(hashes: [strtoupper($privacy->body_hash)], by: 'The second firm');

        $this->assertTrue($this->review()->covers($terms));
        $this->assertTrue($this->review()->covers($privacy));
        $this->assertSame(
            ['privacy' => 'The second firm', 'terms' => 'The first firm'],
            array_column($this->review()->textsReadIn('KW'), 'reviewed_by', 'document_type'),
            'each text keeps who read it',
        );

        $this->review()->revoke('KW');
        $this->assertFalse($this->review()->covers($terms), 'a withdrawn review still speaks for a text');
    }

    public function test_a_review_speaks_for_the_words_of_its_own_storefront_type_and_language(): void
    {
        foreach ([['KW', 'terms', 'ar'], ['KW', 'terms', 'en'], ['QA', 'terms', 'ar']] as [$country, $type, $locale]) {
            $this->publishLegalDocument(country: $country, type: $type, locale: $locale, overrides: ['body_hash' => hash('sha256', "{$country}{$locale}")]);
        }
        $this->read(hashes: [hash('sha256', 'KWar')]);

        $read = StorefrontLegalDocument::query()->get()->filter(fn (StorefrontLegalDocument $text): bool => $this->review()->covers($text));

        $this->assertSame([['KW', 'ar']], $read->map(static fn (StorefrontLegalDocument $text): array => [$text->country_code, $text->locale])->values()->all());
    }

    public function test_a_review_that_names_no_text_or_a_text_that_is_not_there_is_refused_and_nothing_is_kept(): void
    {
        $this->publishLegalDocument(country: 'QA', type: 'terms', locale: 'ar');
        $ofAnotherStorefront = StorefrontLegalDocument::query()->sole()->body_hash;
        $refused = 0;

        foreach ([[], [$ofAnotherStorefront], [str_repeat('a', 64)], ['abc'], ['']] as $hashes) {
            try {
                $this->read(hashes: $hashes);
            } catch (InvalidArgumentException) {
                $refused++;
            }
        }

        $this->assertSame(5, $refused);
        $this->assertSame(StorefrontLegalReview::MISSING, $this->review()->statusOf('KW')['status']);
    }

    public function test_the_command_names_the_texts_and_says_which_were_read(): void
    {
        $this->publishLegalDocument(country: 'KW', type: 'terms', locale: 'ar');
        $hash = StorefrontLegalDocument::query()->sole()->body_hash;
        $said = ['country' => 'KW', '--by' => 'A firm of Kuwait', '--reference' => 'Opinion 9', '--on' => '2026-11-10'];

        $this->artisan('gcc:storefront:legal-review', $said)->expectsOutputToContain('Name the texts that were read')->assertExitCode(1);
        $this->artisan('gcc:storefront:legal-review', $said + ['--text' => [$hash]])->expectsOutputToContain('not published until a review names it')->assertExitCode(0);
        $this->artisan('gcc:storefront:legal-review', ['country' => 'KW', '--status' => true])
            ->expectsOutputToContain("Read: terms (ar), version 1, hash {$hash}, by A firm of Kuwait (Opinion 9), on 2026-11-10.")
            ->assertExitCode(0);
    }

    public function test_it_ships_off_and_off_a_text_is_published_on_the_approval_of_the_platform(): void
    {
        $shipped = (require base_path('config/gcc.php'))['storefronts']['legal']['review_names_the_texts'];
        $this->assertFalse($shipped);
        config(['gcc.storefronts.legal.review_names_the_texts' => $shipped]);

        $this->publishRequiredLegalDocuments(country: 'KW');
        $new = $this->approvedNewVersionOfTheTerms(body: 'A text no reviewer read.');
        $this->publisher()->publish(textId: $new->id, publisher: self::APPROVER);

        $this->assertSame('A text no reviewer read.', $this->wordsInForce());
        $this->assertArrayNotHasKey('texts', json_decode((string) DB::table('business_settings')->where('type', StorefrontLegalReview::settingName('KW'))->value('value'), true));
    }
}
