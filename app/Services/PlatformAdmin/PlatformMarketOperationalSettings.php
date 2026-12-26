<?php

namespace App\Services\PlatformAdmin;

use App\Exceptions\PlatformAdminApiException;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One market's OPERATIONAL settings: the three an operator of the daily-operations class may change (GCC-20 level 2, L2-5).
 *
 * **The candidate list says to read this row twice, so the scope is a list and not a clause.** "Selected local operational settings" is the phrase that
 * can quietly become anything, because `business_settings` is where this platform keeps settings that are not operational as well. So the whole scope
 * is {@see SETTINGS} -- three keys, each with what it is for and how long it may be -- and every key outside it is refused with the list in the answer.
 * {@see NOT_IN_SCOPE} names what is deliberately out and why, so that a reader can tell a missing setting from a forbidden one.
 *
 * **None of the three is financial, and none activates anything.** A support telephone, a delivery window and the wording of an order note change what
 * an operator and (once a storefront is wired to them) a customer SEE. They do not move money, do not open or close a market, do not publish legal
 * text, do not alter tax, and do not touch a commission. That is the whole reason this act belongs to level 2 rather than to the class above it.
 *
 * **The storefront reads one of the three, behind a switch that ships off**: the support telephone, through
 * {@see \App\Services\Storefront\MarketSupportTelephone}. The delivery window and the order note are recorded and answered by this API alone.
 *
 * **The log is append-only.** Every change writes a row and the newest row of a pair is the current value, so what a setting WAS is readable without
 * the audit trail having to carry a value the request brought -- the rule the trail has always followed, and the one `platform_market_notes` settled
 * the same way.
 */
final class PlatformMarketOperationalSettings
{
    public const TABLE = 'platform_market_settings';

    /**
     * THE WHOLE SCOPE of this action, one entry per setting: what it is for, and the longest value it may hold.
     *
     * A key is in this list only if changing it moves no money, opens or closes no market, publishes no legal text and alters no tax. Adding a fourth
     * is a decision and not a convenience, and `DailyOperationsMarketSettingsTest` fails on a list that grew without its own case.
     */
    public const SETTINGS = [
        'support_telephone' => [
            'means' => 'The telephone number this market shows a customer who needs help.',
            'limit' => 32,
        ],
        'delivery_window' => [
            'means' => 'What this market tells a customer about when an order arrives, as text -- not a charge and not a carrier rule.',
            'limit' => 120,
        ],
        'order_note_template' => [
            'means' => 'The wording an order note starts from in this market.',
            'limit' => PlatformAdminBody::TEXT_LIMIT,
        ],
    ];

    /**
     * What is deliberately NOT in scope, and why, so a missing setting can be told from a forbidden one.
     *
     * Every entry here is a thing somebody might reasonably expect to find beside the three above and must not: each either moves money, decides
     * whether a market may sell, or is somebody else's decision to publish.
     */
    public const NOT_IN_SCOPE = [
        'currency' => 'the money of a market, which is financial and is settled when the market is configured',
        'active' => 'whether the market may sell at all, which is country activation and is the owner\'s',
        'lifecycle' => 'pausing or resuming a market, which is country activation under another name',
        'legal_entity' => 'the company that sells in the market, which legal review owns',
        'tax' => 'any rate or registration, which tax approval owns',
        'commission' => 'what the platform takes, which is financial',
        'payment_gateways' => 'which methods a market offers, which is financial and has a screen of its own',
        'theme' => 'the shop front\'s look, which has its own per-market writer and its own approval',
    ];

    /** @var bool|null whether the table exists at all, asked once per process */
    private static ?bool $ready = null;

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
     * Every setting of the scope for one market: its current value, when it was last changed and by whom.
     *
     * A setting nobody has ever set answers `null` for all three, and says `set: false`; one an operator CLEARED answers `null` with `set: true` and
     * the moment it was cleared. The two are different facts and a screen that showed them alike would be lying about one of them.
     *
     * @return list<array<string, mixed>>
     */
    public function ofMarket(string $market): array
    {
        $current = $this->currentRowsOf(market: $market);

        return array_values(array_map(static function (string $setting) use ($current): array {
            $row = $current[$setting] ?? null;

            return [
                'setting' => $setting,
                'means' => self::SETTINGS[$setting]['means'],
                'limit' => self::SETTINGS[$setting]['limit'],
                'set' => $row !== null,
                'value' => $row?->value === null ? null : (string) $row->value,
                'changed_by' => $row === null ? null : (int) $row->changed_by,
                'changed_at' => $row === null ? null : PlatformAdminPresenter::timestamp(moment: Carbon::parse($row->changed_at)),
            ];
        }, array_keys(self::SETTINGS)));
    }

    /** What a setting of a market says today, or null where nobody wrote it or it was cleared. */
    public function valueOf(string $market, string $setting): ?string
    {
        $value = trim((string) ($this->currentRowsOf(market: $market)[$setting]->value ?? ''));

        return $value === '' ? null : $value;
    }

    /**
     * Changes one setting of one market, and answers what it was and what it became, with the row of the log each of the two is in.
     *
     * @return array{id: int, market: string, setting: string, from: ?string, to: ?string, replaces: ?int}
     *
     * @throws PlatformAdminApiException
     */
    public function write(PlatformAdminPrincipal $principal, string $market, string $setting, ?string $value): array
    {
        if (!array_key_exists($setting, self::SETTINGS)) {
            throw PlatformAdminApiException::invalidField(
                field: 'setting',
                expected: 'one of ' . implode(', ', array_keys(self::SETTINGS)),
                extra: ['settings' => array_keys(self::SETTINGS)],
            );
        }

        if ($value !== null && mb_strlen($value) > self::SETTINGS[$setting]['limit']) {
            throw PlatformAdminApiException::invalidField(
                field: 'value',
                expected: 'at most ' . self::SETTINGS[$setting]['limit'] . ' characters',
            );
        }

        $was = $this->currentRowsOf(market: $market)[$setting] ?? null;
        $at = now();

        $id = (int) DB::table(self::TABLE)->insertGetId([
            StorefrontMarketRows::COLUMN => $market,
            'setting' => $setting,
            'value' => $value,
            'changed_by' => $principal->adminId(),
            'changed_at' => $at,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        return [
            'id' => $id,
            'market' => $market,
            'setting' => $setting,
            'from' => $was?->value === null ? null : (string) $was->value,
            'to' => $value,
            'replaces' => $was === null ? null : (int) $was->id,
        ];
    }

    /**
     * The newest row of each (market, setting) pair, keyed by setting.
     *
     * The log is append-only, so "current" is the greatest id of a pair rather than an updated row -- and that is what lets a change answer what the
     * setting was before it.
     *
     * @return array<string, object>
     */
    private function currentRowsOf(string $market): array
    {
        $rows = DB::table(self::TABLE)
            ->where(StorefrontMarketRows::COLUMN, $market)
            ->whereIn('setting', array_keys(self::SETTINGS))
            ->orderBy('id')
            ->get();

        $current = [];
        foreach ($rows as $row) {
            $current[(string) $row->setting] = $row;
        }

        return $current;
    }
}
