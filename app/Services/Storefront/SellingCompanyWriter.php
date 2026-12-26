<?php

namespace App\Services\Storefront;

use App\Models\LegalEntity;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Registers or changes the company that sells in one country, for the console command and for the setup of a market in the panel. It writes the registry only:
 * an order that was already stamped keeps the frozen copy it carries. It takes the facts as the owner gives them and invents none.
 */
final class SellingCompanyWriter
{
    public function __construct(
        private readonly LegalEntityRegistry $registry,
        private readonly OneInvoiceSeriesPerCompany $oneSeries,
        private readonly InvoiceNumberAllocator $invoices,
        private readonly AuditLogger $audit,
    ) {
    }

    /** Why no company can be registered in this country, whatever its facts are, or null. */
    public function refusalToRegisterIn(string $country): ?string
    {
        $served = StorefrontResolver::fromConfig()->countriesServed();

        return match (true) {
            StorefrontCountry::isASecondShop($country) => StorefrontCountry::refusalToFileUnder($country),
            !in_array($country, $served, true) => "{$country} is not one of the configured storefront countries (" . implode(', ', $served) . ').',
            !$this->registry->isMigrated() => 'The legal_entities table does not exist yet: run the migrations first.',
            default => null,
        };
    }

    /** Why the invoice series that was given cannot be this company's, or null: a second company in one series would leave gaps in both. */
    public function seriesOfAnotherCompany(string $country, string $series): ?string
    {
        $holder = trim($series) === '' ? null : $this->oneSeries->otherHolderOf(series: trim($series), country: $country);

        return $holder === null
            ? null
            : "The invoice series {$series} belongs to the company of {$holder}, which has it or has sold under it."
                . ' Two companies cannot share one: their invoices would be numbered in one sequence.';
    }

    /**
     * @param array<string, string|null> $values the columns that were given, an empty value clearing an optional one
     * @param bool|null $isActive whether new orders of the country are stamped with it, or null to leave that as it is
     * @param string|null $by the person of the panel who writes it, named in an audit line of the same transaction
     * @throws InvalidArgumentException with the reason, when it cannot be written
     */
    public function write(string $country, array $values, ?bool $isActive = null, ?string $by = null): LegalEntity
    {
        $this->refuse($this->refusalToRegisterIn(country: $country) ?? $this->seriesOfAnotherCompany(country: $country, series: (string) ($values['invoice_series_key'] ?? '')));
        $existing = LegalEntity::query()->where('country', $country)->first();
        $this->refuse($existing === null && !isset($values['legal_name']) ? "{$country} has no company yet: its registered name is required." : null);
        $before = $existing?->only(array_keys($values));

        $company = $existing ?? new LegalEntity(['country' => $country, 'status' => true]);
        $company->fill($values);
        $this->refuse($this->refusalToNumberItsInvoices(company: $company));
        $company->status = $isActive ?? $company->status;

        DB::transaction(function () use ($company, $values, $before, $country, $by): void {
            $company->save();

            if ($by !== null) {
                $this->audit->recordOrFail(
                    action: $before === null ? 'storefront.company.registered' : 'storefront.company.changed',
                    subject: ['type' => 'storefront', 'id' => $country],
                    before: $before,
                    after: [...$values, 'status' => (bool) $company->status],
                    context: ['by' => trim($by)],
                    country: $country,
                );
            }
        });
        $this->registry->flush();

        return $company;
    }

    /**
     * Why this company cannot number its invoices the way it is about to be saved, or null.
     *
     * The day is where the invoices that customers already hold end: every order placed since then takes a number. So none may have been placed yet, and
     * numbering is on by then, or what is sold until it is would be handed an invoice without one.
     */
    private function refusalToNumberItsInvoices(LegalEntity $company): ?string
    {
        $day = $company->invoices_numbered_from?->toDateString();

        if ($day === null) {
            return null;
        }

        if ($this->invoices->firstNumberOf($company) === null) {
            return trim((string) $company->invoice_series_key) === ''
                ? "{$company->country} has no invoice series: give it one with --invoice-series."
                : 'The format of the invoice numbers has to hold {number}, or {number:6} for six digits, may hold {series}, {year} and {country}, and prints 64 characters at most.';
        }

        return match (true) {
            !$company->isDirty('invoices_numbered_from') => null,
            !config('gcc.invoice.series.enabled') => 'Invoice numbers are switched off. Set GCC_INVOICE_SERIES_ENABLED first: what is sold before that would be handed an invoice without a number.',
            $company->exists && DB::table('orders')->where('legal_entity_id', $company->id)->where('created_at', '>=', $day)->exists()
                => "Orders of {$company->country} were placed since {$day}, and their customers hold invoices without a number. Choose a later day.",
            default => null,
        };
    }

    private function refuse(?string $reason): void
    {
        if ($reason !== null) {
            throw new InvalidArgumentException($reason);
        }
    }
}
