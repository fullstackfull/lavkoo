<?php

namespace App\Services\Theme\Studio;

use App\Models\ThemeAsset;
use App\Models\ThemeSection;
use App\Services\Theme\Components\ComponentSamples;
use App\Services\Theme\Components\ContainerAreas;
use App\Services\Theme\ThemeAssetService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Tells a picture that came with the themes from one of the shop's own. A picture is known by the folder it is served from, and a copy among the pictures of a
 * theme by its bytes, or by the picture it was cropped from: never by its name or its words, which anybody may change.
 */
final class DemoPictures
{
    public const FOLDERS = [ReadyPictures::FOLDER, ComponentSamples::FOLDER];

    private const OWN = '~theme-assets/\d+/[A-Za-z0-9._-]+~';

    /** @var array<int, array<int, string>>|null the files that came with the themes, by their weight */
    private ?array $register = null;

    public function __construct(private readonly ThemeAssetService $files)
    {
    }

    public static function cameWithATheme(string $address): bool
    {
        return array_filter(self::FOLDERS, static fn (string $folder): bool => str_contains($address, $folder)) !== [];
    }

    public function isCopy(ThemeAsset $asset): bool
    {
        if ($asset->isFilm()) {
            return false;
        }
        $original = $this->files->remembersOriginals() ? $asset->original : null;

        return $original !== null ? $this->isCopy($original) : $this->holdsTheSameAsOneOfThem($asset);
    }

    /** @return array<int, string> the names of the files of a theme that are copies of a demonstration picture */
    public function copiesIn(int $themeId): array
    {
        return ThemeAsset::query()->where('theme_id', $themeId)->with($this->files->remembersOriginals() ? ['original'] : [])->get()
            ->filter($this->isCopy(...))->map(static fn (ThemeAsset $asset): string => basename($asset->path))->values()->all();
    }

    /**
     * @param  Collection<int, ThemeSection>  $sections  with their blocks
     * @return array<int, int> how many demonstration pictures each section shows, by the id of the section and only where there is one
     */
    public function shownIn(Collection $sections): array
    {
        $shown = $sections->mapWithKeys(fn (ThemeSection $section): array => [$section->id => $this->picturesOf($section)]);
        $own = $shown->flatten()->map(static fn (string $address): ?string => preg_match(self::OWN, $address, $found) === 1 ? $found[0] : null)->filter()->unique();
        $copies = $own->isEmpty() ? [] : ThemeAsset::query()->whereIn('path', $own)->get()->filter($this->isCopy(...))->pluck('path')->all();

        return $shown->map(static fn (array $addresses): int => count(array_filter(
            $addresses,
            static fn (string $address): bool => self::cameWithATheme($address) || (preg_match(self::OWN, $address, $found) === 1 && in_array($found[0], $copies, true)),
        )))->filter()->all();
    }

    /** @return array<int, string> every address of a picture that a section and the cards that are visible in it are filled with */
    private function picturesOf(ThemeSection $section): array
    {
        $found = [];
        $settings = [$section->settings ?? [], ...ContainerAreas::visibleBlocks(section: $section)->map(static fn ($block): array => $block->settings ?? [])->all()];
        array_walk_recursive($settings, static function (mixed $value) use (&$found): void {
            if (is_string($value) && (self::cameWithATheme($value) || preg_match(self::OWN, $value) === 1)) {
                $found[] = $value;
            }
        });

        return array_values(array_unique($found));
    }

    private function holdsTheSameAsOneOfThem(ThemeAsset $asset): bool
    {
        $alike = $this->register()[$asset->size_bytes] ?? [];
        $disk = Storage::disk($asset->disk);

        return $alike !== [] && $disk->exists($asset->path) && in_array(md5((string) $disk->get($asset->path)), array_map(md5_file(...), $alike), true);
    }

    /** @return array<int, array<int, string>> */
    private function register(): array
    {
        if ($this->register === null) {
            $this->register = [];
            foreach (self::FOLDERS as $folder) {
                foreach (glob(base_path(ltrim($folder, '/')) . '*.webp') ?: [] as $file) {
                    $this->register[(int) filesize($file)][] = $file;
                }
            }
        }

        return $this->register;
    }
}
