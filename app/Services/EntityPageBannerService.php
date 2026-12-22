<?php

namespace App\Services;

use App\Models\Banner;
use App\Services\Storefront\BannerMarkets;
use App\Traits\FileManagerTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * The page banner that heads a category's or a brand's landing page, managed from the place a
 * merchant actually thinks of it: the category / brand form itself.
 *
 * It stays a plain row in Promotion -> Banners ('Category Banner' / 'Brand Banner', resource-linked
 * and published), so nothing about the storefront or the apps changes — this is only a second,
 * structure-anchored door to the same record. Banner Setup keeps listing and editing it.
 *
 * It is a door to the same MARKETS too (a:234): what an employee uploads here changes a banner
 * whose every market is one of theirs, and otherwise becomes a banner of their own markets.
 */
class EntityPageBannerService
{
    use FileManagerTrait;

    private const TYPES = [
        'category' => 'Category Banner',
        'brand'    => 'Brand Banner',
    ];

    public function __construct(private readonly BannerMarkets $markets)
    {
    }

    /** The entity's page banner in the storefront of the request (newest wins — same rule the storefront resolves by). */
    public function current(string $entity, int $resourceId): ?Banner
    {
        try {
            return $this->newestFirst(entity: $entity, resourceId: $resourceId)?->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The page banner a panel form holds. A form stands in no storefront, so "the newest" would be
     * any market's: it is the newest one shown in EVERY market this employee works with, and only
     * where there is none, the newest one shown in some of them.
     */
    public function ofTheForm(string $entity, int $resourceId): ?Banner
    {
        try {
            $banners = $this->markets->listedFor($this->newestFirst(entity: $entity, resourceId: $resourceId)?->get() ?? collect());

            return $banners->first(fn (Banner $banner): bool => $this->markets->runsInAllOfTheirs($banner)) ?? $banners->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return Builder<Banner>|null null for a kind of page that has no banner */
    private function newestFirst(string $entity, int $resourceId): ?Builder
    {
        $type = self::TYPES[$entity] ?? null;
        if (!$type || $resourceId <= 0) {
            return null;
        }

        return Banner::query()
            ->where('banner_type', $type)
            ->where('resource_type', $entity)
            ->where('resource_id', $resourceId)
            ->where('theme', theme_root_path())
            ->orderByDesc('id');
    }

    /**
     * Store an uploaded page banner for the entity: replaces the image of the banner the form
     * held, or creates a fresh published one. A null file is a no-op, so callers can pass the
     * request file through unconditionally.
     *
     * A banner that also heads the page in a market this employee does not work with is left as it
     * is, and theirs is created beside it for their own markets — where, being the newest, it is
     * the one shown.
     */
    public function sync(string $entity, int $resourceId, ?UploadedFile $image): void
    {
        $type = self::TYPES[$entity] ?? null;
        if (!$type || $resourceId <= 0 || !$image || !$image->isValid() || !$this->markets->mayCreate()) {
            return;
        }

        try {
            $fileName = $this->upload(dir: 'banner/', format: 'webp', image: $image);
            if (!$fileName) {
                return;
            }

            $banner = $this->ofTheForm($entity, $resourceId);
            if ($banner && $this->markets->mayChange($banner)) {
                $banner->photo = $fileName;
                $banner->save();
                return;
            }

            // One write: a published banner whose markets were not stored would head the page in every one.
            DB::transaction(function () use ($fileName, $type, $entity, $resourceId): void {
                $banner = Banner::create([
                    'photo'         => $fileName,
                    'banner_type'   => $type,
                    'theme'         => theme_root_path(),
                    'published'     => 1,
                    'resource_type' => $entity,
                    'resource_id'   => $resourceId,
                    'url'           => null,
                ]);
                $this->markets->apply($banner, $this->markets->accepted(null));
            });
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
