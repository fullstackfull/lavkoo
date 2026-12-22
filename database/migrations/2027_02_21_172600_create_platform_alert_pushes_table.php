<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which alerts the operators' phones have been told of (L-16), so that an alert is told once and not once per run of the task that looks for them.
 *
 * **An alert has no row of its own to mark.** It is derived whenever somebody asks, from the figures of its market, and nothing stores that it stands. So
 * what has been said about it is written here: one row per CONDITION -- the alert's code and its market, which is what `platform_alert_acknowledgements`
 * names an alert by too -- holding when the phones were last told of it and when it was last seen to be over. The unique index is what lets exactly one of
 * two runs that meet be the one that tells it.
 *
 * **Nothing about a person is in it**, and no phone: a push goes to a topic, and which phones are on a topic is kept with the phones.
 */
return new class extends Migration {
    private const TABLE = 'platform_alert_pushes';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();

            $code = $table->string('alert_code', 64);
            $market = $table->char('storefront_country', 2);
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $code->charset('ascii')->collation('ascii_bin');
                $market->charset('ascii')->collation('ascii_bin');
            }

            // Null when the push service would not take it: what nobody was told of is told by the next run.
            $table->timestamp('pushed_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['storefront_country', 'alert_code'], 'platform_alert_pushes_condition_unique');
        });
    }

    /** Refused while it holds a row: without it every alert that still stands would be told to every phone again. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (DB::table(self::TABLE)->exists()) {
            throw new RuntimeException(self::TABLE . ' records alerts the operators have been told of. Rolling this migration back would have those that still stand told again.');
        }

        Schema::dropIfExists(self::TABLE);
    }
};
