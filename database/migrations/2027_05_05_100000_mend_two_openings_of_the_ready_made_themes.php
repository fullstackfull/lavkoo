<?php

use App\Models\ThemeVersion;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\ThemeDelivery;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two of the ready-made themes were mended, and a shop that added them before holds a copy of its own: the opening of the evening theme was taller than a phone
 * and showed the wide picture there, and the ornament between the sections of the quiet theme stood at the side.
 *
 * Only a value that is still the one the theme came with is changed, field by field, in the drafts and in what is published; whatever the shop chose itself
 * stays. A published version gets a new revision, so the apps ask for it again. Going back restores the same fields where they are still as written here.
 */
return new class extends Migration {
    private const WIDE = '/placeholders/wide-forest.webp';

    private const UPRIGHT = '/beauty/fragrance-phone-1080x1350.webp';

    public function up(): void
    {
        $this->mend(
            opening: static fn (object $settings): bool => ($settings->height ?? null) == 720 && self::becomes($settings, 'height_mobile', from: 600, to: 500),
            slide: static function (object $settings): bool {
                if (!empty($settings->image_mobile) || !str_ends_with((string) ($settings->image ?? ''), self::WIDE)) {
                    return false;
                }
                $settings->image_mobile = substr($settings->image, 0, -strlen(self::WIDE)) . self::UPRIGHT;

                return true;
            },
            ornament: static fn (object $settings): bool => self::becomes($settings, 'alignment', from: 'start', to: 'center'),
        );
    }

    public function down(): void
    {
        $this->mend(
            opening: static fn (object $settings): bool => ($settings->height ?? null) == 720 && self::becomes($settings, 'height_mobile', from: 500, to: 600),
            slide: static function (object $settings): bool {
                if (!str_ends_with((string) ($settings->image ?? ''), self::WIDE) || !str_ends_with((string) ($settings->image_mobile ?? ''), self::UPRIGHT)) {
                    return false;
                }
                unset($settings->image_mobile);

                return true;
            },
            ornament: static fn (object $settings): bool => self::becomes($settings, 'alignment', from: 'center', to: 'start'),
        );
    }

    private static function becomes(object $settings, string $field, int|string $from, int|string $to): bool
    {
        if (($settings->{$field} ?? null) != $from) {
            return false;
        }
        $settings->{$field} = $to;

        return true;
    }

    private function mend(callable $opening, callable $slide, callable $ornament): void
    {
        foreach (['theme_versions', 'theme_sections', 'theme_blocks'] as $table) {
            if (!Schema::hasTable($table)) {
                return;
            }
        }

        $published = [];
        foreach (DB::table('theme_versions')->whereNotNull('settings')->get(['id', 'status', 'settings']) as $version) {
            $look = json_decode($version->settings)->experience->preset ?? null;
            $changed = match ($look) {
                'forest' => $this->mendTheOpening(version: $version->id, opening: $opening, slide: $slide),
                'pure_ivory' => $this->writeSections(rewritten: $this->rewritten(
                    rows: DB::table('theme_sections')->where(['theme_version_id' => $version->id, 'page' => 'home', 'type' => 'divider'])->get(['id', 'settings']),
                    change: static fn (object $settings): bool => [$settings->style ?? null, $settings->tone ?? null, (int) ($settings->length ?? 0)] === ['ornament', 'accent', 30] && $ornament($settings),
                )),
                default => false,
            };
            if ($changed && $version->status === 'published') {
                $published[] = $version->id;
            }
        }

        ThemeVersion::query()->whereIn('id', $published)->get()->each(static fn (ThemeVersion $version) => app(ThemeDelivery::class)->stampVersion($version));
        if ($published !== []) {
            app(StorefrontThemeRenderer::class)->flush();
            app(ThemeDelivery::class)->flush();
        }
    }

    private function mendTheOpening(int $version, callable $opening, callable $slide): bool
    {
        $sections = DB::table('theme_sections')->where(['theme_version_id' => $version, 'page' => 'home', 'type' => 'hero_banner'])->get(['id', 'settings'])
            ->filter(static fn (object $section): bool => (json_decode((string) $section->settings)->hero_style ?? null) === 'immersive');
        $slides = DB::table('theme_blocks')->whereIn('theme_section_id', $sections->pluck('id'))->where('type', 'slide')->get(['id', 'settings']);
        $lower = $this->writeSections(rewritten: $this->rewritten(rows: $sections, change: $opening));
        $upright = $this->rewritten(rows: $slides, change: $slide);
        foreach ($upright as $id => $settings) {
            DB::table('theme_blocks')->where('id', $id)->update(['settings' => $settings, 'updated_at' => now()]);
        }

        return $lower || $upright !== [];
    }

    /** @param array<int, string> $rewritten */
    private function writeSections(array $rewritten): bool
    {
        foreach ($rewritten as $id => $settings) {
            DB::table('theme_sections')->where('id', $id)->update(['settings' => $settings, 'updated_at' => now()]);
        }

        return $rewritten !== [];
    }

    /** @return array<int, string> the settings of the rows that change, by the number of the row */
    private function rewritten(iterable $rows, callable $change): array
    {
        $rewritten = [];
        foreach ($rows as $row) {
            $settings = json_decode((string) $row->settings);
            if (is_object($settings) && $change($settings)) {
                $rewritten[$row->id] = json_encode($settings);
            }
        }

        return $rewritten;
    }
};
