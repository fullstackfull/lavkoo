<?php

namespace Tests\Support;

use App\Models\LegalEntity;
use Illuminate\Support\Facades\Schema;

/** The registry of companies and the table of their invoice numbers, made by the migrations that ship them, and a company that numbers its invoices. */
trait NumbersInvoicesPerCompany
{
    protected function runTheMigrationsOfInvoiceNumbers(): void
    {
        foreach ([
            '2026_11_27_100000_create_legal_entities_table',
            '2027_02_02_100000_create_legal_entity_invoice_numbers_table',
            '2027_03_22_100000_say_from_which_day_a_company_numbers_its_invoices',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
    }

    protected function dropTheTablesOfInvoiceNumbers(): void
    {
        foreach (['legal_entity_invoice_numbers', 'legal_entities'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    protected function aCompanyThatNumbersItsInvoices(string $country, string $series, ?string $from = '2020-01-01', ?string $format = null): LegalEntity
    {
        return LegalEntity::query()->create([
            'country' => $country,
            'legal_name' => "Company of {$country}",
            'invoice_series_key' => $series,
            'invoices_numbered_from' => $from,
            'invoice_number_format' => $format,
            'status' => true,
        ]);
    }
}
