<?php

namespace App\Services\Storefront;

use App\Models\StorefrontLegalDocument;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * I2-07 and GCC-11: a storefront other than the one that keeps its old documents does not sell until an independent legal review of its texts is on record: who reviewed
 * them (a lawyer or a firm of that country), where the opinion is written down and the day it was given. The texts being approved inside the platform (by someone other than their
 * author) is not that review: the platform cannot know what a country's law requires, and a market opened on texts nobody qualified read is a legal risk the owner never took.
 *
 * The review is a business setting per storefront (`storefront_legal_review_<country>`). It is kept with the audit line of whoever recorded it, in the same transaction. This service
 * records what an operator tells it. It does not and cannot review anything: the reviewer, the opinion and the date are the owner's, and a tool or an assistant is refused as
 * a reviewer. What it would refuse to record it does not count when it reads it back either: a row written by hand is judged by the same rules.
 *
 * A review stays until it is withdrawn, so correcting a comma closes no market. Whether a text may go live that nobody qualified read is another question, and
 * `gcc.storefronts.legal.review_names_the_texts` answers it: while it is on, a review names the exact versions that were read, by the hash of their words, and a version no
 * review names is not published (StorefrontLegalPublisher::publish()). The text in force stays in force until then. While it is off a review speaks for the storefront as a whole.
 */
#[Singleton]
final class StorefrontLegalReview
{
    /** The storefront keeps the documents it has always had and needs no review recorded here. */
    public const NOT_REQUIRED = 'not_required';

    public const MISSING = 'missing';

    /** A row that does not say who reviewed, where the opinion is written or on which day counts for nothing. */
    public const INCOMPLETE = 'incomplete';

    public const RECORDED = 'recorded';

    private const SETTING_PREFIX = 'storefront_legal_review_';

    /** A text is named by the hash of its words, or by the first characters of it as gcc:storefront:legal-text shows them. */
    private const HASH_PATTERN = '/^[0-9a-f]{12,64}$/';

    public function __construct(
        private readonly StorefrontLegalReadiness $legalReadiness,
        private readonly StorefrontDecisionRecord $decisions,
    ) {
    }

    /** The name of the business setting that holds the review of one storefront. */
    public static function settingName(string $country): string
    {
        return self::SETTING_PREFIX . strtolower(trim($country));
    }

    /** Whether the storefront has a legal review on record. A storefront that keeps its old documents needs none. */
    public function isRecorded(string $country): bool
    {
        return in_array($this->statusOf($country)['status'], [self::NOT_REQUIRED, self::RECORDED], true);
    }

    /**
     * @return array{status: string, reviewed_by: ?string, reference: ?string, reviewed_on: ?string, recorded_at: ?string}
     */
    public function statusOf(string $country): array
    {
        $code = strtoupper(trim($country));

        if ($this->legalReadiness->isGrandfathered($code)) {
            return $this->status(status: self::NOT_REQUIRED);
        }

        $record = $this->decisions->of(setting: self::settingName($code));

        if ($record === null) {
            return $this->status(status: self::MISSING);
        }

        if (!is_array($record)) {
            return $this->status(status: self::INCOMPLETE);
        }

        $given = [
            'reviewed_by' => $this->textOf($record['reviewed_by'] ?? null),
            'reference' => $this->textOf($record['reference'] ?? null),
            'reviewed_on' => $this->textOf($record['reviewed_on'] ?? null),
            'recorded_at' => $this->textOf($record['recorded_at'] ?? null),
        ];

        $wouldBeRecorded = !in_array(null, $given, true)
            && $this->refusalToRecord(country: $code, reviewedBy: $given['reviewed_by'], reference: $given['reference'], reviewedOn: $given['reviewed_on']) === null;

        return ['status' => $wouldBeRecorded ? self::RECORDED : self::INCOMPLETE] + $given;
    }

    /** Whether a text waits, before it is published, for a review that names its words. */
    public function namesTheTexts(): bool
    {
        return config('gcc.storefronts.legal.review_names_the_texts') === true;
    }

    /** Whether a review that counts names the words this text holds now. */
    public function covers(StorefrontLegalDocument $text): bool
    {
        foreach ($this->textsReadIn($text->country_code) as $read) {
            if ($read['document_type'] === $text->document_type && $read['locale'] === $text->locale && hash_equals((string) $read['body_hash'], (string) $text->body_hash)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The versions the reviews on record name, each with who read it. None while there is no review that counts: a withdrawn or an incomplete one covers nothing.
     *
     * @return list<array{document_type: string, locale: string, version: int, body_hash: string, reviewed_by: string, reference: string, reviewed_on: string}>
     */
    public function textsReadIn(string $country): array
    {
        $code = strtoupper(trim($country));

        if ($this->statusOf($code)['status'] !== self::RECORDED) {
            return [];
        }

        $record = (array) $this->decisions->of(setting: self::settingName($code));

        return array_values(array_filter(
            (array) ($record['texts'] ?? []),
            static fn (mixed $read): bool => is_array($read) && isset($read['document_type'], $read['locale'], $read['body_hash']),
        ));
    }

    /**
     * Records the review for one storefront, with its audit line, in one transaction: a review whose trace cannot be written is not recorded.
     *
     * The texts it names are kept beside the ones earlier reviews named, each with its own reviewer: a lawyer who reads one new version reads that one, and says nothing about
     * the others nor takes back what was said about them.
     *
     * @param list<string> $textHashes the hashes of the texts that were read, whole or by their first twelve characters at least
     *
     * @return array{reviewed_by: string, reference: string, reviewed_on: string, recorded_at: string, texts?: list<array<string, mixed>>}
     * @throws InvalidArgumentException with the reason, when the review cannot be recorded
     */
    public function record(string $country, string $reviewedBy, string $reference, string $reviewedOn, array $textHashes = []): array
    {
        $code = strtoupper(trim($country));
        $refusal = $this->refusalToRecord(country: $code, reviewedBy: trim($reviewedBy), reference: trim($reference), reviewedOn: trim($reviewedOn));

        if ($refusal !== null) {
            throw new InvalidArgumentException($refusal);
        }

        $record = [
            'reviewed_by' => trim($reviewedBy),
            'reference' => trim($reference),
            'reviewed_on' => trim($reviewedOn),
            'recorded_at' => CarbonImmutable::now()->toIso8601String(),
        ];

        if ($textHashes === [] && $this->namesTheTexts()) {
            throw new InvalidArgumentException('Name the texts that were read, by the hash of their words: a review speaks for those words and no others.');
        }

        $texts = $this->withTheTextsReadBefore(country: $code, read: $this->textsNamedBy(hashes: $textHashes, country: $code, record: $record));

        if ($texts !== []) {
            $record['texts'] = $texts;
        }

        $this->decisions->write(setting: self::settingName($code), record: $record, action: 'storefront.legal_review.recorded', country: $code);

        return $record;
    }

    /**
     * Withdraws the review, so that the storefront stops selling. False when there was none.
     *
     * @throws InvalidArgumentException when the storefront keeps its old documents or there is no settings table
     */
    public function revoke(string $country, ?string $revokedBy = null): bool
    {
        $code = strtoupper(trim($country));
        $refusal = $this->refusalToRevoke(country: $code);

        if ($refusal !== null) {
            throw new InvalidArgumentException($refusal);
        }

        return $this->decisions->withdraw(
            setting: self::settingName($code),
            action: 'storefront.legal_review.revoked',
            country: $code,
            context: ['revoked_by' => $revokedBy === null || trim($revokedBy) === '' ? null : trim($revokedBy)],
        );
    }

    /**
     * @param list<string> $hashes
     * @param array{reviewed_by: string, reference: string, reviewed_on: string} $record
     *
     * @return list<array<string, mixed>>
     * @throws InvalidArgumentException when a hash names no text of the storefront, or two
     */
    private function textsNamedBy(array $hashes, string $country, array $record): array
    {
        $texts = [];

        foreach ($hashes as $given) {
            $hash = strtolower(trim((string) $given));

            if (preg_match(self::HASH_PATTERN, $hash) !== 1) {
                throw new InvalidArgumentException("\"{$given}\" is not the hash of a text: it is all 64 characters of it, or the first 12 at least, as gcc:storefront:legal-pack prints it.");
            }

            $named = StorefrontLegalDocument::query()
                ->where('country_code', $country)
                ->where('status', '!=', StorefrontLegalDocument::STATUS_ARCHIVED)
                ->where('body_hash', 'like', $hash . '%')
                ->orderBy('id')
                ->get(['document_type', 'locale', 'version', 'body_hash']);

            if ($named->isEmpty()) {
                throw new InvalidArgumentException("No text of {$country} has the hash {$hash}: it changed after it was read, or it belongs to another storefront.");
            }

            if ($named->pluck('body_hash')->unique()->count() > 1) {
                throw new InvalidArgumentException("The hash {$hash} begins the hash of more than one text of {$country}: give all 64 characters.");
            }

            foreach ($named as $text) {
                $texts[] = $text->only(['document_type', 'locale', 'version', 'body_hash']) + array_intersect_key($record, ['reviewed_by' => true, 'reference' => true, 'reviewed_on' => true]);
            }
        }

        return $texts;
    }

    /**
     * @param list<array<string, mixed>> $read
     * @return list<array<string, mixed>> the texts read now, then the ones read before that are not among them
     */
    private function withTheTextsReadBefore(string $country, array $read): array
    {
        $texts = [];

        foreach ([...$read, ...$this->textsReadIn($country)] as $text) {
            $texts["{$text['document_type']}|{$text['locale']}|{$text['body_hash']}"] ??= $text;
        }

        return array_values($texts);
    }

    private function refusalToRecord(string $country, string $reviewedBy, string $reference, string $reviewedOn): ?string
    {
        return match (true) {
            $this->legalReadiness->isGrandfathered($country) => "{$country} keeps the documents it has always had and needs no review recorded here.",
            !in_array($country, StorefrontResolver::fromConfig()->configuredCountries(), true) => "{$country} is not a configured storefront.",
            $reviewedBy === '' || mb_strlen($reviewedBy) > StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH => 'Say who reviewed the texts: the name of the lawyer or of the firm, in at most ' . StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH . ' characters.',
            StorefrontDecisionRecord::namesATool($reviewedBy) => 'A review names a lawyer or a firm that read the texts, not a tool or an assistant.',
            $reference === '' || mb_strlen($reference) > StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH => 'Say where the opinion is written down: the opinion, the ticket or the minutes, in at most ' . StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH . ' characters.',
            !$this->isADay($reviewedOn) => 'Give the day the review was done as YYYY-MM-DD.',
            $reviewedOn > CarbonImmutable::now()->toDateString() => 'The day of a review cannot be in the future.',
            !Schema::hasTable('business_settings') => 'There is no business_settings table.',
            default => null,
        };
    }

    private function refusalToRevoke(string $country): ?string
    {
        return match (true) {
            $this->legalReadiness->isGrandfathered($country) => "{$country} keeps the documents it has always had and has no review to withdraw.",
            !Schema::hasTable('business_settings') => 'There is no business_settings table.',
            default => null,
        };
    }

    private function isADay(string $text): bool
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $text);

        return $day !== false && $day->format('Y-m-d') === $text;
    }

    /** @return array{status: string, reviewed_by: null, reference: null, reviewed_on: null, recorded_at: null} */
    private function status(string $status): array
    {
        return ['status' => $status, 'reviewed_by' => null, 'reference' => null, 'reviewed_on' => null, 'recorded_at' => null];
    }

    private function textOf(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
