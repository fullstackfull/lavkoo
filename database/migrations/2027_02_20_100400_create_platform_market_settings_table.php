<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One market's own OPERATIONAL settings, as a change log (GCC-20 level 2, L2-5).
 *
 * **Append-only, and that is what makes the audit honest.** A row is written for every change and the newest row of a (market, setting) pair is the
 * current value, so a reader can see what a setting WAS and what it BECAME without the audit trail having to carry either. The trail's `context` has
 * always held identifiers and never a value the request carried, and a support telephone and a note template are values the request carried; the row's
 * id goes in the line and the values stay here. It is the same call `platform_market_notes` settled, for the same reason.
 *
 * **It is a NEW record and not a view of `business_settings`.** Measured on this installation: every per-market setting store that exists --
 * `storefront_brand_`, `storefront_lifecycle_`, `storefront_legal_review_`, `storefront_tax_approval_` -- is written by a CONSOLE COMMAND rather than
 * by the panel, and `PlatformMarketConfiguration` reports `customer_service` as not kept per market at all. So the three settings the candidate row
 * names (the delivery window, the support telephone, the order-note template) are not per-market settings anywhere yet: this table is where they
 * become ones. What it must NOT become is a second home for a setting another owner already has, which `PlatformMarketOperationalSettings` holds by
 * naming its whole scope in one list and refusing every key outside it.
 *
 * **Nothing on the storefront reads it.** A Saudi shopper sees exactly what they saw before this table existed. Wiring a market's shop front to these
 * values is a separate change behind a switch that ships off, and is not in this slice.
 */
return new class extends Migration {
    private const TABLE = 'platform_market_settings';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();

            $market = $table->char('storefront_country', 2);
            $setting = $table->string('setting', 64);
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $market->charset('ascii')->collation('ascii_bin');
                $setting->charset('ascii')->collation('ascii_bin');
            }

            // Null is a setting an operator cleared, which is a different thing from one nobody has ever set: the first has a row and the second
            // has none, and the API answers them differently.
            $table->text('value')->nullable();

            $table->unsignedBigInteger('changed_by');
            $table->timestamp('changed_at');
            $table->timestamps();

            $table->index(['storefront_country', 'setting', 'id'], 'platform_market_settings_current_index');
        });
    }

    /** The table and its rows go: nothing outside this API reads a value of it, so nothing is left half-configured. */
    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
