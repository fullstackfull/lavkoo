<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Models\BusinessPage;
use App\Models\StorefrontLegalDocument;
use App\Services\Storefront\StorefrontLegalPublisher;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Records the legal pages the Saudi platform already serves as Saudi Arabia's **version 1** in the per-country legal store (I2-01).
 *
 * The store was built for six markets and starts empty, so a readiness report says Saudi Arabia has no terms, no privacy policy and no
 * refund policy — while the Saudi site has been serving all of them for years from `business_pages`. Nothing was wrong with the pages; what
 * was missing was the statement that they ARE the Saudi texts, with the day each took effect.
 *
 * This reads those pages and writes one row per required document type as `SA`, version 1, published, with `approved_at`, `published_at`
 * and `effective_from` on **the day the owner names for that text** — never today's date, which would claim the text took effect when the
 * import ran.
 *
 * ## What only a person can say, it asks for
 *
 *  - **The language.** `business_pages` has no language column, so nothing in the database says which language a page is written in:
 *    `--apply` is refused without `--locale`.
 *  - **The day of each text.** The day a page was last saved is printed as a PROPOSAL and nothing more: it also moves when a page is only
 *    switched off and on again, and the software updater sets it to the day of the update. A type whose day is not named with
 *    `--effective-from=<type>=YYYY-MM-DD` is refused by name, and the others are written.
 *  - **Who wrote it and who approved it.** Two people: a text counts in this store only when someone other than its author approved it, so
 *    one person named twice is refused.
 *
 * ## It does not touch the pages, and it will not run by itself
 *
 *  - **Read-only on `business_pages`.** Nothing is edited, re-slugged, re-published or deleted. The live Saudi site keeps serving exactly
 *    what it serves now, whether this is run or not: the store it writes into is read only once `gcc.storefronts.legal` is on.
 *  - **It records only what is served.** A page that is switched off is not shown by the website, so it is refused by name.
 *  - **Dry run by default.** It prints what it would write and writes nothing. `--apply` is the only way to write.
 *  - **It refuses production unless told twice.** `--apply` in the production environment is refused without `--allow-production`, because
 *    the owner's own rule is that this import is rehearsed on a copy first (charter section 4).
 *  - **Idempotent.** A type that already has any version for `SA`, in any language, is left alone and reported as kept: this can be re-run after a partial
 *    run without making a version 2 of anything.
 *  - **Every text it records leaves its audit line in the same transaction**, because it is written by StorefrontLegalPublisher, the one
 *    writer of the store.
 */
class StorefrontSaudiLegalBaselineCommand extends Command
{
    protected $signature = 'gcc:storefront:saudi-legal-baseline
        {--apply : write the rows; without it nothing is written and the plan is printed}
        {--locale= : the language the pages are written in, ar or en (required with --apply: the pages do not say)}
        {--author= : the id of the admin recorded as the author of these texts (required with --apply)}
        {--approver= : the id of the admin recorded as having approved them, someone other than the author (required with --apply)}
        {--effective-from=* : the day a text took effect, as type=YYYY-MM-DD, once for each type (a type without one is not recorded)}
        {--allow-production : needed as well as --apply to run in the production environment, which the owner rehearses on a copy first}';

    protected $description = "Records the Saudi platform's existing legal pages as Saudi Arabia's version 1 in the per-country legal store, each from the day named for it. Reads business_pages and never edits them; dry run unless --apply";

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

    /** `effective_from` is a TIMESTAMP column, which holds nothing before 1970. */
    private const EARLIEST_DAY = '1971-01-01';

    private const RECORDABLE = 'recordable';

    private const REFUSED = 'refused';

    private const NOTHING_TO_DO = 'nothing to do';

    public function handle(StorefrontLegalPublisher $publisher): int
    {
        $missingTable = $this->missingTable();

        if ($missingTable !== null) {
            $this->error($missingTable);

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $locale = strtolower(trim((string) $this->option('locale')));

        try {
            $days = $this->daysNamed();

            if ($apply) {
                $this->refuseToWriteWithout(locale: $locale);
            }
        } catch (InvalidArgumentException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        $rows = array_map(
            fn (mixed $type): array => $this->planFor(type: (string) $type, day: $days[$type] ?? null),
            array_values((array) config('gcc.storefronts.legal.required_documents', array_keys(self::PAGES_OF_A_TYPE))),
        );

        $this->table(['type', 'page', 'last saved (a proposal, not its date)', 'takes effect', 'what happens'], array_map(static fn (array $row): array => [
            $row['type'],
            $row['slug'] ?? '(no page)',
            $row['last_saved'] ?? '',
            $row['day']?->toDateString() ?? '',
            $row['verdict'],
        ], $rows));

        return $apply
            ? $this->write(publisher: $publisher, rows: $rows, locale: $locale)
            : $this->reportDryRun(rows: $rows);
    }

    /** @param list<array{state: string}> $rows */
    private function reportDryRun(array $rows): int
    {
        $this->info(sprintf(
            'Dry run: %d of %d would be recorded. Nothing was written. To write: --apply --locale= --author= --approver= and --effective-from=<type>=YYYY-MM-DD for each type.',
            count($this->inState(rows: $rows, state: self::RECORDABLE)),
            count($rows),
        ));

        return self::SUCCESS;
    }

    /** @param list<array{type: string, slug: ?string, day: ?CarbonImmutable, body: ?string, state: string, verdict: string}> $rows */
    private function write(StorefrontLegalPublisher $publisher, array $rows, string $locale): int
    {
        $written = 0;

        foreach ($this->inState(rows: $rows, state: self::RECORDABLE) as $row) {
            $text = $publisher->recordTextServedBeforeTheStore(
                country: self::COUNTRY,
                documentType: $row['type'],
                locale: $locale,
                body: $row['body'],
                author: (int) $this->option('author'),
                approver: (int) $this->option('approver'),
                inForceSince: $row['day'],
                source: 'business_pages/' . $row['slug'],
            );

            $written += $text === null ? 0 : 1;
        }

        $this->info(sprintf('Recorded %d of %d as Saudi version 1. The pages themselves were not touched.', $written, count($rows)));

        $refused = $this->inState(rows: $rows, state: self::REFUSED);

        foreach ($refused as $row) {
            $this->error("{$row['type']} was not recorded. {$row['verdict']}");
        }

        return $refused === [] ? self::SUCCESS : self::FAILURE;
    }

    private function missingTable(): ?string
    {
        return match (true) {
            !Schema::hasTable('storefront_legal_documents') => 'The legal store has not been migrated, so there is nowhere to record the baseline.',
            !Schema::hasTable('business_pages') => 'There are no business pages to read, so there is no Saudi baseline to record.',
            default => null,
        };
    }

    /** @throws InvalidArgumentException when something only a person can say was not said, or production was not confirmed */
    private function refuseToWriteWithout(string $locale): void
    {
        if (preg_match('/^[a-z]{2}$/', $locale) !== 1) {
            throw new InvalidArgumentException('--locale is required with --apply, as two letters, ar or en: the pages do not say which language they are written in.');
        }

        $author = $this->personNamedBy(option: 'author');
        $approver = $this->personNamedBy(option: 'approver');

        if ($author === $approver) {
            throw new InvalidArgumentException("Admin {$author} is named as author and as approver: a text counts only when someone other than its author approved it. Name two people.");
        }

        if (app()->environment('production') && !$this->option('allow-production')) {
            throw new InvalidArgumentException('Refusing to write in production without --allow-production. The owner rehearses this import on a copy of the database first (charter section 4).');
        }
    }

    /** An admin of the platform. Whether the account is still switched on is not asked: who wrote a text years ago may have left since. */
    private function personNamedBy(string $option): int
    {
        $value = trim((string) $this->option($option));

        if (preg_match('/^[1-9][0-9]*$/', $value) !== 1) {
            throw new InvalidArgumentException("--{$option} is required with --apply, as the id of an admin: a legal text with nobody's name on it is what this store exists to prevent.");
        }

        if (!Admin::query()->whereKey((int) $value)->exists()) {
            throw new InvalidArgumentException("There is no admin {$value} to record as {$option}.");
        }

        return (int) $value;
    }

    /**
     * @return array<string, CarbonImmutable> the day named for each type
     * @throws InvalidArgumentException when a day is not one: a mistyped day is corrected before anything is written, not skipped
     */
    private function daysNamed(): array
    {
        $days = [];

        foreach ((array) $this->option('effective-from') as $named) {
            [$type, $day] = array_map(trim(...), explode('=', (string) $named, limit: 2)) + [1 => ''];

            if (!array_key_exists($type, self::PAGES_OF_A_TYPE)) {
                throw new InvalidArgumentException("--effective-from={$named} names no document type: it is type=YYYY-MM-DD, with " . implode(', ', array_keys(self::PAGES_OF_A_TYPE)) . ' as the type.');
            }

            if (isset($days[$type])) {
                throw new InvalidArgumentException("--effective-from names a day for {$type} twice.");
            }

            $moment = CarbonImmutable::hasFormat($day, 'Y-m-d') ? CarbonImmutable::createFromFormat('!Y-m-d', $day) : null;

            if ($moment === null || $moment->toDateString() !== $day || $day < self::EARLIEST_DAY || $moment->isFuture()) {
                throw new InvalidArgumentException("--effective-from={$named} is not a day that has come, as YYYY-MM-DD.");
            }

            $days[$type] = $moment;
        }

        return $days;
    }

    /** @return array{type: string, slug: ?string, last_saved: ?string, day: ?CarbonImmutable, body: ?string, state: string, verdict: string} */
    private function planFor(string $type, ?CarbonImmutable $day): array
    {
        $plan = ['type' => $type, 'slug' => null, 'last_saved' => null, 'day' => $day, 'body' => null, 'state' => self::NOTHING_TO_DO];

        if (!array_key_exists($type, self::PAGES_OF_A_TYPE)) {
            return ['verdict' => 'no page is known for this type'] + $plan;
        }

        if ($this->hasAVersion(type: $type)) {
            return ['verdict' => 'kept: a version already exists'] + $plan;
        }

        $page = $this->pageOf(type: $type);

        if ($page === null || trim((string) $page->description) === '') {
            return ['slug' => $page?->slug, 'verdict' => 'nothing to record: the page is missing or empty'] + $plan;
        }

        $plan = ['slug' => (string) $page->slug, 'last_saved' => ($page->updated_at ?? $page->created_at)?->toDateString()] + $plan;

        return match (true) {
            (int) $page->status !== 1 => ['state' => self::REFUSED, 'verdict' => "The page {$page->slug} is switched off, so the website does not serve it: only a text that is served is recorded."] + $plan,
            $day === null => ['state' => self::REFUSED, 'verdict' => "No day is named for the page {$page->slug}: say when its text took effect with --effective-from={$type}=YYYY-MM-DD."] + $plan,
            default => ['state' => self::RECORDABLE, 'body' => trim((string) $page->description), 'verdict' => 'would record as version 1'] + $plan,
        };
    }

    /** The page a type is served from: one that is switched on before one that is not, then the canonical slug before the older ones. */
    private function pageOf(string $type): ?BusinessPage
    {
        $slugs = self::PAGES_OF_A_TYPE[$type];

        /** @var Collection<int, BusinessPage> $pages */
        $pages = BusinessPage::query()->whereIn('slug', $slugs)->get();

        return $pages->sortBy(static fn (BusinessPage $page): array => [(int) $page->status === 1 ? 0 : 1, array_search($page->slug, $slugs, true)])->first();
    }

    /** In any language: a page is written in one, so running this again under another locale must not record the same words as a second language. */
    private function hasAVersion(string $type): bool
    {
        return StorefrontLegalDocument::query()->where('country_code', self::COUNTRY)->where('document_type', $type)->exists();
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function inState(array $rows, string $state): array
    {
        return array_values(array_filter($rows, static fn (array $row): bool => $row['state'] === $state));
    }
}
