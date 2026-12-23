<?php

namespace App\Services\Storefront;

use App\Models\StorefrontLegalAcceptance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Records a customer's acceptance of the legal text they were shown (GCC-11): the version their side named, recorded as what it is, or the text the storefront shows now when
 * it named none ({@see LegalTextTheCustomerSaw}). Only the document types the configuration marks as
 * needing explicit acceptance are recorded, and identity is kept only when the privacy policy allows it. A guest is kept as a hash.
 *
 * The receipt is scoped by STOREFRONT and by SELLING COMPANY (GCC-13). The storefront has always been on it; the company was the one
 * platform-wide string `GCC_LEGAL_ENTITY`, so a receipt for the Kuwaiti terms named whatever company the installation had been configured
 * with -- which is no answer at all on a platform that sells under six. The company now comes from the registry that answers the same
 * question for an order's own stamp (App\Services\Storefront\LegalEntityRegistry), so a customer's receipt and the sale it belongs to name
 * the same company, and a frozen copy of that company's identity is kept beside its id for the same reason an order keeps one: a receipt
 * is read years later, after the company's name or tax number has been changed, and it has to say what the customer was told THEN.
 *
 * The `legal_entity` text column is left exactly as it was, holding the configured value. It is the contractual label an operator sets and
 * no reader of it changes behaviour here; whether it should be per storefront or retired now the registry answers is the owner's, and it is
 * written down in this track's handoff rather than decided in code.
 *
 * Nothing new is recorded while legal entities are off (the default), before the registry's migrations have run, before this table has the
 * two columns, or while the storefront has no active company: the row is then byte for byte the row that was written before any of this.
 */
final class StorefrontLegalAcceptanceRecorder
{
    private const ENTITY_COLUMN = 'legal_entity_id';

    private const SNAPSHOT_COLUMN = 'entity_snapshot';

    /** What the customer's side named and what it is. Before their migration a receipt is written without them, and one that has nothing else to name is not written. */
    private const SHOWN_COLUMNS = ['shown_version', 'shown_standing', 'page_slug', 'page_saved_at'];

    /** How long a "no" is remembered, so a worker started before the migration notices it without a restart. A "yes" lasts for the process. */
    private const NEGATIVE_ANSWER_SECONDS = 30;

    /** @var array<string, array{value: bool, at: int}> by the first column of each question */
    private array $columnsAnswers = [];

    public function __construct(
        private readonly LegalTextTheCustomerSaw $textSeen,
        private readonly LegalEntityRegistry $companies,
    ) {
    }

    public function recordIfRequired(
        string $storefrontCountry,
        string $documentType,
        string $locale,
        ?int $customerId = null,
        ?string $guestId = null,
        ?int $orderId = null,
        ?CarbonImmutable $acceptedAt = null,
        ?string $versionNamed = null,
    ): ?StorefrontLegalAcceptance {
        if (!in_array($documentType, (array) config('gcc.storefronts.legal.explicit_acceptance', []), true)) {
            return null;
        }

        $seen = $this->textSeen->find(country: $storefrontCountry, documentType: $documentType, locale: $locale, versionNamed: $versionNamed);
        if ($seen === null) {
            throw new RuntimeException("Storefront [{$storefrontCountry}] shows no [{$documentType}] text in [{$locale}].");
        }

        $namesWhatWasShown = $this->columnsReady(self::SHOWN_COLUMNS);
        if ($seen->document === null && !$namesWhatWasShown) {
            throw new RuntimeException("A [{$documentType}] text of storefront [{$storefrontCountry}] with no version of its own waits for the migration that lets a receipt name it.");
        }

        $storeIdentity = (bool) config('gcc.storefronts.legal.store_identity', false);

        $acceptance = StorefrontLegalAcceptance::query()->make([
            'storefront_country' => strtoupper($storefrontCountry),
            'legal_entity' => config('gcc.storefronts.legal.legal_entity'),
            'document_type' => $documentType,
            'locale' => $seen->locale,
            'legal_document_id' => $seen->document?->id,
            'document_version' => $seen->document?->version,
            'document_hash' => $seen->hash,
            'customer_id' => $storeIdentity ? $customerId : null,
            'guest_hash' => $storeIdentity && $guestId !== null ? hash('sha256', $guestId) : null,
            'order_id' => $orderId,
            'accepted_at' => $acceptedAt ?? CarbonImmutable::now(),
        ]);

        if ($namesWhatWasShown) {
            $this->nameWhatWasShown(acceptance: $acceptance, seen: $seen);
        }
        $this->nameTheSellingCompany(acceptance: $acceptance, storefrontCountry: $storefrontCountry);
        $acceptance->save();

        return $acceptance;
    }

    /** Set as attributes rather than passed to make(), for the reason the company is below: the columns of a write-once receipt are not filled from a caller's array. */
    private function nameWhatWasShown(StorefrontLegalAcceptance $acceptance, LegalTextSeen $seen): void
    {
        $acceptance->shown_version = $seen->versionNamed;
        $acceptance->shown_standing = $seen->standing;
        $acceptance->page_slug = $seen->pageSlug;
        $acceptance->page_saved_at = $seen->pageSavedAt;
    }

    /**
     * Puts the storefront's selling company on the receipt: its id, and the frozen copy of its identity the registry hands out, which is
     * the same copy an order's own stamp carries.
     *
     * Set as attributes rather than passed to make(): they are not in the model's fillable list, because mass assignment is how a column of
     * a write-once receipt gets filled from whatever array a caller happened to hold, and these two say which company a customer contracted
     * with. Nothing is set while the registry answers nothing, so a row then carries two nulls and is read as every row written before this.
     */
    private function nameTheSellingCompany(StorefrontLegalAcceptance $acceptance, string $storefrontCountry): void
    {
        if (!$this->columnsReady([self::ENTITY_COLUMN, self::SNAPSHOT_COLUMN])) {
            return;
        }

        $entity = $this->companies->forCountry($storefrontCountry);

        if ($entity === null) {
            return;
        }

        $acceptance->{self::ENTITY_COLUMN} = (int) $entity->id;
        $acceptance->{self::SNAPSHOT_COLUMN} = json_encode($this->companies->identityOf($entity), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Whether this table has these columns, that is whether their migration has run. A "no" is re-asked so a worker notices the migration without a restart.
     *
     * @param list<string> $columns
     */
    private function columnsReady(array $columns): bool
    {
        $answer = $this->columnsAnswers[$columns[0]] ?? null;

        if ($answer !== null && ($answer['value'] || time() - $answer['at'] < self::NEGATIVE_ANSWER_SECONDS)) {
            return $answer['value'];
        }

        $ready = Schema::hasColumns('storefront_legal_acceptances', $columns);
        $this->columnsAnswers[$columns[0]] = ['value' => $ready, 'at' => time()];

        return $ready;
    }
}
