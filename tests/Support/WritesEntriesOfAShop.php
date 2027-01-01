<?php

namespace Tests\Support;

use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Cash and earnings of riders, gifts in a wallet and points, as the shop writes them. The countries and what they sell in are made up here. */
trait WritesEntriesOfAShop
{
    /** @param array<string, string> $sellsIn the code of a currency by country; the first is the country the shop runs in */
    protected function marketsSellIn(array $sellsIn): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.currency.enabled' => true, 'gcc.storefronts.default_country' => array_key_first($sellsIn)]);
        foreach ($sellsIn as $country => $code) {
            config(["gcc.storefronts.countries.{$country}.active" => true, "gcc.storefronts.countries.{$country}.currency" => $code]);
        }
        Schema::dropIfExists('currencies');
        Schema::create('currencies', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('symbol')->nullable();
            $table->string('code');
            $table->decimal('exchange_rate', 20, 8)->default(1);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        foreach (array_values(array_unique($sellsIn)) as $place => $code) {
            DB::table('currencies')->insert(['id' => $place + 1, 'code' => $code, 'name' => $code, 'symbol' => $code]);
        }
        if (!Schema::hasTable('business_settings')) {
            Schema::create('business_settings', static function (Blueprint $table): void {
                $table->id();
                $table->string('type');
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }
        DB::table('business_settings')->whereIn('type', ['currency_model', 'system_default_currency'])->delete();
        DB::table('business_settings')->insert([['type' => 'currency_model', 'value' => 'single_currency'], ['type' => 'system_default_currency', 'value' => '1']]);
        cache()->flush();
        $this->app->forgetInstance(StorefrontCurrency::class);
    }

    /** @param array<string, mixed> $as */
    protected function byARider(int $id, string $type, string $amount, array $as = [], ?int $shopOfTheRider = null): void
    {
        DB::table('delivery_men')->insertOrIgnore(['id' => 4, 'seller_id' => $shopOfTheRider, 'f_name' => 'Rider']);
        DB::table('delivery_man_transactions')->insert($as + [
            'id' => $id, 'delivery_man_id' => 4, 'user_id' => 1, 'user_type' => 'admin', 'transaction_type' => $type, 'credit' => $amount, 'debit' => 0, 'currency_code' => 'SAR', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function paidToARider(int $id, string $amount, int $approved = 1): void
    {
        DB::table('withdraw_requests')->insert(['id' => $id, 'delivery_man_id' => 4, 'amount' => $amount, 'currency_code' => 'SAR', 'approved' => $approved, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @param array<string, mixed> $as */
    protected function inAWallet(int $id, array $as): void
    {
        DB::table('wallet_transactions')->insert($as + [
            'id' => $id, 'user_id' => 5, 'credit' => 0, 'debit' => 0, 'admin_bonus' => 0, 'transaction_type' => 'add_fund', 'currency_code' => 'SAR', 'storefront_country' => 'SA', 'legal_entity_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $as */
    protected function points(int $id, int $earned = 0, int $takenBack = 0, array $as = []): void
    {
        DB::table('loyalty_point_transactions')->insert($as + [
            'id' => $id, 'user_id' => 5, 'credit' => $earned, 'debit' => $takenBack, 'transaction_type' => $earned > 0 ? 'order_place' : 'refund_order', 'storefront_country' => 'SA', 'legal_entity_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
