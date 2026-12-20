<?php

namespace App\Services\PlatformAdmin;

use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One market's operational log: writing a note for the next operator, and reading the ones already written (GCC-20 level 2, L2-4).
 *
 * **It changes nothing anybody acts on.** Not a setting, not a figure, not a gate, not a notification: a note is read by a person and by nothing else,
 * and `DailyOperationsMarketNotesTest` holds the settings, the markets and the catalogue byte for byte across one being written. That is what makes it
 * the mildest act of this class and the right one to be able to take from a phone.
 *
 * The rules it refuses by:
 *
 *  - **ONE market, named through {@see MarketSelector} and never otherwise.** A note is about a market, so the market has to be said; the selector is
 *    the only thing in this area allowed to turn a request value into one, and it refuses `all` and a market this operator may not see.
 *  - **The note is required and bounded.** An empty note is refused rather than filed as a blank line, and one longer than {@see PlatformAdminBody}'s
 *    limit is refused rather than clipped: a handover note that was silently cut in half is worse than one that was refused.
 *  - **Nothing edits or deletes a note.** The log is append-only, because a handover log that can be rewritten is not a record of what was known at
 *    the time. Nothing in this slice offers either, and nothing reads a note but the list below.
 */
final class PlatformMarketNotes
{
    public const TABLE = 'platform_market_notes';

    /** The longest note an operator may write, which is {@see PlatformAdminBody}'s own limit. */
    public const NOTE_LIMIT = PlatformAdminBody::TEXT_LIMIT;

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
     * One market's notes, newest first.
     *
     * @return array{notes: list<array<string, mixed>>, total: int}
     */
    public function ofMarket(string $market, int $offset, int $limit): array
    {
        $total = DB::table(self::TABLE)->where(StorefrontMarketRows::COLUMN, $market)->count();
        $notes = DB::table(self::TABLE)
            ->where(StorefrontMarketRows::COLUMN, $market)
            ->orderByDesc('id')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => $this->shaped(row: $row))
            ->all();

        return ['notes' => $notes, 'total' => $total];
    }

    /**
     * Writes one note on one market's log.
     *
     * @return array<string, mixed> the note as the API answers it
     */
    public function write(PlatformAdminPrincipal $principal, string $market, string $note): array
    {
        $at = now();

        $id = (int) DB::table(self::TABLE)->insertGetId([
            StorefrontMarketRows::COLUMN => $market,
            'written_by' => $principal->adminId(),
            'written_at' => $at,
            'note' => $note,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        return [
            'id' => $id,
            'market' => $market,
            'written_by' => $principal->adminId(),
            'written_at' => PlatformAdminPresenter::timestamp(moment: $at),
            'note' => $note,
        ];
    }

    /** @return array<string, mixed> */
    private function shaped(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'market' => (string) $row->{StorefrontMarketRows::COLUMN},
            'written_by' => (int) $row->written_by,
            'written_at' => PlatformAdminPresenter::timestamp(moment: Carbon::parse($row->written_at)),
            'note' => (string) $row->note,
        ];
    }
}
