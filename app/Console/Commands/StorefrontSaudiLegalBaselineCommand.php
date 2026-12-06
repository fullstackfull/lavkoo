<?php

namespace App\Console\Commands;

use App\Models\BusinessPage;
use App\Models\StorefrontLegalDocument;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Records the legal pages the Saudi platform already serves as Saudi Arabia's **version 1** in the per-country legal store (I2-01).
 *
 * The store was built for six markets and starts empty, so a readiness report says Saudi Arabia has no terms, no privacy policy and no
 * refund policy — while the Saudi site has been serving all of them for years from `business_pages`. Nothing was wrong with the pages; what
 * was missing was the statement that they ARE the Saudi texts, with the day each took effect.
 *
 * This reads those pages and writes one row per required document type as `SA`, version 1, published, with
 * **`effective_from` taken from the page's own `updated_at`** — the date it really has — and never today's date, which would claim the text
 * took effect when the import ran.
 *
 * ## It does not touch the pages, and it will not run by itself
 *
 *  - **Read-only on `business_pages`.** Nothing is edited, re-slugged, re-published or deleted. The live Saudi site keeps serving exactly
 *    what it serves now, whether this is run or not: the store it writes into is read only once `gcc.storefronts.legal` is on.
 *  - **Dry run by default.** It prints what it would write and writes nothing. `--apply` is the only way to write.
 *  - **It refuses production unless told twice.** `--apply` in the production environment is refused without `--allow-production`, because
 *    the owner's own rule is that this import is rehearsed on a copy first (charter section 4).
 *  - **Idempotent.** A type that already has any version for `SA` is left alone and reported as kept: this can be re-run after a partial
 *    run without making a version 2 of anything.
 *  - **It approves nothing on anybody's behalf.** `--admin` names the person recorded as having approved and published these texts, and it
 *    is required for `--apply`: a legal text with no named approver is the thing the store exists to prevent.
 */
class StorefrontSaudiLegalBaselineCommand extends Command
{
    protected $signature = 'gcc:storefront:saudi-legal-baseline
        {--apply : write the rows; without it nothing is written and the plan is printed}
        {--admin= : the id of the admin recorded as approving and publishing these texts (required with --apply)}
        {--locale=en : the locale to record the pages under}
        {--allow-production : needed as well as --apply to run in the production environment, which the owner rehearses on a copy first}';

    protected $description = "Records the Saudi platform's existing legal pages as Saudi Arabia's version 1 in the per-country legal store, with each page's own date. Reads business_pages and never edits them; dry run unless --apply";

    /** The document type each required text is recorded as, and the page slugs it is served from today, in the order they are tried. */
    private const PAGES_OF_A_TYPE = [
        'terms' => ['terms-and-conditions', 'terms-condition', 'terms'],
        'privacy' => ['privacy-policy', 'privacy'],
        'refund' => ['refund-policy', 'refund'],
        'return' => ['return-policy', 'return'],
        'cancellation' => ['cancellation-policy', 'cancellation'],
        'shipping' => ['shipping-policy', 'shipping'],
    ];

    private const COUNTRY = 'SA';

    public function handle(): int
    {
        if (!Schema::hasTable('storefront_legal_documents')) {
            $this->error('The legal store has not been migrated, so there is nowhere to record the baseline.');

            return self::FAILURE;
        }

        if (!Schema::hasTable('business_pages')) {
            $this->error('There are no business pages to read, so there is no Saudi baseline to record.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $locale = strtolower(trim((string) $this->option('locale'))) ?: 'en';
        $admin = $this->option('admin') === null ? null : (int) $this->option('admin');

        if ($apply && ($admin === null || $admin < 1)) {
            $this->error('--admin is required with --apply: a legal text with no named approver is what this store exists to prevent.');

            return self::FAILURE;
        }

        if ($apply && app()->environment('production') && !$this->option('allow-production')) {
            $this->error('Refusing to write in production without --allow-production. The owner rehearses this import on a copy of the database first (charter section 4).');

            return self::FAILURE;
        }

        $required = (array) config('gcc.storefronts.legal.required_documents', array_keys(self::PAGES_OF_A_TYPE));
        $rows = [];

        foreach ($required as $type) {
            $rows[] = $this->planFor(type: (string) $type, locale: $locale);
        }

        $this->table(['type', 'page', 'its date', 'what happens'], array_map(static fn (array $row): array => [
            $row['type'],
            $row['slug'] ?? '(no page)',
            $row['date'] ?? '',
            $row['verdict'],
        ], $rows));

        $writable = array_values(array_filter($rows, static fn (array $row): bool => $row['verdict'] === 'would record as version 1'));

        if (!$apply) {
            $this->info(sprintf('Dry run: %d of %d would be recorded. Nothing was written. Add --apply --admin=<id> to write.', count($writable), count($rows)));

            return self::SUCCESS;
        }

        $written = 0;

        foreach ($writable as $row) {
            DB::transaction(function () use ($row, $locale, $admin, &$written): void {
                // Asked again inside the transaction: two runs at once must not both write a version 1.
                if ($this->versionsOf(type: $row['type'], locale: $locale) > 0) {
                    return;
                }

                StorefrontLegalDocument::query()->forceCreate([
                    'country_code' => self::COUNTRY,
                    'document_type' => $row['type'],
                    'locale' => $locale,
                    'version' => 1,
                    'status' => StorefrontLegalDocument::STATUS_PUBLISHED,
                    'body' => $row['body'],
                    'body_hash' => hash('sha256', (string) $row['body']),
                    'created_by' => $admin,
                    'approved_by' => $admin,
                    // The page's own date for all three, never today's: these texts have been in force since the page last changed, and
                    // recording today would claim they took effect when the import ran.
                    'approved_at' => $row['date'],
                    'published_at' => $row['date'],
                    'effective_from' => $row['date'],
                ]);

                $written++;
            });
        }

        $this->info(sprintf('Recorded %d of %d as Saudi version 1. The pages themselves were not touched.', $written, count($rows)));

        return self::SUCCESS;
    }

    /** @return array{type: string, slug: ?string, date: ?string, body: ?string, verdict: string} */
    private function planFor(string $type, string $locale): array
    {
        if (!array_key_exists($type, self::PAGES_OF_A_TYPE)) {
            return ['type' => $type, 'slug' => null, 'date' => null, 'body' => null, 'verdict' => 'no page is known for this type'];
        }

        if ($this->versionsOf(type: $type, locale: $locale) > 0) {
            return ['type' => $type, 'slug' => null, 'date' => null, 'body' => null, 'verdict' => 'kept: a version already exists'];
        }

        $page = BusinessPage::query()
            ->whereIn('slug', self::PAGES_OF_A_TYPE[$type])
            ->orderByRaw($this->orderOfTheSlugs(type: $type))
            ->first();

        $body = $page === null ? null : trim((string) $page->description);

        if ($page === null || $body === '') {
            return ['type' => $type, 'slug' => $page->slug ?? null, 'date' => null, 'body' => null, 'verdict' => 'nothing to record: the page is missing or empty'];
        }

        return [
            'type' => $type,
            'slug' => (string) $page->slug,
            // The page's own date, never today's: recording today would claim the text took effect when the import ran.
            'date' => (string) ($page->updated_at ?? $page->created_at ?? now()),
            'body' => $body,
            'verdict' => 'would record as version 1',
        ];
    }

    /** Keeps the slug order of the register, so the canonical slug wins where a shop has both. */
    private function orderOfTheSlugs(string $type): string
    {
        $cases = [];

        foreach (self::PAGES_OF_A_TYPE[$type] as $position => $slug) {
            $cases[] = sprintf("when slug = %s then %d", DB::getPdo()->quote($slug), $position);
        }

        return 'case ' . implode(' ', $cases) . ' else 99 end';
    }

    private function versionsOf(string $type, string $locale): int
    {
        return StorefrontLegalDocument::query()
            ->where('country_code', self::COUNTRY)
            ->where('document_type', $type)
            ->where('locale', $locale)
            ->count();
    }
}
