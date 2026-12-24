<?php

namespace App\Services\Storefront;

use App\Models\BusinessSetting;
use Illuminate\Support\Facades\Schema;

/**
 * Which markets an operator has opened, read in one query, so that opening a market no longer needs a code change (A1-18).
 *
 * The lifecycle ({@see StorefrontLifecycle}) has always decided whether a market SELLS. It never decided whether a market is
 * REACHABLE: `StorefrontResolver::isActive()` read the literal `active` key of `config/gcc.php` and nothing else, and no command,
 * screen or setting writes that key. So closing a market was an operator's to do and opening one was a developer's -- an edit to a
 * configuration file and a deploy -- which is exactly half of the criterion "an operator opens or closes one market without editing
 * code and without touching the others".
 *
 * **It can only ADD reachability, never take it away.** A market the configuration already serves stays reachable whatever its
 * lifecycle record says, because taking reachability away here would change what a PAUSED market does today: a pause in browse-only
 * mode means the market is shown and cannot sell, and that is the lifecycle's own job, already built and proven. So the Saudi
 * storefront, which the configuration serves, is untouched by this in every configuration of it. A market this reader opened is held
 * to the same answer, which is why a pause is one of {@see self::STATES_AN_OPERATOR_HAS_OPENED}: a stop decides whether a market
 * SELLS, here as everywhere else, and never whether it is there.
 *
 * **Why its own query and not {@see StorefrontLifecycle}.** `StorefrontLifecycle::statusOf()` asks `isDefault()`, which builds a
 * `StorefrontResolver` -- so a resolver that asked the lifecycle would call itself for ever. This reads the rows the lifecycle writes
 * and nothing else: one `business_settings` query for every market at once rather than one per market, memoised for the life of the
 * instance, which the container keeps for one request or one queued job, and forgotten by the lifecycle when it changes a record.
 *
 * **Nothing is read while the switch is off**, which is how the platform ships: the caller checks the switch before it asks, so an
 * installation that has not opted in makes no query and gets the configuration it always got.
 */
final class MarketsAnOperatorHasOpened
{
    /** The prefix the lifecycle gives the setting of each market: {@see StorefrontLifecycle::settingName()}. */
    private const SETTING_PREFIX = 'storefront_lifecycle_';

    /**
     * The states of a market an operator HAS opened. `PAUSED` is one of them, and reading only `ACTIVE` here was a defect.
     *
     * A pause is reached from active and from nowhere else ({@see StorefrontLifecycle::pause()}), so a paused market is one an
     * operator opened and has since stopped -- in one of three modes, two of which SHOW it. Counting active alone made the same pause
     * mean two different things: a configured market paused in browse-only stays reachable and stops selling, while a market this
     * reader had opened vanished instead, with no stop page and with the operator's own message to its customers never shown. The
     * apps are told of the pause for every configured market ({@see StorefrontLifecycle::apiPause()}), so they would have gone on
     * drawing a stop for a market the website had stopped serving at all.
     *
     * `DRAFT` and `READY` are not here: neither was ever activated, and a market nobody has opened is not one a pause reopens.
     */
    private const STATES_AN_OPERATOR_HAS_OPENED = [StorefrontLifecycle::ACTIVE, StorefrontLifecycle::PAUSED];

    /** @var list<string>|null the ISO codes, read once */
    private ?array $codes = null;

    /** Whether an operator has opened this market -- taken it to active, whether or not it is stopped now. */
    public function has(string $country): bool
    {
        return in_array(strtoupper(trim($country)), $this->codes(), true);
    }

    /**
     * The ISO codes of the markets an operator has opened: those whose stored lifecycle state is active or paused.
     *
     * Empty, and without a query, on a platform whose `business_settings` table is not there yet -- an install, or a test that has not
     * built it -- for the reason the lifecycle gives for the same guard: a market is never opened by a missing table, and a resolver
     * must not fail because one is.
     *
     * @return list<string>
     */
    public function codes(): array
    {
        if ($this->codes !== null) {
            return $this->codes;
        }

        if (!Schema::hasTable('business_settings')) {
            return $this->codes = [];
        }

        $opened = [];

        foreach (BusinessSetting::query()->where('type', 'like', self::SETTING_PREFIX . '%')->pluck('value', 'type') as $type => $value) {
            $record = json_decode((string) $value, true);

            if (is_array($record) && in_array($record['state'] ?? null, self::STATES_AN_OPERATOR_HAS_OPENED, true)) {
                $opened[] = strtoupper(substr((string) $type, strlen(self::SETTING_PREFIX)));
            }
        }

        return $this->codes = $opened;
    }

    /** Forgets what it read, for a caller that has just changed a record and has to see the change. */
    public function forget(): void
    {
        $this->codes = null;
    }
}
