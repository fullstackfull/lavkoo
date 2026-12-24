<?php

namespace App\Services\SalesChannels\Listings;

use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\ChannelConnectorRegistry;
use App\Services\SalesChannels\Contracts\ListsProductTypes;
use App\Services\SalesChannels\Support\ChannelAccountCountry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * The product types a channel has, read from the channel when a person asks for them and kept until the next reading (H2-10).
 *
 * A list belongs to one ACCOUNT in the market it sells in, because a channel may offer other types in another country. It has no expiry: an old list with its age beside it
 * is worth more than none, and a channel that cannot be asked leaves the last one standing. A list that was never read refuses nothing.
 *
 * It answers nothing while the taxonomy switch is off, so both screens are then what they were.
 */
final class ChannelProductTypes
{
    private const CACHE_PREFIX = 'channel-product-types:';

    public function __construct(
        private readonly ChannelConnectorRegistry $connectors,
        private readonly ChannelAccountCountry $accountCountry,
        private readonly ChannelTaxonomyMap $map,
    ) {
    }

    /**
     * Asks the channel and keeps its answer.
     *
     * @throws RuntimeException when it could not be asked or named no type; the list kept before is then left as it was
     */
    public function read(SalesChannelAccount $account): ChannelProductTypeList
    {
        $types = $this->connectors->able($account, ListsProductTypes::class)->productTypes($account);
        if ($types === []) {
            throw new RuntimeException('The channel named no product type.');
        }

        Cache::forever($this->keyOf($account), ['types' => $types, 'read_at' => CarbonImmutable::now()->toIso8601String()]);

        return $this->ofAccount($account) ?? throw new RuntimeException('The list could not be kept.');
    }

    public function ofAccount(SalesChannelAccount $account): ?ChannelProductTypeList
    {
        $kept = $this->map->isEnabled() ? Cache::get($this->keyOf($account)) : null;

        return is_array($kept) && ($kept['types'] ?? []) !== []
            ? new ChannelProductTypeList($kept['types'], CarbonImmutable::parse($kept['read_at']))
            : null;
    }

    /**
     * The lists a mapping is chosen from: those of the channel's accounts in that market, or of all its accounts for a mapping that answers in every market.
     *
     * @return list<ChannelProductTypeList>
     */
    public function ofMarket(string $channel, ?string $market): array
    {
        if (!$this->map->isEnabled()) {
            return [];
        }

        $market = ChannelTaxonomyMap::marketKey($market);

        return SalesChannelAccount::query()->where('channel', ChannelTaxonomyMap::channelKey($channel))->orderBy('id')->get()
            ->filter(fn (SalesChannelAccount $account): bool => $market === ChannelTaxonomyMap::EVERY_MARKET || $this->accountCountry->of($account) === $market)
            ->map(fn (SalesChannelAccount $account): ?ChannelProductTypeList => $this->ofAccount($account))
            ->filter()
            ->values()
            ->all();
    }

    /** Whether the channel can be asked for its types at all. */
    public function canBeRead(SalesChannelAccount $account): bool
    {
        return $this->map->isEnabled() && $this->connectors->supports($account, ListsProductTypes::class);
    }

    private function keyOf(SalesChannelAccount $account): string
    {
        return self::CACHE_PREFIX . $account->id . ':' . ($this->accountCountry->columnValueFor($account) ?: 'none');
    }
}
