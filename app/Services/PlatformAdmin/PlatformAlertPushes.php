<?php

namespace App\Services\PlatformAdmin;

use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Tells the operators' phones of the alerts that stand and that they have not been told of (L-16). It is what the clock runs.
 *
 * **Once per alert, and not once per run.** An alert is derived from the figures of its market each time somebody asks and has no row of its own, so what
 * was told is kept beside it, one row per condition (see the migration of `platform_alert_pushes`). An alert that still stands is not told again, however
 * its count or its severity moves. One that was over and is raised again is a new one, and is told -- at most once in a day, which is also as far as the
 * key goes that the push service drops a repeat by ({@see PlatformAlertPush::dedupKeyFor()}).
 *
 * **The row is taken before the push leaves**, in one statement that only one of two runs can win. A run that dies between the two has told nobody of that
 * alert, and nobody will be told twice; a push service that refuses gives the row back, and the next run tries again.
 *
 * **What a phone may not hear is not told while that phone may be on the topic.** A push reaches whoever is on its topic, so an alert whose topic holds a
 * phone the push service would not take off is held back: it is not taken, and the first run that finds the phone off tells it.
 *
 * **Nothing is remembered as told by a transport that tells nobody.** What ships speaks to no push service, so while it is the one bound this only notes
 * what would have been sent, and the day a real one is bound every alert that stands then is still to be told.
 */
final class PlatformAlertPushes
{
    private const TABLE = 'platform_alert_pushes';

    public function __construct(
        private readonly PlatformMarkets $markets,
        private readonly PlatformAlertService $alerts,
        private readonly PlatformAlertHealthFigures $health,
        private readonly PlatformAlertPush $push,
        private readonly PlatformAdminDevices $devices,
        private readonly PlatformAdminTokenService $sessions,
        private readonly PlatformAdminSettings $settings,
    ) {
    }

    /**
     * Whether what was told, and which phones are still to be moved, can be remembered. Without the first an alert would be sent again by every run, and
     * without the second to whoever could not be taken off its topic.
     */
    public function isReady(): bool
    {
        return Schema::hasTable(self::TABLE) && $this->devices->remembersWhatIsUnsettled();
    }

    public function run(): PlatformAlertPushRun
    {
        $phones = $this->devices->bringUpToDate(holderOf: $this->sessions->holderOf(...));

        $standing = $this->alertsToTell();

        if (!$this->push->reachesPhones()) {
            array_walk($standing, fn (array $alert): ?string => $this->tell(alert: $alert));

            return new PlatformAlertPushRun(standing: count($standing), told: 0, refused: 0, reachesPhones: false);
        }

        $this->markOver(standing: $standing);

        $told = $refused = 0;
        $mayBeTold = array_filter($standing, fn (array $alert): bool => !in_array($this->push->topicOf(alert: $alert), $phones->closedTopics, true));

        foreach ($mayBeTold as $alert) {
            if ($this->take(alert: $alert)) {
                $this->tellOrGiveBack(alert: $alert) ? $told++ : $refused++;
            }
        }

        return new PlatformAlertPushRun(
            standing: count($standing),
            told: $told,
            refused: $refused,
            reachesPhones: true,
            heldBack: count($standing) - count($mayBeTold),
            phonesNotMoved: $phones->notMoved,
        );
    }

    /** @return list<array<string, mixed>> the alerts of every market that stand now, of the severities the owner named */
    private function alertsToTell(): array
    {
        $severities = $this->settings->alertPushSeverities();
        $alerts = $this->alerts->forMarkets(selected: $this->markets->codes(), health: $this->health->ofEveryMarket());

        return array_values(array_filter($alerts, static fn (array $alert): bool => in_array($alert['severity'], $severities, true)));
    }

    /** @param array<string, mixed> $alert */
    private function tell(array $alert): ?string
    {
        return $this->push->notify(alert: $alert, count: (int) $alert['count']);
    }

    /**
     * A push service that cannot be reached is not the end of the run: the alert goes back to the ones nobody was told of, the failure to whoever reads
     * the platform's errors, and the alerts after it are still told.
     *
     * @param array<string, mixed> $alert
     */
    private function tellOrGiveBack(array $alert): bool
    {
        try {
            $this->tell(alert: $alert);

            return true;
        } catch (Throwable $failure) {
            $this->giveBack(alert: $alert);
            report($failure);

            return false;
        }
    }

    /**
     * Takes an alert for this run to tell: a condition nobody was ever told of, or one that was over since and was not told of today.
     *
     * @param array<string, mixed> $alert
     */
    private function take(array $alert): bool
    {
        $now = now();

        $isNew = DB::table(self::TABLE)->insertOrIgnore([
            'alert_code' => $alert['code'],
            StorefrontMarketRows::COLUMN => $alert['market'],
            'pushed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]) === 1;

        return $isNew || $this->rowOf(alert: $alert)
            ->whereNotNull('ended_at')
            ->where(static fn (Builder $told): Builder => $told->whereNull('pushed_at')->orWhere('pushed_at', '<', today()))
            ->update(['pushed_at' => $now, 'ended_at' => null, 'updated_at' => $now]) === 1;
    }

    /** @param array<string, mixed> $alert */
    private function giveBack(array $alert): void
    {
        $this->rowOf(alert: $alert)->update(['pushed_at' => null, 'ended_at' => now(), 'updated_at' => now()]);
    }

    /** @param list<array<string, mixed>> $standing */
    private function markOver(array $standing): void
    {
        $still = array_fill_keys(array_map(static fn (array $alert): string => self::keyOf(code: $alert['code'], market: $alert['market']), $standing), true);

        foreach (DB::table(self::TABLE)->whereNull('ended_at')->get(['id', 'alert_code', StorefrontMarketRows::COLUMN]) as $row) {
            if (!isset($still[self::keyOf(code: $row->alert_code, market: $row->{StorefrontMarketRows::COLUMN})])) {
                DB::table(self::TABLE)->where('id', $row->id)->update(['ended_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** @param array<string, mixed> $alert */
    private function rowOf(array $alert): Builder
    {
        return DB::table(self::TABLE)->where('alert_code', $alert['code'])->where(StorefrontMarketRows::COLUMN, $alert['market']);
    }

    private static function keyOf(string $code, string $market): string
    {
        return "{$code}|{$market}";
    }
}
