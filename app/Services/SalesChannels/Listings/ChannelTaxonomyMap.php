<?php

namespace App\Services\SalesChannels\Listings;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What one of our categories, brands or product types is called on a channel, in one market (H2-08, H2-09, H2-10).
 *
 * The module looks a brand up by name on every draft and takes a product type as free text per draft, so the same answer is fetched again
 * for every listing and two operators can type two different product types for one kind of product. A channel also uses DIFFERENT ids in
 * different countries, which no lookup by name can express. This reads the answer an operator recorded once.
 *
 * Two kinds, one shape: `(channel, market, kind, local_id) -> remote_id`.
 *
 *  - **brand**: our brand's id -> the channel's brand id in that market;
 *  - **product_type**: our category's id -> what the channel calls the products of that category, which is Trendyol's and noon's CATEGORY
 *    and Amazon's product type. It has no local row of its own, because it is the channel's vocabulary; our category is what an operator
 *    can reasonably map it from.
 *
 * **There were three, and a `category` kind was removed in round 23 because nothing could ever read it.** It mapped our category's id to
 * the channel's own category id, which sounds like a third thing and is not: `channel_listing_drafts` carries ONE field for this, and that
 * migration's own comment says what it holds -- "The channel's own product type (Amazon's productType, Trendyol's category)". No connector
 * sends a category beside a product type either: Trendyol's `listingRequirements` says "`$productType` is a Trendyol category id, which is
 * what a category is to this pipeline", noon's says "`$productType` is a noon category code", and Amazon sends `productType` and no browse
 * node. So an operator could record a `category` row, the screen said it was saved, and `categoryFor()` had no caller in `app/` or
 * `Modules/` at all -- the row reached no channel and nothing on the screen said so. Nothing is lost by its going: the Trendyol or noon
 * category an operator wants to record is recorded as `product_type`, which is the field the draft carries and the connector reads.
 * `tests/Unit/Architecture/EveryTaxonomyKindTheScreenOffersReachesAChannelTest` keeps a third slot from appearing the same way.
 *
 * **A market's own row wins, and the every-market row is the fallback**, so a shop whose taxonomy is the same everywhere records one row
 * per channel instead of six, and a shop where Kuwait differs records only Kuwait.
 *
 * **It answers null rather than guessing.** No row, no table, the switch off, or an empty value all answer null, and every caller then does
 * exactly what it does today — which is what makes this safe to ship before anything is mapped. It never writes.
 */
#[Singleton]
final class ChannelTaxonomyMap
{
    /**
     * The table, for a caller and a test to name.
     *
     * The queries below spell it out as a LITERAL rather than using this constant, deliberately: the module's own guard
     * (`tests/Unit/SalesChannels/StockNeverWritesPlatformTablesTest`) refuses any `DB::table()` whose table it cannot read, because a table
     * chosen at run time is a write it cannot judge -- and a reader is not worth an exemption from that rule.
     */
    public const TABLE = 'channel_taxonomy_mappings';

    /**
     * What `market` holds for a mapping that answers in every market. The empty string and not NULL, because in MySQL and MariaDB a NULL is
     * never equal to another NULL, so the unique key over `(channel, market, kind, local_id)` would not stop two different remote ids being
     * recorded for one local id -- measured: two `(channel, NULL, kind, id)` rows both insert. `products.storefront_country` spells "no
     * market" the same way.
     */
    public const EVERY_MARKET = '';

    public const BRAND = 'brand';

    public const PRODUCT_TYPE = 'product_type';

    public const KINDS = [self::BRAND, self::PRODUCT_TYPE];

    /** @var array<string, string|null> answered once per process per key: a draft asks the same question for every line it checks */
    private array $answers = [];

    private ?bool $usable = null;

    public function isEnabled(): bool
    {
        return $this->usable ??= (bool) config('gcc.sales_channels.taxonomy_mapping.enabled', false)
            && Schema::hasTable(self::TABLE);
    }

    /** The channel's own brand id for one of ours, or null when nobody has mapped it — in which case the connector's lookup by name runs as before. */
    public function brandFor(string $channel, ?string $market, int|string|null $localBrandId): ?string
    {
        return $this->remoteIdFor(channel: $channel, market: $market, kind: self::BRAND, localId: $localBrandId);
    }

    /** The channel's product type for the products of one of our categories, or null when nobody has mapped it. */
    public function productTypeFor(string $channel, ?string $market, int|string|null $localCategoryId): ?string
    {
        return $this->remoteIdFor(channel: $channel, market: $market, kind: self::PRODUCT_TYPE, localId: $localCategoryId);
    }

    /**
     * The product types an operator has recorded for a channel, as `remote_id => label`, for a screen to offer instead of a free-text
     * field. Empty where nothing is mapped, and a screen then keeps the field it has today.
     *
     * @return array<string, string>
     */
    public function productTypesOf(string $channel, ?string $market = null): array
    {
        if (!$this->isEnabled()) {
            return [];
        }

        $rows = DB::table('channel_taxonomy_mappings')
            ->where('channel', self::channelKey($channel))
            ->where('kind', self::PRODUCT_TYPE)
            ->when($market !== null, fn ($query) => $query->where(function ($inner) use ($market): void {
                $inner->where('market', self::marketKey($market))->orWhere('market', self::EVERY_MARKET);
            }))
            ->orderBy('remote_id')
            ->get(['remote_id', 'remote_label']);

        $types = [];

        foreach ($rows as $row) {
            $remoteId = trim((string) $row->remote_id);

            if ($remoteId === '' || array_key_exists($remoteId, $types)) {
                continue;
            }

            $types[$remoteId] = trim((string) ($row->remote_label ?? '')) ?: $remoteId;
        }

        return $types;
    }

    /** Forgets what was read, for a console run or a test that records a mapping mid-process. */
    public function forget(): void
    {
        $this->answers = [];
        $this->usable = null;
    }

    private function remoteIdFor(string $channel, ?string $market, string $kind, int|string|null $localId): ?string
    {
        $local = trim((string) ($localId ?? ''));

        if ($local === '' || !$this->isEnabled() || !in_array($kind, self::KINDS, true)) {
            return null;
        }

        $channel = self::channelKey($channel);
        $market = self::marketKey($market);
        $key = $channel . '|' . ($market === self::EVERY_MARKET ? '-' : $market) . '|' . $kind . '|' . $local;

        if (array_key_exists($key, $this->answers)) {
            return $this->answers[$key];
        }

        // The market's own row first, the every-market row second: ordering on `market = ''` puts the specific answer before the general
        // one on every engine this platform runs on, and `limit 1` then takes it.
        $remoteId = DB::table('channel_taxonomy_mappings')
            ->where('channel', $channel)
            ->where('kind', $kind)
            ->where('local_id', $local)
            ->where(function ($query) use ($market): void {
                $query->where('market', self::EVERY_MARKET);

                if ($market !== self::EVERY_MARKET) {
                    $query->orWhere('market', $market);
                }
            })
            ->orderByRaw('case when market = ? then 1 else 0 end', [self::EVERY_MARKET])
            ->limit(1)
            ->value('remote_id');

        $remoteId = is_string($remoteId) ? trim($remoteId) : '';

        return $this->answers[$key] = $remoteId === '' ? null : $remoteId;
    }

    /**
     * How a channel is spelt in this table. Public and static so that {@see ChannelTaxonomyMappings}, which RECORDS the answers, writes
     * them under the one spelling this reader looks for rather than under a second copy of the rule.
     */
    public static function channelKey(string $channel): string
    {
        return strtolower(trim($channel));
    }

    /** The market a question is asked for: a two-letter code, or {@see EVERY_MARKET} when it names none. Public for the same reason. */
    public static function marketKey(?string $market): string
    {
        return strtoupper(trim((string) $market));
    }
}
