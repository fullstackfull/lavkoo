<?php

namespace App\Services\Banner;

use App\Models\Banner;
use App\Services\BannerService;
use App\Services\Media\MediaSpecifications;
use App\Services\Storefront\StorefrontVisibility;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What hangs in the window of the shop: which banner a place shows now, how many wait for their turn there, and which banners a question about them
 * leaves over. It reads the banners it is given, so whatever narrows the list of an employee narrows these figures too.
 */
final readonly class BannersByTheirPlace
{
    public const SHOWN = 'shown';

    public const HIDDEN = 'hidden';

    /** The places of one page that shows a single banner; the newest is shown there. Elsewhere the priority and then the age decide. */
    private const NEWEST_FIRST = ['Category Banner', 'Brand Banner', 'Popup Banner'];

    public function __construct(private BannerService $bannerService, private MediaSpecifications $specifications)
    {
    }

    /** The name a drawing and a sheet call a place by. */
    public static function slug(string $place): string
    {
        return Str::slug($place);
    }

    /** The shape of the picture a place asks for, as a style sheet writes it: "12 / 5". */
    public function shapeOf(string $place): string
    {
        $specification = $this->specifications->forBannerType($place);

        return $specification->freeShape ? '2 / 1' : $specification->width . ' / ' . $specification->height;
    }

    /**
     * The banners that answer the words, the market and the state that were asked for.
     *
     * @param Collection<int, Banner> $banners
     * @param array<int, string> $leadTo what a banner opens, by the id of the banner
     * @return Collection<int, Banner>
     */
    public function narrow(Collection $banners, ?string $words = null, ?string $market = null, ?string $state = null, array $leadTo = []): Collection
    {
        $inMarket = $market === null ? null : StorefrontVisibility::offeredIn(
            query: Banner::query()->whereKey($banners->modelKeys()),
            entityType: StorefrontVisibility::BANNER,
            country: $market,
        )->pluck('id')->flip();

        return $banners
            ->when($inMarket !== null, fn (Collection $all) => $all->filter(fn (Banner $banner) => $inMarket->has($banner->id)))
            ->when($state === self::SHOWN, fn (Collection $all) => $all->where('published', 1))
            ->when($state === self::HIDDEN, fn (Collection $all) => $all->where('published', 0))
            ->when($words !== null, fn (Collection $all) => $all->filter(fn (Banner $banner) => $this->isMeant(banner: $banner, words: $words, leadsTo: $leadTo[$banner->id] ?? '')))
            ->values();
    }

    /**
     * Every place with the banner that is seen there and how many are switched on and off.
     *
     * @param Collection<int, Banner> $banners
     * @return array<string, array{seen: ?Banner, on: int, off: int}>
     */
    public function window(Collection $banners): array
    {
        $places = array_keys($this->bannerService->getBannerTypes());

        return array_combine($places, array_map(function (string $place) use ($banners): array {
            $here = $banners->where('banner_type', $place);
            $on = $here->where('published', 1);
            $order = in_array($place, self::NEWEST_FIRST, true) ? [['id', 'desc']] : [['priority', 'asc'], ['id', 'asc']];

            return ['seen' => $on->sortBy($order)->first(), 'on' => $on->count(), 'off' => $here->count() - $on->count()];
        }, $places));
    }

    private function isMeant(Banner $banner, string $words, string $leadsTo): bool
    {
        if ($words === $banner['banner_type']) {
            return true;
        }

        $known = [$banner['banner_type'], $this->bannerService->getBannerTypes()[$banner['banner_type']] ?? '', $this->bannerService->getPlacementTag($banner['banner_type']) ?? '', $banner['title'] ?? '', $leadsTo];

        // The name of a place is a filter of its own: "Main Banner" does not mean the banners of the main section.
        return !array_key_exists($words, $this->bannerService->getBannerTypes()) && Str::contains(implode(' ', $known), $words, ignoreCase: true);
    }
}
