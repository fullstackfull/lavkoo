<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A market's own e-mail template (I1-03).
 *
 * `notification_messages` gained this column for the PUSH half of the same requirement (`2027_01_10_100000`). The e-mail half was left
 * open, and it is the larger one: `email_templates` holds one row per `(user_type, template_name)` for the whole installation -- the
 * subject line, the body, the button, the footer and the copyright notice -- so an e-mail about a Kuwaiti order was written from the
 * platform's template, signed off with the platform's footer, however many locales had been translated. A locale is not a market: the
 * delivery promise, the returns window and the legal footer of a Gulf company differ by country, not by language.
 *
 * The column is the override's key, exactly as on `notification_messages`. A row whose `storefront_country` is NULL is the platform's
 * template, which is every row an installation holds today and what the default market keeps reading; a row naming a country is that
 * market's own template for the same `(user_type, template_name)`.
 *
 * **There is deliberately NO unique key on (user_type, template_name, storefront_country).** `EmailTemplateService` creates a row the
 * first time its admin screen is opened and nothing stops two from existing, so a unique key could refuse to run on an installation that
 * already holds two. {@see App\Services\Notification\MarketEmailTemplate} reads the LOWEST id for a market instead, which is deterministic
 * on every engine rather than whichever row the planner returned first.
 *
 * Additive and nullable: nothing writes the column until `gcc.notifications.market_templates` is on, and with it off the reader does not
 * look at the column at all.
 */
return new class extends Migration
{
    private const TABLE = 'email_templates';

    private const COLUMN = 'storefront_country';

    private const INDEX = 'email_templates_market_type_name_idx';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->string(self::COLUMN, 2)->nullable()->after('user_type');
            $table->index([self::COLUMN, 'user_type', 'template_name'], self::INDEX);
        });
    }

    /**
     * Dropping the column would forget which market each override belonged to and leave its template looking like a second platform
     * template, so it is refused while any row names a market.
     */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        if (DB::table(self::TABLE)->whereNotNull(self::COLUMN)->exists()) {
            throw new RuntimeException(
                'email_templates holds a market override: remove the overrides before taking this column away, or two templates for one'
                . ' name become two platform templates.',
            );
        }

        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropIndex(self::INDEX);
            $table->dropColumn(self::COLUMN);
        });
    }
};
