<?php

namespace App\Services\SalesChannels\Listings;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The operator's side of the channel taxonomy map (H2-08, H2-09, H2-10): what is recorded, recording one answer, and forgetting one.
 *
 * {@see ChannelTaxonomyMap} READS the answers and deliberately never writes, and until this class existed nothing else wrote either -- so
 * the table shipped empty and stayed empty, and a feature that cannot be filled in is a feature that cannot be used. The three criteria
 * name an operator's mapping screen as what is left of them; this is what that screen writes through.
 *
 * ONE ROW SAYS ONE THING: on this channel, in this market, our `local_id` of this `kind` is their `remote_id`. Recording the same
 * (channel, market, kind, local_id) a second time REPLACES the remote id rather than failing on the unique key, because an operator
 * correcting a mapping is the ordinary case and a screen that answers "already exists" to it would push them to delete the row first and
 * leave a listing unmapped in between.
 *
 * It does NOT ask whether `gcc.sales_channels.taxonomy_mapping.enabled` is on, and that is the point of the switch: an operator fills the
 * table while every answer is still null and every connector behaves exactly as it does today, then turns the reading on once the mapping
 * is complete. It asks only whether the table exists, so a screen on an installation that has not run the migration records nothing
 * instead of raising.
 *
 * The channel and market spellings are {@see ChannelTaxonomyMap}'s own (`channelKey()`, `marketKey()`), not a second copy of the rule: a
 * row written under a spelling the reader does not use is a row the reader cannot find.
 */
final class ChannelTaxonomyMappings
{
    /**
     * Spelt out as a literal, like every query in the reader, because the module's own guard
     * ({@see \Tests\Unit\SalesChannels\StockNeverWritesPlatformTablesTest}) refuses a write whose table it cannot read.
     */
    private const TABLE = 'channel_taxonomy_mappings';

    /**
     * What has been recorded, newest first within each channel, for a screen to list.
     *
     * @return Collection<int, object>
     */
    public function recorded(?string $channel = null, ?string $kind = null): Collection
    {
        if (!$this->tableExists()) {
            return collect();
        }

        return DB::table('channel_taxonomy_mappings')
            ->when($channel !== null && $channel !== '', fn ($query) => $query->where('channel', ChannelTaxonomyMap::channelKey($channel)))
            ->when($kind !== null && $kind !== '', fn ($query) => $query->where('kind', $kind))
            ->orderBy('channel')
            ->orderBy('kind')
            ->orderBy('market')
            ->orderBy('local_id')
            ->get();
    }

    /**
     * Records one answer, replacing whatever was recorded for the same channel, market, kind and local id.
     *
     * Answers false, and writes nothing, for a kind this map does not hold, for an empty local or remote id, and on an installation whose
     * migration has not run -- so a caller can say what happened without reading the table back. A blank market is
     * {@see ChannelTaxonomyMap::EVERY_MARKET}, the answer wherever a market has none of its own.
     */
    public function record(
        string $channel,
        ?string $market,
        string $kind,
        int|string $localId,
        string $remoteId,
        ?string $remoteLabel = null,
        ?int $recordedBy = null,
    ): bool {
        $local = trim((string) $localId);
        $remote = trim($remoteId);
        $label = trim((string) $remoteLabel);

        if (!in_array($kind, ChannelTaxonomyMap::KINDS, true) || $local === '' || $remote === '' || !$this->tableExists()) {
            return false;
        }

        DB::table('channel_taxonomy_mappings')->updateOrInsert(
            [
                'channel' => ChannelTaxonomyMap::channelKey($channel),
                'market' => ChannelTaxonomyMap::marketKey($market),
                'kind' => $kind,
                'local_id' => $local,
            ],
            // `created_at` is written only on the first recording: a correction says when it was corrected without losing when the
            // mapping was first made, which is the question anybody auditing the table asks of it.
            fn (bool $exists): array => [
                'remote_id' => $remote,
                'remote_label' => $label === '' ? null : $label,
                'recorded_by' => $recordedBy,
                'updated_at' => now(),
            ] + ($exists ? [] : ['created_at' => now()]),
        );

        app(ChannelTaxonomyMap::class)->forget();

        return true;
    }

    /** Forgets one recorded answer. Answers false when there is no such row, so a screen does not report a deletion that did not happen. */
    public function forget(int $id): bool
    {
        if (!$this->tableExists()) {
            return false;
        }

        $deleted = DB::table('channel_taxonomy_mappings')->where('id', $id)->delete() > 0;

        if ($deleted) {
            app(ChannelTaxonomyMap::class)->forget();
        }

        return $deleted;
    }

    /** One recorded answer, for a screen that is about to change or remove it. */
    public function find(int $id): ?object
    {
        return $this->tableExists() ? DB::table('channel_taxonomy_mappings')->where('id', $id)->first() : null;
    }

    private function tableExists(): bool
    {
        return Schema::hasTable(self::TABLE);
    }
}
