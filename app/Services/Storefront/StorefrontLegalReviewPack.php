<?php

namespace App\Services\Storefront;

use App\Models\LegalEntity;
use App\Models\StorefrontLegalDocument;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * What a lawyer of one country is handed before they read its texts (I2-07): the company that sells there, the state and the hash of each required document in each language,
 * the decision on its tax, and the questions that wait for an answer. It reads and writes nothing, and it says what is on record, never whether that is enough: that is what
 * the lawyer is asked.
 */
final class StorefrontLegalReviewPack
{
    /** The page the questions are kept on, and the heading they stand under: one list, read by the person who opens the page and by the command alike. */
    public const QUESTIONS_PAGE = 'docs/gcc/reviews/R6-legal-finance-gcc-money.md';

    public const QUESTIONS_HEADING = '## Questions for the lawyer of one country';

    public const NOT_WRITTEN = 'not written';

    public function __construct(
        private readonly StorefrontLegalReadiness $readiness,
        private readonly StorefrontLegalReview $review,
        private readonly StorefrontTaxApproval $taxApproval,
        private readonly StorefrontTax $tax,
    ) {
    }

    /**
     * @return array{
     *     country: string,
     *     company: ?array<string, ?string>,
     *     documents: list<array{type: string, locale: string, version: ?int, state: string, hash: ?string, read: bool, body: ?string}>,
     *     tax: array{status: string, decision: ?string, approved_by: ?string, reference: ?string, approved_at: ?string, setup: ?string},
     *     questions: list<string>
     * }
     * @throws InvalidArgumentException when the storefront is not one of the platform, or keeps its old documents
     */
    public function of(string $country): array
    {
        $code = strtoupper(trim($country));

        if (!in_array($code, StorefrontResolver::fromConfig()->configuredCountries(), true)) {
            throw new InvalidArgumentException("{$code} is not a configured storefront.");
        }

        if ($this->readiness->isGrandfathered($code)) {
            throw new InvalidArgumentException("{$code} keeps the documents it has always had and has no text here to hand to a reviewer.");
        }

        return [
            'country' => $code,
            'company' => $this->companyOf(country: $code),
            'documents' => $this->documentsOf(country: $code),
            'tax' => $this->taxOf(country: $code),
            'questions' => $this->questions(),
        ];
    }

    /** @return array<string, ?string>|null the company registered for the country, whether or not the registry is switched on: a lawyer is asked before it is */
    private function companyOf(string $country): ?array
    {
        if (!Schema::hasTable('legal_entities')) {
            return null;
        }

        $company = LegalEntity::query()->where('country', StorefrontCountry::of($country))->orderByDesc('status')->orderByDesc('id')->first();

        return $company === null ? null : [
            'legal name' => $company->legal_name,
            'trade name' => $company->trade_name,
            'commercial registration' => $company->commercial_registration_number,
            'tax registration' => $company->tax_registration_number,
            'address' => $company->address,
            'state' => $company->status ? 'active' : 'switched off',
        ];
    }

    /**
     * Each required document in each language: the text in force, and beside it every newer one that is on its way, because the lawyer reads what will be shown and not only what is.
     *
     * @return list<array{type: string, locale: string, version: ?int, state: string, hash: ?string, read: bool, body: ?string}>
     */
    private function documentsOf(string $country): array
    {
        $texts = Schema::hasTable('storefront_legal_documents')
            ? StorefrontLegalDocument::query()->where('country_code', $country)->where('status', '!=', StorefrontLegalDocument::STATUS_ARCHIVED)->orderBy('version')->get()
            : collect();
        $documents = [];

        foreach ($this->readiness->requiredPairsOf($country) as [$type, $locale]) {
            $inForce = $texts->isEmpty() ? null : $this->readiness->currentTextFor(countryCode: $country, documentType: $type, locale: $locale);
            $handed = $texts->filter(static fn (StorefrontLegalDocument $text): bool => $text->document_type === $type
                && $text->locale === $locale
                && ($inForce === null || $text->version >= $inForce->version));

            if ($handed->isEmpty()) {
                $documents[] = ['type' => $type, 'locale' => $locale, 'version' => null, 'state' => self::NOT_WRITTEN, 'hash' => null, 'read' => false, 'body' => null];
            }

            foreach ($handed as $text) {
                $documents[] = [
                    'type' => $type,
                    'locale' => $locale,
                    'version' => $text->version,
                    'state' => $this->stateOf(text: $text, isInForce: $text->id === $inForce?->id),
                    'hash' => $text->body_hash,
                    'read' => $this->review->covers($text),
                    'body' => $text->body,
                ];
            }
        }

        return $documents;
    }

    private function stateOf(StorefrontLegalDocument $text, bool $isInForce): string
    {
        return match (true) {
            $text->revoked_at !== null => 'revoked',
            $isInForce => 'in force since ' . $text->effective_from->toDateString(),
            $text->status === StorefrontLegalDocument::STATUS_PUBLISHED => 'published, takes effect on ' . ($text->effective_from?->toDateString() ?? 'no day'),
            default => $text->status . ', not published',
        };
    }

    /** @return array{status: string, decision: ?string, approved_by: ?string, reference: ?string, approved_at: ?string, setup: ?string} */
    private function taxOf(string $country): array
    {
        $setup = $this->tax->of(country: $country);

        return $this->taxApproval->statusOf($country) + ['setup' => $setup['own']
            ? sprintf('%s, prices %s tax, rates %s, on shipping %s', $setup['type'], $setup['included'] ? 'including' : 'before', json_encode($setup['rates']), json_encode($setup['shipping']))
            : null];
    }

    /** @return list<string> the numbered questions of the page; none when this installation was shipped without its documents */
    private function questions(): array
    {
        $page = base_path(self::QUESTIONS_PAGE);

        if (!is_file($page)) {
            return [];
        }

        $section = explode("\n" . self::QUESTIONS_HEADING . "\n", (string) file_get_contents($page), limit: 2)[1] ?? '';
        preg_match_all('/^\d+\. (.+)$/m', explode("\n## ", $section, limit: 2)[0], $questions);

        return $questions[1];
    }
}
