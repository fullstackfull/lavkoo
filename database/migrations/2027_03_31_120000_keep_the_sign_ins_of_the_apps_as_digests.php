<?php

use App\Services\Identity\SignInOfAnApp;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The day the sign-in of a seller, of an employee of a shop and of a rider was last used, and their tokens as digests. Nobody is signed out: the token
 * a phone holds is still good, and its days without use are counted from today. The way down takes the day away and leaves the digests, because the
 * tokens themselves are not kept anywhere: the code from before would ask these people to sign in again.
 *
 * A rider who had never signed in held the token the column gives by itself, which is one and the same for all of them. Nobody signed in with it: it goes,
 * and the column gives nothing by itself.
 */
return new class extends Migration {
    private const TABLES = ['sellers', 'seller_staff', self::RIDERS];

    private const RIDERS = 'delivery_men';

    public function up(): void
    {
        if (Schema::hasColumn(self::RIDERS, 'auth_token')) {
            $this->takeAwayWhatIsNobodysOwn();
        }

        foreach (self::TABLES as $table) {
            if (!Schema::hasColumn($table, 'auth_token')) {
                continue;
            }
            if (!Schema::hasColumn($table, SignInOfAnApp::USED_AT)) {
                Schema::table($table, static function (Blueprint $blueprint): void {
                    $blueprint->timestamp(SignInOfAnApp::USED_AT)->nullable();
                });
            }

            DB::table($table)->whereNotNull('auth_token')->where('auth_token', '!=', '')->select(['id', 'auth_token'])
                ->chunkById(500, static fn (Collection $people) => $people->each(static fn (object $person) => self::keepTheDigest($table, $person)));
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, SignInOfAnApp::USED_AT)) {
                Schema::table($table, static function (Blueprint $blueprint): void {
                    $blueprint->dropColumn(SignInOfAnApp::USED_AT);
                });
            }
        }
    }

    private function takeAwayWhatIsNobodysOwn(): void
    {
        $given = collect(Schema::getColumns(self::RIDERS))->firstWhere('name', 'auth_token')['default'];
        $shared = DB::table(self::RIDERS)->where('auth_token', '!=', '')->groupBy('auth_token')->havingRaw('count(*) > 1')->pluck('auth_token')->all();
        $nobodys = array_filter([trim((string) $given, "'"), ...$shared]);

        $nobodys === [] ?: DB::table(self::RIDERS)->whereIn('auth_token', $nobodys)->update(['auth_token' => '']);

        if (!in_array(trim((string) $given, "'"), ['', 'NULL'], true)) {
            Schema::table(self::RIDERS, static function (Blueprint $blueprint): void {
                $blueprint->string('auth_token')->default('')->change();
            });
        }
    }

    private static function keepTheDigest(string $table, object $person): void
    {
        if (SignInOfAnApp::isADigest($person->auth_token)) {
            return;
        }

        DB::table($table)->where(['id' => $person->id, 'auth_token' => $person->auth_token])
            ->update(['auth_token' => SignInOfAnApp::digestOf($person->auth_token), SignInOfAnApp::USED_AT => now()]);
    }
};
