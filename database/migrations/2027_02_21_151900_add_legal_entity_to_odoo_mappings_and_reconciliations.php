<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whose books an Odoo mapping is of, and whose report an Odoo reconciliation is (G1-12).
 *
 * Both tables carried `odoo_company_id` and nothing that said which of the platform's OWN selling companies that is. It is a number Odoo gives out,
 * and every Odoo server numbers its first company 1, so once two companies keep their books on two servers one company's approved mapping answers for
 * the other's costs, one company's report replaces the other's, and neither row can be shown to the people of one country alone.
 *
 * **0 is "no company of ours is known", and the column is NOT nullable**, for the reason the tables' own migration gives for its other "any" values:
 * the company is part of both unique keys here, and a unique key does not constrain NULL on any engine this runs on. `legal_entities` numbers its rows
 * from 1. A row at 0 is the platform-wide connection's, which is every row of an installation with one company.
 *
 * **A mapping that exists is filled only where it is certain whose it is**: exactly one connection holds that Odoo company number, that connection
 * names a company, and the row is not older than the connection -- an older one was written through some other connection. Anything else stays at 0,
 * where only an employee nobody restricts sees it. A guess here would put one company's chart of accounts to work in another's books.
 *
 * **A report that exists stays at 0, whatever connection it was built over.** It adds up the costs of everybody, because reports were built over the
 * whole ledger until there was a company to build them for. Building the period again gives the company a row of its own figures.
 */
return new class extends Migration {
    private const COMPANY = 'legal_entity_id';

    private const NO_COMPANY = 0;

    private const MAPPINGS = 'odoo_account_mappings';

    private const RECONCILIATIONS = 'odoo_reconciliations';

    /** @var array<string, array{old: string, new: string, columns: list<string>}> each table's key as it was, and the name it has with the company in it */
    private const KEYS = [
        self::MAPPINGS => [
            'old' => 'oam_fact_unique',
            'new' => 'oam_company_fact_unique',
            'columns' => ['seller_id', 'odoo_company_id', 'fact_kind', 'fact_code', 'sales_channel', 'currency'],
        ],
        self::RECONCILIATIONS => [
            'old' => 'orc_period_unique',
            'new' => 'orc_company_period_unique',
            'columns' => ['seller_id', 'odoo_company_id', 'sales_channel', 'period_start', 'period_end', 'currency', 'fact_kind'],
        ],
    ];

    public function up(): void
    {
        foreach (self::KEYS as $name => $key) {
            if (!Schema::hasTable($name)) {
                continue;
            }

            if (!Schema::hasColumn($name, self::COMPANY)) {
                Schema::table($name, static function (Blueprint $table): void {
                    // No foreign key, as nothing else in these tables has one: a mapping and a report outlive the company's row in the registry.
                    $table->unsignedBigInteger(self::COMPANY)->default(self::NO_COMPANY)->comment('0 means no company of ours is known');
                });

                if ($name === self::MAPPINGS) {
                    $this->fillTheMappings();
                }
            }

            if (!Schema::hasIndex($name, $key['new'])) {
                Schema::table($name, static fn (Blueprint $table) => $table->unique([self::COMPANY, ...$key['columns']], $key['new']));
            }

            // Only after the new one exists: a moment with neither would let one fact be mapped twice.
            if (Schema::hasIndex($name, $key['old'])) {
                Schema::table($name, static fn (Blueprint $table) => $table->dropUnique($key['old']));
            }
        }
    }

    /**
     * Rolling back forgets whose a row is, and the old keys cannot hold two companies' rows of one number. So it is refused while a row of either table
     * names a company, and both are asked before either is touched.
     */
    public function down(): void
    {
        $tables = array_filter(array_keys(self::KEYS), static fn (string $name): bool => Schema::hasTable($name) && Schema::hasColumn($name, self::COMPANY));

        foreach ($tables as $name) {
            if (DB::table($name)->where(self::COMPANY, '!=', self::NO_COMPANY)->exists()) {
                throw new RuntimeException("Rows of {$name} name the company whose books they are of. Rolling this migration back would forget which.");
            }
        }

        foreach ($tables as $name) {
            $key = self::KEYS[$name];

            if (!Schema::hasIndex($name, $key['old'])) {
                Schema::table($name, static fn (Blueprint $table) => $table->unique($key['columns'], $key['old']));
            }

            // Dropping an index that is not there is an error on every engine, and a database built by hand may have the column without it.
            if (Schema::hasIndex($name, $key['new'])) {
                Schema::table($name, static fn (Blueprint $table) => $table->dropUnique($key['new']));
            }

            Schema::table($name, static fn (Blueprint $table) => $table->dropColumn(self::COMPANY));
        }
    }

    private function fillTheMappings(): void
    {
        foreach ($this->connectionsByTheirNumber() as $number => $connections) {
            $only = count($connections) === 1 ? $connections[0] : null;

            if ($only?->legal_entity_id === null || $only->created_at === null) {
                continue;
            }

            DB::table(self::MAPPINGS)
                ->where('odoo_company_id', $number)
                ->where('created_at', '>=', $only->created_at)
                ->update([self::COMPANY => (int) $only->legal_entity_id]);
        }
    }

    /** @return array<int, list<object>> every Odoo connection, by the number of the Odoo company it posts into; one that has chosen none is left out */
    private function connectionsByTheirNumber(): array
    {
        if (!Schema::hasTable('sales_channel_accounts') || !Schema::hasColumn('sales_channel_accounts', self::COMPANY)) {
            return [];
        }

        $byNumber = [];

        foreach (DB::table('sales_channel_accounts')->where('channel', 'odoo')->get(['settings', self::COMPANY, 'created_at']) as $connection) {
            $number = (int) (json_decode((string) $connection->settings, true)['company_id'] ?? 0);

            if ($number > 0) {
                $byNumber[$number][] = $connection;
            }
        }

        return $byNumber;
    }
};
