<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Puts the consent rule in force ({@see \App\Services\Privacy\ConsentRules}): a person is asked before the shop measures them, advertises to them or writes
 * to them with offers. The row names no country, and a country nobody chose for is asked first; the owner chooses another answer in the panel where the
 * country leaves the choice open. A rule that is stored already is left as it is.
 */
return new class extends Migration {
    private const TABLE = 'business_settings';

    private const RULE = 'consent_rule_by_country';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || DB::table(self::TABLE)->where('type', self::RULE)->exists()) {
            return;
        }

        DB::table(self::TABLE)->insert(['type' => self::RULE, 'value' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $this->forgetWhatWasRead();
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        DB::table(self::TABLE)->where('type', self::RULE)->delete();
        $this->forgetWhatWasRead();
    }

    private function forgetWhatWasRead(): void
    {
        Cache::forget(CACHE_BUSINESS_SETTINGS_TABLE);
    }
};
