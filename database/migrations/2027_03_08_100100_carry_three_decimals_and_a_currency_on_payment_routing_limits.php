<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The two limits of a payment routing rule hold a third decimal, and say the currency they are typed in (d:614).
 *
 * The dinars and the Omani rial have three decimals: a limit of 10.005 is 10.005 and not the 10.01 a two-place column rounds it to. And the six
 * shops do not sell in one currency, so a limit is only a limit beside an order of its own currency.
 *
 * NO STORED LIMIT CHANGES VALUE: 100.00 becomes 100.000, and the columns lose no digit before the point. `currency_code` arrives NULL on every
 * rule already written and nothing is filled in here: such a rule is read as `App\Services\Marketplace\RoutingLimitCurrency` reads one typed
 * today, in the currency of the shop it names and in the platform's own where it names none.
 *
 * Guarded as the two migrations before it are, because whether the installed SQL dump already carries the table cannot be read from here.
 */
return new class extends Migration
{
    private const CURRENCY = 'currency_code';

    public function up(): void
    {
        if (!Schema::hasTable('payment_routing_rules')) {
            return;
        }

        $this->setLimitsTo(digits: 24, decimals: 3);

        if (!Schema::hasColumn('payment_routing_rules', self::CURRENCY)) {
            Schema::table('payment_routing_rules', function (Blueprint $table): void {
                $currency = $table->string(self::CURRENCY, 8)->nullable()->after('max_amount');

                // Compared and never read as text, like the table's other codes.
                if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                    $currency->charset('ascii')->collation('ascii_bin');
                }
            });
        }
    }

    /**
     * Refused while a rule holds what the older columns cannot: a third decimal would be rounded away, and a limit whose currency is forgotten
     * would be read in another.
     */
    public function down(): void
    {
        if (!Schema::hasTable('payment_routing_rules')) {
            return;
        }

        $namesItsCurrency = Schema::hasColumn('payment_routing_rules', self::CURRENCY);
        $holdsMore = DB::table('payment_routing_rules')
            ->whereRaw('min_amount <> ROUND(min_amount, 2)')
            ->orWhereRaw('max_amount <> ROUND(max_amount, 2)')
            ->when($namesItsCurrency, static fn ($rules) => $rules->orWhereNotNull(self::CURRENCY))
            ->exists();

        if ($holdsMore) {
            throw new RuntimeException('A payment routing rule holds a third decimal or names its currency. Rolling this migration back would lose it.');
        }

        if ($namesItsCurrency) {
            Schema::table('payment_routing_rules', fn (Blueprint $table) => $table->dropColumn(self::CURRENCY));
        }

        $this->setLimitsTo(digits: 18, decimals: 2);
    }

    private function setLimitsTo(int $digits, int $decimals): void
    {
        Schema::table('payment_routing_rules', function (Blueprint $table) use ($digits, $decimals): void {
            $table->decimal('min_amount', $digits, $decimals)->nullable()->change();
            $table->decimal('max_amount', $digits, $decimals)->nullable()->change();
        });
    }
};
