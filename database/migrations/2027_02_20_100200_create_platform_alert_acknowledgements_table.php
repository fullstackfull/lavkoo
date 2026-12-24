<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A platform operator may record that they have SEEN one of a market's alerts (GCC-20 level 2, L2-3).
 *
 * **It silences nothing.** The alerts of this platform are derived when asked, from the legal gate, the stock of live products, the orders that
 * stayed pending and the operational health signals; a row here changes none of those figures and takes no alert off the list. The alert keeps its
 * severity and its place, and gains the name of whoever said they had seen it and when. Deciding that an alert does not matter is a different power
 * and a higher class of one, and nothing of this table can be read as that decision.
 *
 * **The row names the CONDITION, not the alert's id.** An alert's id is `substr(sha1("{code}|{market}"), 0, 16)` -- a stable presentation key that is
 * derived from these two columns and could be computed differently tomorrow. The thing an operator acknowledged is "the pending-order backlog of
 * Kuwait", which is these two columns, so those are what is stored and the id is never written down.
 *
 * **It is append-only and takes no unique index.** Each acknowledgement is its own row, and the list shows the latest one for a condition. That is
 * deliberately NOT the one-open-row rule of `platform_stock_reviews`: an ask is a request made OF A SELLER, and asking twice pesters somebody, so it
 * is refused while one stands; an acknowledgement is a note to one's own team, and a second operator saying they have seen the same thing a day later
 * is a fact worth keeping rather than a duplicate worth refusing. It also means a condition that clears and is raised again can be acknowledged
 * again, without this table having to know that alerts have episodes, which it cannot know because nothing stores their history.
 */
return new class extends Migration {
    private const TABLE = 'platform_alert_acknowledgements';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();

            // The alert's own code -- `legal_not_ready`, `stock_zero`, `orders_pending` or a health signal's -- as PlatformAlertService raises it.
            $code = $table->string('alert_code', 64);

            $market = $table->char('storefront_country', 2);
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $code->charset('ascii')->collation('ascii_bin');
                $market->charset('ascii')->collation('ascii_bin');
            }

            $table->unsignedBigInteger('acknowledged_by');
            $table->timestamp('acknowledged_at');

            // What the operator wrote, if anything. It is shown to the next operator, and nothing acts on it.
            $table->text('note')->nullable();

            $table->timestamps();

            $table->index(['storefront_country', 'alert_code', 'id'], 'platform_alert_ack_condition_index');
        });
    }

    /** The table and its rows go: no figure anywhere is derived from it, and every alert it names is derived afresh from the platform's own state. */
    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
