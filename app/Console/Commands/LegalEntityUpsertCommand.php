<?php

namespace App\Console\Commands;

use App\Models\LegalEntity;
use App\Services\Storefront\InvoiceNumberAllocator;
use App\Services\Storefront\SellingCompanyWriter;
use DateTimeImmutable;
use Illuminate\Console\Command;
use InvalidArgumentException;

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

    public function handle(SellingCompanyWriter $companies, InvoiceNumberAllocator $invoices): int
    {
        $country = strtoupper(trim((string) $this->argument('country')));
        $error = $this->refusal(companies: $companies, country: $country);

        if ($error !== null) {
            $this->error($error);

            return self::FAILURE;
        }

        $values = $this->givenValues();
        $isRegistered = LegalEntity::query()->where('country', $country)->exists();

        if (!$isRegistered && !isset($values['legal_name'])) {
            $this->error("{$country} has no company yet: --legal-name is required.");

            return self::FAILURE;
        }

        try {
            $entity = $companies->write(
                country: $country,
                values: $values,
                isActive: $this->option('activate') || $this->option('deactivate') ? (bool) $this->option('activate') : null,
            );
        } catch (InvalidArgumentException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        $this->line(sprintf('%s %s: %s (%s).', $isRegistered ? 'Updated' : 'Registered', $country, $entity->legal_name, $entity->status ? 'active' : 'inactive'));
        if ($entity->invoices_numbered_from !== null) {
            $this->line(sprintf(
                'Orders placed from %s take an invoice number of its own series, the first of which reads %s.',
                $entity->invoices_numbered_from->toDateString(),
                $invoices->firstNumberOf($entity),
            ));
        }

        return self::SUCCESS;
    }

    private function refusal(SellingCompanyWriter $companies, string $country): ?string
    {
        return $companies->refusalToRegisterIn(country: $country)
            ?? ((bool) $this->option('activate') && (bool) $this->option('deactivate') ? '--activate and --deactivate cannot be given together.' : null)
            ?? $this->invalidOption()
            ?? $companies->seriesOfAnotherCompany(country: $country, series: trim((string) $this->option('invoice-series')));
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
