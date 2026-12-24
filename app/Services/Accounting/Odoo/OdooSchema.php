<?php

namespace App\Services\Accounting\Odoo;

use App\Services\Storefront\LegalEntityRegistry;
use Illuminate\Support\Facades\Schema;

/**
 * The Odoo accounting code can be deployed before its migration has run, and until it has, its screens must say so rather than
 * fail on a missing table.
 *
 * Its own check rather than a line in `SalesChannelSchema`: the three Odoo tables are deliberately NOT required by the
 * sales-channel module, because nothing in that module needs them and a shop that never connects an accountant should not be
 * told its channels are unmigrated.
 */
final class OdooSchema
{
    /** The one migration these screens need, named so the page can tell a person exactly what to run. */
    public const MIGRATION = '2026_11_15_100000_create_odoo_accounting_tables';

    /** What a mapping and a report name instead of a company when none of ours is known. Not null, for the reason their migration gives. */
    public const NO_COMPANY = 0;

    private const TABLES = ['odoo_account_mappings', 'odoo_posting_queue', 'odoo_reconciliations'];

    public static function ready(): bool
    {
        foreach (self::TABLES as $table) {
            if (!Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a table of these says whose books its rows are of (G1-12). The columns came one migration at a time, and until a table's own has run its
     * rows are read and written exactly as they were before any row named a company.
     */
    public static function recordsTheCompany(string $table): bool
    {
        return Schema::hasColumn($table, LegalEntityRegistry::COLUMN);
    }

    /**
     * How a row of this table names the company of ours whose books it is of, as part of what identifies the row: two Odoo servers both number their
     * first company 1, so one company's mapping or report must not replace another's. Nothing until the table records it.
     *
     * @return array<string, int>
     */
    public static function companyOfARow(string $table, ?int $legalEntityId): array
    {
        return self::recordsTheCompany($table) ? [LegalEntityRegistry::COLUMN => $legalEntityId ?? self::NO_COMPANY] : [];
    }
}
