<?php

namespace App\Services\Theme\Studio;

use App\Models\Theme;
use App\Models\ThemeAsset;
use App\Models\ThemeBlock;
use App\Models\ThemeSavedPart;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Theme\ThemeAssetService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The pictures of a theme, as the media manager of Theme Studio works with them: looked through, described, cropped into new ones, exchanged for one another
 * in a draft, and removed only when nothing shows them.
 */
final class ThemeMedia
{
    public const PER_PAGE = 48;

    public function __construct(private readonly ThemeAssetService $files, private readonly DemoPictures $demo)
    {
    }

    /** @return array{items: array<int, array<string, mixed>>, more: bool} */
    public function library(Theme $theme, string $search = '', int $page = 1, string $kind = ThemeAssetService::PICTURE): array
    {
        $assets = ThemeAsset::query()->where('theme_id', $theme->id)
            ->when($kind === ThemeAssetService::FILM, static fn (Builder $query) => $query->where('mime_type', 'like', 'video/%'), static fn (Builder $query) => $query->where(static fn (Builder $picture) => $picture->whereNull('mime_type')->orWhere('mime_type', 'not like', 'video/%')))
            ->when($search !== '', static fn (Builder $query) => $query->where('label', 'like', '%' . addcslashes($search, '%_\\') . '%'))
            ->with($this->files->remembersOriginals() ? ['original'] : [])->latest('id')->offset((max(1, $page) - 1) * self::PER_PAGE)->limit(self::PER_PAGE + 1)->get();

        return [
            'items' => $assets->take(self::PER_PAGE)->map($this->described(...))->filter(static fn (array $item): bool => !empty($item['url']))->values()->all(),
            'more' => $assets->count() > self::PER_PAGE,
        ];
    }

    /** @return array{id: int, url: ?string, label: ?string, size: string, type: string, width: ?int, height: ?int, canCrop: bool, isFilm: bool, isDemo: bool, original?: array{id: int, url: ?string, label: ?string}} */
    public function described(ThemeAsset $asset): array
    {
        $size = PictureSizes::of('/' . $asset->path);

        return [
            'id' => $asset->id, 'url' => $asset->url, 'label' => $asset->label, 'size' => $asset->size_for_humans, 'type' => Str::upper(pathinfo($asset->path, PATHINFO_EXTENSION)),
            'width' => $size['width'] ?? null, 'height' => $size['height'] ?? null, 'canCrop' => $size !== null, 'isFilm' => $asset->isFilm(), 'isDemo' => $this->demo->isCopy($asset),
        ] + ($asset->original === null ? [] : ['original' => ['id' => $asset->original->id, 'url' => $asset->original->url, 'label' => $asset->original->label]]);
    }

    public function describe(ThemeAsset $asset, string $words): ThemeAsset
    {
        $asset->update(['label' => Str::limit(trim(strip_tags($words)), 120, '') ?: null]);

        return $asset;
    }

    /** @return array{asset: ?ThemeAsset, error: ?string} */
    public function crop(ThemeAsset $asset, array $part, ?int $adminId): array
    {
        return $this->files->crop(asset: $asset, part: $part, adminId: $adminId);
    }

    /**
     * How many sections, cards, looks and saved parts show a picture, in any version of any theme: a design copied to another market keeps the address of the
     * picture it was made with, and an older version may be published again.
     */
    public function placesOf(ThemeAsset $asset): int
    {
        $holding = static fn (string $column): \Closure => static fn (Builder $query) => $query->where($column, 'like', '%' . addcslashes(basename($asset->path), '%_\\') . '%');

        return ThemeSection::query()->tap($holding('settings'))->count()
            + ThemeBlock::query()->tap($holding('settings'))->count()
            + ThemeVersion::query()->tap($holding('settings'))->count()
            + (Schema::hasTable('theme_saved_parts') ? ThemeSavedPart::query()->tap($holding('sections'))->count() : 0);
    }

    /** @return array{asset: ?ThemeAsset, error: ?string} */
    public function adopt(Theme $theme, string $id, bool $inArabic, ?int $adminId): array
    {
        $ready = ReadyPictures::find(id: $id, inArabic: $inArabic);

        return $ready === null
            ? ['asset' => null, 'error' => 'the_image_was_not_found']
            : $this->files->adopt(theme: $theme, file: ReadyPictures::file($ready['address']), label: $ready['label'], adminId: $adminId);
    }

    /** Why a picture may not be removed, as a key to say it with, and null when it may. */
    public function reasonToKeep(ThemeAsset $asset): ?string
    {
        return match (true) {
            $this->placesOf($asset) > 0 => $asset->isFilm() ? 'this_film_is_still_shown_somewhere_so_it_was_kept' : 'this_picture_is_still_shown_somewhere_so_it_was_kept',
            $this->files->remembersOriginals() && ThemeAsset::query()->where('cropped_from_id', $asset->id)->exists() => 'the_original_of_a_cropped_picture_is_kept',
            default => null,
        };
    }

    /** Removes a picture nothing shows and nothing was cut from. @return bool false when there is a reason to keep it, and then nothing is removed */
    public function remove(ThemeAsset $asset): bool
    {
        return $this->reasonToKeep($asset) === null && $this->files->delete($asset);
    }

    /**
     * Shows the picture of one address wherever a draft shows another. Only the address changes: the place, the crop, the focal point and the words beside it stay.
     *
     * @return int the sections and cards it was changed in
     */
    public function exchange(ThemeVersion $draft, string $old, string $new): int
    {
        $exchanged = static function (mixed $settings) use (&$exchanged, $old, $new): mixed {
            return is_array($settings)
                ? array_map($exchanged, $settings)
                : (is_string($settings) && str_ends_with($settings, $old) ? $new : $settings);
        };

        return DB::transaction(function () use ($draft, $exchanged): int {
            $sections = ThemeSection::query()->with('blocks')->where('theme_version_id', $draft->id)->get();
            $changed = 0;
            foreach ($sections->concat($sections->flatMap->blocks) as $row) {
                $settings = $exchanged($row->settings ?? []);
                if ($settings !== ($row->settings ?? [])) {
                    $row->update(['settings' => $settings]);
                    $changed++;
                }
            }

            return $changed;
        });
    }
}
