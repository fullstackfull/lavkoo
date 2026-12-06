<?php

namespace App\Services\Storefront;

use App\Models\BusinessSetting;
use Illuminate\Support\Facades\Schema;

/**
 * Which markets an operator has taken to ACTIVE, read in one query, so that opening a market no longer needs a code change (A1-18).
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
 * storefront, which the configuration serves, is untouched by this in every configuration of it.
 *
 * **Why its own query and not {@see StorefrontLifecycle}.** `StorefrontLifecycle::statusOf()` asks `isDefault()`, which builds a
 * `StorefrontResolver` -- so a resolver that asked the lifecycle would call itself for ever. This reads the rows the lifecycle writes
 * and nothing else: one `business_settings` query for every market at once rather than one per market, memoised for the life of the
 * instance, which the container keeps for the request.
 *
 * **Nothing is read while the switch is off**, which is how the platform ships: the caller checks the switch before it asks, so an
 * installation that has not opted in makes no query and gets the configuration it always got.
 */
final class MarketsAnOperatorHasOpened
{
    /** The prefix the lifecycle gives the setting of each market: {@see StorefrontLifecycle::settingName()}. */
    private const SETTING_PREFIX = 'storefront_lifecycle_';

    /** @var list<string>|null the ISO codes, read once */
    private ?array $codes = null;

    /** Whether an operator has taken this market to active. */
    public function has(string $country): bool
    {
        return in_array(strtoupper(trim($country)), $this->codes(), true);
    }

    /**
     * The ISO codes of the markets whose stored lifecycle state is ACTIVE.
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

            if (is_array($record) && ($record['state'] ?? null) === StorefrontLifecycle::ACTIVE) {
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
