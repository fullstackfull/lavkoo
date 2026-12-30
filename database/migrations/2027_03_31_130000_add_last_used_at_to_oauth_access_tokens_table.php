<?php

use App\Services\Identity\OwnedTokenGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The day the sign-in of a customer's app was last used. The days without use of the ones that are there are counted from today, so nobody is signed out. Started again, it goes on where it stopped. */
return new class extends Migration {
    private const TABLE = 'oauth_access_tokens';

    private const AT_ONCE = 1000;

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (!Schema::hasColumn(self::TABLE, OwnedTokenGuard::USED_AT)) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->timestamp(OwnedTokenGuard::USED_AT)->nullable();
            });
        }

        $today = now();
        do {
            $without = DB::table(self::TABLE)->whereNull(OwnedTokenGuard::USED_AT)->limit(self::AT_ONCE)->pluck('id');
            DB::table(self::TABLE)->whereIn('id', $without)->update([OwnedTokenGuard::USED_AT => $today]);
        } while ($without->isNotEmpty());
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && Schema::hasColumn(self::TABLE, OwnedTokenGuard::USED_AT)) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->dropColumn(OwnedTokenGuard::USED_AT);
            });
        }
    }
};
