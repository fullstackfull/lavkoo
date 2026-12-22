<?php

namespace App\Services\Storefront;

use App\Models\LegalEntity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One invoice series for each company (GCC-13, D1-03). InvoiceNumberAllocator works the next number out from the series key alone, so two companies with one
 * key would take turns in one sequence, and each would be left with gaps that its tax authority reads as missing invoices.
 *
 * Asked where a key is written (gcc:legal-entity:upsert) and by the readiness reports (gcc:legal-entity:list and gcc:storefront:state). The unique key on
 * legal_entities.invoice_series_key stands under both, on every database whose rows allowed it.
 *
 * Two keys are one series when they differ only in case or in the spaces around them: that is how the production engine compares the column the numbers are
 * kept under, whatever PHP would say.
 */
final class OneInvoiceSeriesPerCompany
{
    public function __construct(private readonly LegalEntityRegistry $registry)
    {
    }

    /**
     * The country of another company that this series belongs to, or null when the company of this country may have it.
     *
     * A series belongs to the company that has it now, and to one that has sold under it: an order keeps the key it was stamped with and is numbered under it
     * whenever its invoice is first printed, so a key that a company gave up is not free. A company that has the key already is not asked about its past.
     */
    public function otherHolderOf(string $series, string $country): ?string
    {
        $registered = $this->registeredSeries();
        $holder = $this->holderOtherThan(country: $country, series: $series, holders: $registered);
        $hasItAlready = $registered->contains(fn (object $row): bool => $row->country === $country && $this->isOneSeries($row->series, $series));

        return $holder === null && !$hasItAlready
            ? $this->holderOtherThan(country: $country, series: $series, holders: $this->seriesOfOrdersSold())
            : $holder;
    }

    /**
     * The series that more than one company has, each with the countries of the companies that have it.
     *
     * @return list<array{series: string, countries: list<string>}>
     */
    public function shared(): array
    {
        return $this->registeredSeries()
            ->groupBy(fn (object $row): string => $this->comparable($row->series))
            ->filter(static fn (Collection $rows): bool => $rows->count() > 1)
            ->map(static fn (Collection $rows): array => ['series' => trim($rows->first()->series), 'countries' => $rows->pluck('country')->all()])
            ->values()
            ->all();
    }

    /**
     * The countries of the other companies that have the invoice series of this country's company.
     *
     * @return list<string>
     */
    public function countriesSharingTheSeriesOf(string $country): array
    {
        foreach ($this->shared() as $shared) {
            if (in_array($country, $shared['countries'], true)) {
                return array_values(array_diff($shared['countries'], [$country]));
            }
        }

        return [];
    }

    /** @param Collection<int, object{country: ?string, series: ?string}> $holders */
    private function holderOtherThan(string $country, string $series, Collection $holders): ?string
    {
        return $holders->first(fn (object $row): bool => $row->country !== $country && $this->isOneSeries($row->series, $series))?->country;
    }

    /** @return Collection<int, object{country: string, series: string}> the companies that have a series, by country */
    private function registeredSeries(): Collection
    {
        if (!$this->registry->isMigrated()) {
            return collect();
        }

        return LegalEntity::query()->orderBy('country')->get(['country', 'invoice_series_key as series'])->toBase()
            ->filter(static fn (LegalEntity $entity): bool => trim((string) $entity->series) !== '')
            ->values();
    }

    /** @return Collection<int, object{country: ?string, series: ?string}> the series orders were stamped with, and the country of the company that sold them */
    private function seriesOfOrdersSold(): Collection
    {
        if (!Schema::hasColumn('orders', 'entity_snapshot')) {
            return collect();
        }

        return DB::table('orders')->whereNotNull('entity_snapshot->invoice_series_key')->distinct()
            ->get(['entity_snapshot->country as country', 'entity_snapshot->invoice_series_key as series']);
    }

    private function isOneSeries(?string $one, ?string $other): bool
    {
        return $this->comparable($one) === $this->comparable($other);
    }

    private function comparable(?string $series): string
    {
        return mb_strtoupper(trim((string) $series));
    }
}
