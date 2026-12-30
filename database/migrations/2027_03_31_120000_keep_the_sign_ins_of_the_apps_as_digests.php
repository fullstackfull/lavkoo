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
 * and {@see \App\Models\DeliveryMan} no longer takes it.
 */
return new class extends Migration {
    /** Each table is written by its name, so that whoever reads this sees which rows it touches. */
    public function up(): void
    {
        if (Schema::hasColumn('delivery_men', 'auth_token')) {
            $this->takeAwayWhatIsNobodysOwn();
            Schema::hasColumn('delivery_men', SignInOfAnApp::USED_AT) || Schema::table('delivery_men', static fn (Blueprint $table) => $table->timestamp('auth_token_used_at')->nullable());
            DB::table('delivery_men')->where('auth_token', '!=', '')->select(['id', 'auth_token'])->chunkById(500, static fn (Collection $people) => $people
                ->reject(self::isKept(...))->each(static fn (object $one) => DB::table('delivery_men')->where((array) $one)->update(self::digestOf($one))));
        }

        if (Schema::hasColumn('sellers', 'auth_token')) {
            Schema::hasColumn('sellers', SignInOfAnApp::USED_AT) || Schema::table('sellers', static fn (Blueprint $table) => $table->timestamp('auth_token_used_at')->nullable());
            DB::table('sellers')->where('auth_token', '!=', '')->select(['id', 'auth_token'])->chunkById(500, static fn (Collection $people) => $people
                ->reject(self::isKept(...))->each(static fn (object $one) => DB::table('sellers')->where((array) $one)->update(self::digestOf($one))));
        }

        if (Schema::hasColumn('seller_staff', 'auth_token')) {
            Schema::hasColumn('seller_staff', SignInOfAnApp::USED_AT) || Schema::table('seller_staff', static fn (Blueprint $table) => $table->timestamp('auth_token_used_at')->nullable());
            DB::table('seller_staff')->where('auth_token', '!=', '')->select(['id', 'auth_token'])->chunkById(500, static fn (Collection $people) => $people
                ->reject(self::isKept(...))->each(static fn (object $one) => DB::table('seller_staff')->where((array) $one)->update(self::digestOf($one))));
        }
    }

    public function down(): void
    {
        !Schema::hasColumn('delivery_men', SignInOfAnApp::USED_AT) || Schema::table('delivery_men', static fn (Blueprint $table) => $table->dropColumn('auth_token_used_at'));
        !Schema::hasColumn('sellers', SignInOfAnApp::USED_AT) || Schema::table('sellers', static fn (Blueprint $table) => $table->dropColumn('auth_token_used_at'));
        !Schema::hasColumn('seller_staff', SignInOfAnApp::USED_AT) || Schema::table('seller_staff', static fn (Blueprint $table) => $table->dropColumn('auth_token_used_at'));
    }

    private function takeAwayWhatIsNobodysOwn(): void
    {
        $given = collect(Schema::getColumns('delivery_men'))->firstWhere('name', 'auth_token')['default'];
        $shared = DB::table('delivery_men')->where('auth_token', '!=', '')->groupBy('auth_token')->havingRaw('count(*) > 1')->pluck('auth_token')->all();
        $nobodys = array_filter([trim((string) $given, "'"), ...$shared]);

        $nobodys === [] ?: DB::table('delivery_men')->whereIn('auth_token', $nobodys)->update(['auth_token' => '']);
    }

    private static function isKept(object $one): bool
    {
        return SignInOfAnApp::isADigest($one->auth_token);
    }

    /** @return array<string, mixed> */
    private static function digestOf(object $one): array
    {
        return ['auth_token' => SignInOfAnApp::digestOf($one->auth_token), SignInOfAnApp::USED_AT => now()];
    }
};
