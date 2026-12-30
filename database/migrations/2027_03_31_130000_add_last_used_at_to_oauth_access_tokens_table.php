<?php

use App\Services\Identity\OwnedTokenGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The day the sign-in of a customer's app was last used. The days without use of the ones that are there are counted from today, so nobody is signed out. */
return new class extends Migration {
    private const TABLE = 'oauth_access_tokens';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, OwnedTokenGuard::USED_AT)) {
            return;
        }

        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->timestamp(OwnedTokenGuard::USED_AT)->nullable();
        });
        DB::table(self::TABLE)->update([OwnedTokenGuard::USED_AT => now()]);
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
