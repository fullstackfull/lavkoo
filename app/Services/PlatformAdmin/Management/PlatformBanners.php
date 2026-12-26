<?php

namespace App\Services\PlatformAdmin\Management;

use App\Contracts\Repositories\BannerRepositoryInterface;
use App\Exceptions\PlatformAdminApiException;
use App\Models\Banner;
use App\Services\BannerService;
use App\Services\Media\MediaSpecification;
use App\Services\Media\MediaSpecifications;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\Storefront\BannerMarkets;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontVisibility;
use App\Services\Theme\ThemeBannerLink;
use App\Traits\FileManagerTrait;
use App\Utils\BannerFileHolders;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * The banners of one market, from the phone (F-036): their words, their pictures, a new one that is not shown, and the switch that shows or hides one.
 *
 * A banner that also runs in a market this operator does not see is read and never written, because its row is one and its words are every market's.
 * A banner that belongs to a theme is not here at all: its words are changed in a draft of the theme, where nothing reaches a customer.
 */
final class PlatformBanners
{
    use FileManagerTrait;

    public const FIELD_LIMITS = ['title' => 191, 'sub_title' => 191, 'button_text' => 191];

    public const ALSO_ELSEWHERE = 'banner_also_runs_in_another_market';

    public const POPUP_REPLACES_ANOTHER = 'popup_would_replace_one_of_another_market';

    public const MARKETS_ARE_NOT_APART = 'markets_do_not_have_banners_of_their_own';

    private const POPUP = 'Popup Banner';

    private const LINK = 'custom';

    private const DIRECTORY = 'banner/';

    /** What each picture of a banner is called here, and the column that names its file. */
    private const PICTURES = ['picture' => 'photo', 'mobile_picture' => 'mobile_photo'];

    public function __construct(
        private readonly BannerRepositoryInterface $bannerRepo,
        private readonly BannerService $bannerService,
        private readonly BannerMarkets $bannerMarkets,
        private readonly MediaSpecifications $specifications,
    ) {
    }

    /** @return array{banners: list<array<string, mixed>>, total: int} the banners customers of this market can be shown, newest first */
    public function ofMarket(PlatformAdminPrincipal $principal, string $market, int $offset, int $limit): array
    {
        $banners = StorefrontVisibility::offeredIn(query: $this->ofTheSite(), entityType: StorefrontVisibility::BANNER, country: $market);

        return [
            'total' => (clone $banners)->count(),
            'banners' => $banners->orderByDesc('id')->offset($offset)->limit($limit)->get()
                ->map(fn (Banner $banner): array => $this->described(principal: $principal, banner: $banner))->all(),
        ];
    }

    /** @return list<string> the places a banner made here can be for: the ones that need no category and no brand named, and not a part of a theme */
    public function placesOfANewOne(): array
    {
        return array_values(array_filter(
            array_keys($this->bannerService->getBannerTypes()),
            fn (string $type): bool => $type !== ThemeBannerLink::THEME_BANNER_TYPE && $this->bannerService->getRequiredResourceType($type) === null,
        ));
    }

    /** @return array<string, array<string, array<string, mixed>>> what fits the two pictures of a banner, by its place */
    public function guides(): array
    {
        $places = array_diff(array_keys($this->bannerService->getBannerTypes()), [ThemeBannerLink::THEME_BANNER_TYPE]);

        return array_combine($places, array_map(function (string $place): array {
            $picture = $this->specifications->forBannerType(type: $place);

            return array_map(static fn (MediaSpecification $fits): array => $fits->toArray(), [
                'picture' => $picture,
                'mobile_picture' => $this->specifications->for(purpose: $picture->phone ?? $picture->key),
            ]);
        }, $places));
    }

    /** @return array<string, mixed> */
    public function rulesOfANewOne(): array
    {
        return [
            'place' => ['required', 'string', 'in:' . implode(',', $this->placesOfANewOne())],
            'url' => ['required', 'string', 'max:191', 'url:http,https'],
            'picture' => PlatformOwnProducts::pictureRules(isRequired: true),
            'mobile_picture' => PlatformOwnProducts::pictureRules(isRequired: false),
        ] + $this->rulesOfTheWords();
    }

    /** @return array<string, array<int, mixed>> */
    public function rulesOfThePictures(): array
    {
        return array_map(static fn (): array => PlatformOwnProducts::pictureRules(isRequired: false), self::PICTURES);
    }

    /** @return array<string, list<string>> */
    public function rulesOfTheWords(): array
    {
        return array_map(static fn (int $limit): array => ['nullable', 'string', "max:{$limit}"], self::FIELD_LIMITS);
    }

    /**
     * Adds a banner to one market, unpublished: it is shown when somebody shows it, and by nothing here.
     *
     * @param array<string, mixed> $new the validated answer of {@see rulesOfANewOne()}
     *
     * @return array<string, mixed>
     */
    public function draft(PlatformAdminPrincipal $principal, string $market, array $new, UploadedFile $picture, ?UploadedFile $mobilePicture): array
    {
        if (!$this->bannerMarkets->applies() && $market !== StorefrontResolver::fromConfig()->defaultCountry()) {
            throw PlatformAdminApiException::notPossible(reason: self::MARKETS_ARE_NOT_APART);
        }

        $form = Request::create(uri: '/', method: 'POST', parameters: [
            'banner_type' => $new['place'],
            'resource_type' => self::LINK,
        ] + array_intersect_key($new, self::FIELD_LIMITS));
        $form->files->add(array_filter(['image' => $picture, 'mobile_image' => $mobilePicture]));

        $banner = $this->bannerRepo->add(data: ['published' => 0] + $this->bannerService->getProcessedData(request: $form, bannerUrl: $new['url']));
        $this->bannerMarkets->apply(promotion: $banner, markets: $this->bannerMarkets->accepted(chosen: [$market]));

        return $this->described(principal: $principal, banner: $banner->refresh());
    }

    /**
     * @param array<string, string|null> $words
     *
     * @return array{market: string, banner: array<string, mixed>}
     */
    public function rewrite(PlatformAdminPrincipal $principal, string $market, int $bannerId, array $words): array
    {
        $banner = $this->mayBeChanged(principal: $principal, market: $market, bannerId: $bannerId);
        $this->bannerRepo->update(id: (string) $bannerId, data: $words);

        return ['market' => $market, 'banner' => $this->described(principal: $principal, banner: $banner->refresh())];
    }

    /**
     * Puts new pictures in the place of the ones a banner has; the one that is not sent stays. A file that was let go of is deleted once the change is
     * kept, and only when nothing else names it.
     *
     * @param array<string, UploadedFile> $pictures by the names of {@see rulesOfThePictures()}
     *
     * @return array{market: string, banner: array<string, mixed>, from: array<string, string|null>, to: array<string, string|null>}
     */
    public function picture(PlatformAdminPrincipal $principal, string $market, int $bannerId, array $pictures): array
    {
        $banner = $this->mayBeChanged(principal: $principal, market: $market, bannerId: $bannerId);
        $columns = array_intersect_key(self::PICTURES, $pictures);
        $before = array_map(static fn (string $column): ?string => $banner->{$column} ?: null, $columns);
        $after = array_map(fn (UploadedFile $picture): string => $this->upload(dir: self::DIRECTORY, format: 'webp', image: $picture), array_replace($columns, $pictures));

        $this->bannerRepo->update(id: (string) $bannerId, data: array_combine($columns, $after));
        DB::afterCommit(fn () => $this->letGoOf(fileNames: array_filter($before)));

        return ['market' => $market, 'banner' => $this->described(principal: $principal, banner: $banner->refresh()), 'from' => $before, 'to' => $after];
    }

    /**
     * Shows or hides a banner through the one switch the panel has, which also stands down the popup that a new popup takes the place of.
     *
     * @return array{market: string, banner: array<string, mixed>, from: string, to: string}
     */
    public function show(PlatformAdminPrincipal $principal, string $market, int $bannerId, bool $isShown): array
    {
        $banner = $this->mayBeChanged(principal: $principal, market: $market, bannerId: $bannerId);
        $before = self::stateOf(banner: $banner);

        if ($isShown && $banner->banner_type === self::POPUP && array_diff(StorefrontResolver::fromConfig()->configuredCountries(), $principal->markets) !== []) {
            throw PlatformAdminApiException::notPossible(reason: self::POPUP_REPLACES_ANOTHER);
        }

        if (!$this->bannerMarkets->switchTo(promotion: $banner, isLive: $isShown)) {
            throw PlatformAdminApiException::notPossible(reason: self::POPUP_REPLACES_ANOTHER);
        }

        return ['market' => $market, 'banner' => $this->described(principal: $principal, banner: $banner->refresh()), 'from' => $before, 'to' => $isShown ? 'shown' : 'hidden'];
    }

    /** @throws PlatformAdminApiException when this market does not have the banner, or another one this operator does not see has it too */
    private function mayBeChanged(PlatformAdminPrincipal $principal, string $market, int $bannerId): Banner
    {
        $banner = StorefrontVisibility::offeredIn(query: $this->ofTheSite(), entityType: StorefrontVisibility::BANNER, country: $market)->lockForUpdate()->find($bannerId);

        if ($banner === null) {
            throw PlatformAdminApiException::notFound(what: 'banner');
        }

        if (!$this->isAllTheirs(principal: $principal, banner: $banner)) {
            throw PlatformAdminApiException::notPossible(reason: self::ALSO_ELSEWHERE);
        }

        return $banner;
    }

    /** @param array<string, string> $fileNames */
    private function letGoOf(array $fileNames): void
    {
        foreach (array_unique($fileNames) as $fileName) {
            BannerFileHolders::hold(fileName: $fileName) || $this->delete(filePath: self::DIRECTORY . $fileName);
        }
    }

    private function isAllTheirs(PlatformAdminPrincipal $principal, Banner $banner): bool
    {
        return $this->bannerMarkets->mayChange(promotion: $banner)
            && array_diff(StorefrontVisibility::reachOf(entityType: StorefrontVisibility::BANNER, entityId: $banner->id), $principal->markets) === [];
    }

    private function ofTheSite(): Builder
    {
        return Banner::query()->where('theme', theme_root_path())->where('banner_type', '!=', ThemeBannerLink::THEME_BANNER_TYPE);
    }

    /** @return array<string, mixed> */
    private function described(PlatformAdminPrincipal $principal, Banner $banner): array
    {
        return [
            'id' => (int) $banner->id,
            'place' => (string) $banner->banner_type,
            'state' => self::stateOf(banner: $banner),
            'title' => $banner->title,
            'sub_title' => $banner->sub_title,
            'button_text' => $banner->button_text,
            'url' => $banner->url,
            'picture' => getStorageImages(path: $banner->photo_full_url, type: 'backend-banner'),
            'mobile_picture' => $banner->mobile_photo ? getStorageImages(path: $banner->mobile_photo_full_url, type: 'backend-banner') : null,
            'may_change' => $this->isAllTheirs(principal: $principal, banner: $banner),
        ];
    }

    private static function stateOf(Banner $banner): string
    {
        return (int) $banner->published === 1 ? 'shown' : 'hidden';
    }
}
