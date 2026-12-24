<?php

namespace App\Services\PlatformAdmin;

use App\Exceptions\PlatformAdminApiException;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recording that a platform operator has SEEN one of a market's alerts, and reading back who last said so (GCC-20 level 2, L2-3).
 *
 * **It silences nothing and clears nothing.** The alerts are derived when asked, and this service neither takes one off the list nor changes its
 * severity: an acknowledged alert is still an alert, at the same severity, in the same place. `DailyOperationsAlertAcknowledgementsTest` asks the
 * list again after an acknowledgement and holds it to exactly that. Deciding that an alert does not matter is a different power of a higher class,
 * and nothing here may be read as that decision.
 *
 * The rules it refuses by:
 *
 *  - **The alert must be one this operator is being shown RIGHT NOW.** The id in the path is resolved against the live list for the markets they may
 *    see, so an id of another market's alert is not found, an id of a health alert is not found for an operator who does not hold `health`, and an
 *    id of a condition that is no longer raised is not found either. There is no separate market check to forget, because the resolution IS the
 *    check: a caller can only name what they were shown.
 *  - **The condition is what is stored**, not the id. `substr(sha1("{code}|{market}"), 0, 16)` is a presentation key derived from the two columns
 *    below and could be computed differently tomorrow; "the pending-order backlog of Kuwait" could not.
 *  - **Acknowledging twice is not refused.** Each ask writes a row and the list shows the latest, which is the opposite of
 *    {@see PlatformStockReviews}'s one-open-ask rule and for a reason: an ask is a request made OF A SELLER, so asking twice pesters somebody; an
 *    acknowledgement is a note to one's own team, so a second operator saying a day later that they have seen the same thing is a fact and not a
 *    duplicate.
 */
final class PlatformAlertAcknowledgements
{
    public const TABLE = 'platform_alert_acknowledgements';

    /** The longest note an operator may attach, which is {@see PlatformAdminBody}'s own limit: a note is a line, not a document. */
    public const NOTE_LIMIT = PlatformAdminBody::TEXT_LIMIT;

    /** @var bool|null whether the table exists at all, asked once per process */
    private static ?bool $ready = null;

    public function __construct(private readonly PlatformAlertService $alerts)
    {
    }

    public function isReady(): bool
    {
        return self::$ready ??= Schema::hasTable(self::TABLE);
    }

    /** Forgets what was read about the table, for a test that migrates it mid-run. */
    public static function forgetTheSchema(): void
    {
        self::$ready = null;
    }

    /**
     * The latest acknowledgement of each of the given alerts, keyed as the alerts are: "{code}|{market}".
     *
     * Read in one query for the whole page rather than one per alert, and keyed by the condition so that the caller can attach each answer to the
     * alert it belongs to without asking this service again. The two `whereIn`s are a cross-product of the page's codes and its markets, so the
     * query can return a row for a pairing the page does not hold; `$conditions` is why that row is then dropped rather than attached to anything.
     * The alternative -- an OR per alert -- is a longer query for the same answer on a page of at most fifty.
     *
     * @param list<array<string, mixed>> $alerts
     *
     * @return array<string, array<string, mixed>>
     */
    public function latestFor(array $alerts): array
    {
        if ($alerts === [] || !$this->isReady()) {
            return [];
        }

        $conditions = [];
        foreach ($alerts as $alert) {
            $conditions[self::keyOf(code: (string) $alert['code'], market: (string) $alert['market'])] = true;
        }

        $rows = DB::table(self::TABLE)
            ->whereIn('alert_code', array_values(array_unique(array_map(static fn (array $alert): string => (string) $alert['code'], $alerts))))
            ->whereIn(StorefrontMarketRows::COLUMN, array_values(array_unique(array_map(static fn (array $alert): string => (string) $alert['market'], $alerts))))
            ->orderBy('id')
            ->get();

        $latest = [];
        foreach ($rows as $row) {
            $key = self::keyOf(code: (string) $row->alert_code, market: (string) $row->{StorefrontMarketRows::COLUMN});

            if (isset($conditions[$key])) {
                $latest[$key] = $this->shaped(row: $row);
            }
        }

        return $latest;
    }

    /**
     * Records that this operator has seen the alert the id names.
     *
     * @param list<array<string, mixed>> $visible the live alerts of the markets this operator may see, which is what an id may name
     *
     * @throws PlatformAdminApiException
     */
    public function acknowledge(PlatformAdminPrincipal $principal, string $alertId, array $visible, ?string $note): PlatformAlertAcknowledgement
    {
        $alert = $this->alerts->findIn(alerts: $visible, id: $alertId) ?? throw PlatformAdminApiException::alertNotFound();
        $market = (string) $alert['market'];
        $code = (string) $alert['code'];
        $previousId = $this->latestIdOf(code: $code, market: $market);
        $at = now();

        $id = (int) DB::table(self::TABLE)->insertGetId([
            'alert_code' => $code,
            StorefrontMarketRows::COLUMN => $market,
            'acknowledged_by' => $principal->adminId(),
            'acknowledged_at' => $at,
            'note' => $note,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        return new PlatformAlertAcknowledgement(
            id: $id,
            alertId: $alertId,
            alertCode: $code,
            storefrontCountry: $market,
            severity: (string) $alert['severity'],
            by: $principal->adminId(),
            at: PlatformAdminPresenter::timestamp(moment: $at),
            note: $note,
            previousId: $previousId,
        );
    }

    /** The newest acknowledgement of one condition in one market, or null where there is none. */
    private function latestIdOf(string $code, string $market): ?int
    {
        $id = DB::table(self::TABLE)->where('alert_code', $code)->where(StorefrontMarketRows::COLUMN, $market)->max('id');

        return $id === null ? null : (int) $id;
    }

    /** How an alert of one market is named by both halves of this service, so a read and a write cannot key it differently. */
    public static function keyOf(string $code, string $market): string
    {
        return "{$code}|{$market}";
    }

    /** @return array<string, mixed> */
    private function shaped(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'by' => (int) $row->acknowledged_by,
            'at' => PlatformAdminPresenter::timestamp(moment: Carbon::parse($row->acknowledged_at)),
            'note' => $row->note === null ? null : (string) $row->note,
        ];
    }
}
