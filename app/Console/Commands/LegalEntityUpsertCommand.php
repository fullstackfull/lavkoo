<?php

namespace App\Console\Commands;

use App\Models\LegalEntity;
use App\Services\Storefront\InvoiceNumberAllocator;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\OneInvoiceSeriesPerCompany;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;
use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Registers or changes the company that sells in one storefront country. It writes the registry only: an order that was already stamped keeps the frozen
 * copy it carries, and nothing is stamped until legal entities are switched on. The facts (the legal name, the tax and commercial registration, the
 * invoice series) come from the owner and counsel; this command takes them as they are given and invents none.
 */
class LegalEntityUpsertCommand extends Command
{
    protected $signature = 'gcc:legal-entity:upsert
        {country : the storefront country the company sells in (one of the configured countries, for example KW)}
        {--legal-name= : the registered name of the company (required when the country has none yet)}
        {--trade-name= : the name it trades under}
        {--tax-number= : the tax (VAT) registration number}
        {--registration-number= : the commercial registration number}
        {--invoice-series= : the key of its invoice series: up to 16 letters, digits or dashes, and not the series of another company}
        {--invoices-from= : the first day, written as 2027-01-31, whose orders take a number of that series; an order placed before it keeps the invoice it has. Empty stops numbering}
        {--invoice-format= : how those numbers read where its country asks for another shape than the platform\'s (GCC_INVOICE_SERIES_FORMAT)}
        {--address= : the registered address}
        {--activate : make the company active, so that new orders of the country are stamped with it}
        {--deactivate : make the company inactive: new orders of the country carry none, the orders already stamped keep theirs}';

    protected $description = 'Register or change the company (legal entity) that sells in one storefront country';

    private const TEXT_OPTIONS = [
        'legal-name' => ['column' => 'legal_name', 'limit' => 191],
        'trade-name' => ['column' => 'trade_name', 'limit' => 191],
        'tax-number' => ['column' => 'tax_registration_number', 'limit' => 64],
        'registration-number' => ['column' => 'commercial_registration_number', 'limit' => 64],
        'invoice-series' => ['column' => 'invoice_series_key', 'limit' => 16],
        'invoices-from' => ['column' => 'invoices_numbered_from', 'limit' => 10],
        'invoice-format' => ['column' => 'invoice_number_format', 'limit' => 64],
        'address' => ['column' => 'address', 'limit' => 1000],
    ];

    public function handle(LegalEntityRegistry $registry, OneInvoiceSeriesPerCompany $oneSeries, InvoiceNumberAllocator $invoices): int
    {
        $country = strtoupper(trim((string) $this->argument('country')));

        $error = $this->refusal(registry: $registry, oneSeries: $oneSeries, country: $country);
        if ($error !== null) {
            $this->error($error);

            return self::FAILURE;
        }

        $values = $this->givenValues();
        $existing = LegalEntity::query()->where('country', $country)->first();

        if ($existing === null && !isset($values['legal_name'])) {
            $this->error("{$country} has no company yet: --legal-name is required.");

            return self::FAILURE;
        }

        $entity = $existing ?? new LegalEntity(['country' => $country, 'status' => true]);
        $entity->fill($values);

        $error = $this->refusalToNumberItsInvoices(company: $entity, invoices: $invoices);
        if ($error !== null) {
            $this->error($error);

            return self::FAILURE;
        }

        if ($this->option('activate') || $this->option('deactivate')) {
            $entity->status = (bool) $this->option('activate');
        }
        $entity->save();
        $registry->flush();

        $this->line(sprintf('%s %s: %s (%s).', $existing === null ? 'Registered' : 'Updated', $country, $entity->legal_name, $entity->status ? 'active' : 'inactive'));
        if ($entity->invoices_numbered_from !== null) {
            $this->line(sprintf(
                'Orders placed from %s take an invoice number of its own series, the first of which reads %s.',
                $entity->invoices_numbered_from->toDateString(),
                $invoices->firstNumberOf($entity),
            ));
        }

        return self::SUCCESS;
    }

    private function refusal(LegalEntityRegistry $registry, OneInvoiceSeriesPerCompany $oneSeries, string $country): ?string
    {
        return match (true) {
            StorefrontCountry::isASecondShop($country) => StorefrontCountry::refusalToFileUnder($country),
            !in_array($country, StorefrontResolver::fromConfig()->countriesServed(), true) => "{$country} is not one of the configured storefront countries (" . implode(', ', StorefrontResolver::fromConfig()->countriesServed()) . ').',
            !$registry->isMigrated() => 'The legal_entities table does not exist yet: run the migrations first.',
            (bool) $this->option('activate') && (bool) $this->option('deactivate') => '--activate and --deactivate cannot be given together.',
            default => $this->invalidOption() ?? $this->seriesOfAnotherCompany(oneSeries: $oneSeries, country: $country),
        };
    }

    /** The first option that is empty or longer than its column, or null. */
    private function invalidOption(): ?string
    {
        foreach (self::TEXT_OPTIONS as $name => $rule) {
            $value = $this->option($name);

            if ($value === null) {
                continue;
            }
            if (trim((string) $value) === '' && $name === 'legal-name') {
                return '--legal-name cannot be empty.';
            }
            if (mb_strlen((string) $value) > $rule['limit']) {
                return "--{$name} is longer than {$rule['limit']} characters.";
            }
        }

        $series = $this->option('invoice-series');
        if ($series !== null && $series !== '' && preg_match('/^[A-Za-z0-9-]{1,16}$/', (string) $series) !== 1) {
            return '--invoice-series takes letters, digits and dashes only.';
        }

        $day = (string) $this->option('invoices-from');
        $dayRead = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
        if ($day !== '' && ($dayRead === false || $dayRead->format('Y-m-d') !== $day)) {
            return '--invoices-from takes a day written as 2027-01-31.';
        }

        return null;
    }

    /**
     * Why this company cannot number its invoices the way it is about to be saved, or null.
     *
     * The day is where the invoices that customers already hold end: every order placed since then takes a number. So none may have been placed yet, and
     * numbering is on by then, or what is sold until it is would be handed an invoice without one.
     */
    private function refusalToNumberItsInvoices(LegalEntity $company, InvoiceNumberAllocator $invoices): ?string
    {
        $day = $company->invoices_numbered_from?->toDateString();

        if ($day === null) {
            return null;
        }

        if ($invoices->firstNumberOf($company) === null) {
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

    /** Why the invoice series that was given cannot be this company's, or null: a second company in one series would leave gaps in both. */
    private function seriesOfAnotherCompany(OneInvoiceSeriesPerCompany $oneSeries, string $country): ?string
    {
        $series = trim((string) $this->option('invoice-series'));
        $holder = $series === '' ? null : $oneSeries->otherHolderOf(series: $series, country: $country);

        return $holder === null
            ? null
            : "The invoice series {$series} belongs to the company of {$holder}, which has it or has sold under it."
                . ' Two companies cannot share one: their invoices would be numbered in one sequence.';
    }

    /** @return array<string, string|null> the columns the operator gave, an empty value clearing an optional one */
    private function givenValues(): array
    {
        $values = [];

        foreach (self::TEXT_OPTIONS as $name => $rule) {
            $value = $this->option($name);

            if ($value !== null) {
                $values[$rule['column']] = trim((string) $value) === '' ? null : trim((string) $value);
            }
        }

        return $values;
    }
}
