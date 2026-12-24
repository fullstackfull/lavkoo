<?php

namespace App\Services\Notification;

use App\Models\EmailTemplate;
use App\Services\Notification\Contracts\HoldsAMarketsOwnRow;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Schema;

/**
 * The template one market writes an e-mail from (I1-03).
 *
 * `email_templates` holds one row per `(user_type, template_name)` for the whole installation -- subject, body, button, footer and
 * copyright notice -- and nothing on it named a market, so an e-mail about a Kuwaiti order was written from the platform's template. That
 * is not a translation question. {@see MarketNotificationText} closed the same gap for the PUSH text of the same requirement and this is
 * its e-mail half, deliberately built in its shape so an operator learns one mechanism and not two:
 *
 *  - the same switch, `gcc.notifications.market_templates`, because "a market may have wording of its own" is one decision;
 *  - the same column name, `storefront_country`, nullable, where NULL is the platform's row;
 *  - the same reading of the DEFAULT market: its template IS the platform row, so Saudi wording cannot be moved by writing an SA row;
 *  - the same lowest-id rule, because neither table has a unique key and an installation may hold two rows for one name.
 *
 * **Where it differs, and why.** The push resolver returns a STRING and can fall back field by field -- the market's row in the
 * recipient's language, then the GLOBAL row in that language, then the market's own untranslated words. A template is not one string: it
 * is five translated fields, a design name, images, a button, and the three status flags that decide which blocks render. Falling back
 * field by field would post an e-mail assembled out of two markets' templates -- Kuwait's body under the platform's footer, or a button
 * whose words and whose link came from different rows -- which is harder to approve and harder to read than either template alone. So the
 * unit here is the ROW: a market that has written a template is written from it, with its own translations and today's own fallback to its
 * own untranslated fields, and a market that has not written one is written from the platform's exactly as today.
 *
 * **A market may switch its own template off**, and that is NOT read as "send nothing": `status` on this table governs whether the admin
 * screen offers the template, and the senders do not check it today. An override row with `status` 0 is therefore treated as not written
 * at all, so the platform's template is used -- the same message the market would have had before it wrote one. Refusing to send an e-mail
 * a customer is waiting for (an order confirmation, a password reset) is not something a template screen should be able to do.
 *
 * Off unless the switch is on AND the migration has run. With either missing this answers null and its one caller reads the row it has
 * always read.
 */
#[Singleton]
final class MarketEmailTemplate implements HoldsAMarketsOwnRow
{
    public const COLUMN = 'storefront_country';

    private const TABLE = 'email_templates';

    /** How long a "no" is remembered, so a worker started before the migration notices it without a restart. A "yes" lasts for the process. */
    private const NEGATIVE_ANSWER_SECONDS = 30;

    /** @var array{value: bool, at: int}|null */
    private ?array $columnAnswer = null;

    /** The same question asked once for good, for the narrowing below: see {@see columnExists()} for why the two differ. */
    private ?bool $columnEverSeen = null;

    /** Whether a market may have a template of its own at all: the switch is on and the migration has run. */
    public function isEnabled(): bool
    {
        return (bool) config('gcc.notifications.market_templates', false) && $this->columnReady();
    }

    /**
     * The template this market writes from, or null when nothing here applies and the caller should read the row it always has.
     *
     * The relation is loaded exactly as the caller loads it, so a market's own template is translated by the same code path as the
     * platform's and a field with no translation row falls back to the row's own text.
     */
    public function of(string $templateName, string $userType, ?string $country = null): ?EmailTemplate
    {
        if (!$this->isEnabled()) {
            return null;
        }

        $market = $this->marketInForce(country: $country);

        if ($market === null) {
            return null;
        }

        // `->with('translationCurrentLanguage')` is NOT written here: the model's own `$with` already loads it, and a second `with` would
        // look like the thing that makes a market's translations arrive when it is not.
        $override = EmailTemplate::query()
            ->where('template_name', $templateName)
            ->where('user_type', $userType)
            ->where(self::COLUMN, $market)
            ->orderBy('id')
            ->first();

        return $override !== null && (int) $override->getAttribute('status') === 1 ? $override : null;
    }

    /**
     * The filter that narrows a read to the PLATFORM's own template, which is the row the admin screen edits, the row its housekeeping
     * counts and the row every send falls back to.
     *
     * It is NOT a nicety. `email_templates` has no unique key and the readers ask `where(user_type, template_name)->first()` with no
     * order, so the moment one market writes a template of its own the platform's readers could be handed it instead -- an operator
     * editing what they believe is the platform's wording and changing Kuwait's, a status toggle switching off the wrong row, and a send
     * writing from an override WHILE THE SWITCH IS OFF. The filter is empty until the column exists, so on an installation that has not
     * run the migration every one of those reads is byte for byte the query it is today.
     *
     * Read off the schema and not off the switch: a market's row can only have been written while the switch was on, but it does not
     * disappear when the switch goes off, and the platform's readers must find the platform's row either way.
     *
     * @return array<string, null> empty while the column is absent
     */
    /**
     * Whether the column is there, asked AT MOST ONCE in this process whatever the answer.
     *
     * {@see columnReady()} forgets a "no" after thirty seconds, because a worker started before the migration must notice that a market
     * may now have wording of its own. The narrowing below needs the opposite: a stale "no" there costs nothing, because a host that has
     * only just run the migration holds no override yet -- the column and the first override cannot arrive in the same instant -- and a
     * host that never runs it can never hold one. So this answer is kept for the life of the process, and the platform's readers pay two
     * statements once rather than two every thirty seconds forever on an installation that has not migrated.
     */
    private function columnExists(): bool
    {
        return $this->columnEverSeen ??= $this->columnReady();
    }

    public function thePlatformsOwnRow(): array
    {
        return $this->columnExists() ? [self::COLUMN => null] : [];
    }

    /**
     * The market a template is read for, or null when there is no market to read for: storefronts off, nothing bound, or the DEFAULT
     * market, whose template is the platform row.
     */
    private function marketInForce(?string $country): ?string
    {
        $resolver = StorefrontResolver::fromConfig();

        if (!$resolver->isEnabled()) {
            return null;
        }

        $code = strtoupper(trim((string) ($country ?? StorefrontContext::current()->storefront)));

        return preg_match('/^[A-Z]{2}$/', $code) === 1 && $code !== strtoupper($resolver->defaultCountry()) ? $code : null;
    }

    private function columnReady(): bool
    {
        $answer = $this->columnAnswer;
        if ($answer !== null && ($answer['value'] || time() - $answer['at'] < self::NEGATIVE_ANSWER_SECONDS)) {
            return $answer['value'];
        }

        $ready = Schema::hasColumn(self::TABLE, self::COLUMN);
        $this->columnAnswer = ['value' => $ready, 'at' => time()];

        return $ready;
    }

    /** Forgets what was learnt about the column, for a test that adds or drops it. */
    public function forgetTheSchema(): void
    {
        $this->columnAnswer = null;
        $this->columnEverSeen = null;
    }
}
