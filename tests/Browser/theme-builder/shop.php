<?php

/**
 * The server's side of the acceptance run, for an isolated test database only. STUDIO_MARKET names the market whose shop it is done in; SA without one.
 *
 *   php tests/Browser/theme-builder/shop.php prepare          an empty draft of a theme of its own, and which theme the test shop shows now
 *   php tests/Browser/theme-builder/shop.php complete NAME    a whole ready-made theme as a draft of its own, for the look that all pages wear; signature_glass without a name
 *   php tests/Browser/theme-builder/shop.php others THEME     a fingerprint of everything that belongs to any other theme
 *   php tests/Browser/theme-builder/shop.php versions THEME   its versions, oldest first
 *   php tests/Browser/theme-builder/shop.php second THEME     publishes another version of it, with one section on its home
 *   php tests/Browser/theme-builder/shop.php seen COOKIE      the visitor of that cookie has looked at some products
 *   php tests/Browser/theme-builder/shop.php product          a product that is sold and has a review, for looking at its page
 *   php tests/Browser/theme-builder/shop.php show THEME       that theme is the one the test shop shows
 *   php tests/Browser/theme-builder/shop.php draft THEME      its newest draft, made when there is none
 *   php tests/Browser/theme-builder/shop.php planned THEME    the moment a version of it is to be published
 *   php tests/Browser/theme-builder/shop.php due THEME        that moment has come, and the clock of the server has struck; nothing is done while a version of another theme is due
 *   php tests/Browser/theme-builder/shop.php blank NAME PAGE  a ready-made theme as a draft whose one page is still empty, and what is to be composed on it
 *   php tests/Browser/theme-builder/shop.php composed VERSION NAME PAGE [AFTER]   how the page somebody composed differs from the ready-made one
 */

use App\Models\Theme;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Analytics\AnalyticsEvent;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\Starters\StarterThemeLibrary;
use App\Services\Theme\ThemeManager;
use App\Services\Theme\ThemePortabilityService;
use App\Services\Theme\StorefrontThemeResolver;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if ($app->environment('production', 'live') || (preg_match('/(test|studio|local|dev|_ci)/i', DB::getDatabaseName()) !== 1 && getenv('LAVKOO_TEST_WORLD') !== DB::getDatabaseName())) {
    exit('This is not a test database: ' . DB::getDatabaseName() . PHP_EOL);
}

$theme = isset($argv[2]) && !in_array($argv[1], ['complete', 'seen', 'blank', 'composed'], true) ? Theme::query()->findOrFail((int) $argv[2]) : null;

$market = getenv('STUDIO_MARKET') ?: 'SA';

$pageOf = static fn (string $name, string $page): array => array_values(array_filter(app(StarterThemeLibrary::class)->payload($name)['sections'], static fn (array $section): bool => $section['page'] === $page));
$plain = static function (array $sections): array {
    $registry = app(SectionRegistry::class);

    return array_map(static fn (array $section): array => [
        'type' => $section['type'], 'settings' => $registry->normalizeSettings($section['type'], $section['settings']),
        'cards' => array_map(static fn (array $card): array => [$card['type'], $registry->normalizeBlockSettings($card['type'], $card['settings'])], $section['blocks']),
    ], $sections);
};

echo json_encode(match ($argv[1] ?? '') {
    'prepare' => (static function () use ($market): array {
        $shown = app(StorefrontThemeResolver::class)->themeOf(storefront: $market)?->id;
        $whole = app(StarterThemeLibrary::class)->payload('signature_glass');
        // One section stands on its home, so that the first one added has something to be moved past.
        $payload = ['sections' => [['page' => 'home', 'type' => 'spacer', 'settings' => ['height' => 24], 'blocks' => []]], 'pages' => []] + $whole;
        $payload['theme']['name'] = 'Builder acceptance ' . now()->format('Y-m-d H:i');
        $made = app(ThemePortabilityService::class)->import(payload: $payload, adminId: 1, storefront: $market);

        return ['theme' => $made['theme']->id, 'version' => $made['version']->id, 'shown' => $shown];
    })(),
    'complete' => (static function () use ($argv, $market): array {
        $payload = app(StarterThemeLibrary::class)->payload($argv[2] ?? 'signature_glass');
        $payload['theme']['name'] = 'Look acceptance ' . now()->format('Y-m-d H:i');
        $made = app(ThemePortabilityService::class)->import(payload: $payload, adminId: 1, storefront: $market);

        return ['theme' => $made['theme']->id, 'version' => $made['version']->id];
    })(),
    'others' => (static function () use ($theme): array {
        $versions = DB::table('theme_versions')->where('theme_id', '!=', $theme->id)->orderBy('id')->get();
        $sections = DB::table('theme_sections')->whereIn('theme_version_id', $versions->pluck('id'))->orderBy('id')->get();
        $cards = DB::table('theme_blocks')->whereIn('theme_section_id', $sections->pluck('id'))->orderBy('id')->get();
        $pages = DB::table('experience_pages')->where('theme_id', '!=', $theme->id)->orderBy('id')->get();
        $themes = DB::table('themes')->where('id', '!=', $theme->id)->orderBy('id')->get(['id', 'name', 'slug']);

        return ['versions' => $versions->count(), 'sections' => $sections->count(), 'cards' => $cards->count(),
            'sum' => hash('sha256', json_encode([$themes, $versions, $sections, $cards, $pages]))];
    })(),
    'versions' => ThemeVersion::query()->where('theme_id', $theme->id)->orderBy('id')->get(['id', 'status', 'label'])->all(),
    'second' => (static function () use ($theme): array {
        $payload = app(ThemePortabilityService::class)->export(ThemeVersion::query()->where('theme_id', $theme->id)->where('status', 'published')->firstOrFail());
        $next = ThemeVersion::query()->create(['theme_id' => $theme->id, 'status' => ThemeVersion::STATUS_DRAFT, 'label' => 'Second', 'settings' => $payload['settings'] ?? []]);
        $next->sections()->create(['page' => 'home', 'type' => 'spacer', 'sort_order' => 1, 'is_visible' => true, 'settings' => ['height' => 60]]);
        app(ThemeManager::class)->publish(version: $next, changeNote: 'Second');

        return ['version' => $next->id];
    })(),
    'seen' => (static function () use ($argv): array {
        $visitor = CookieValuePrefix::remove(app('encrypter')->decrypt($argv[2], false));
        $products = DB::table('products')->where('status', 1)->where('request_status', 1)->orderBy('id')->limit(24)->pluck('id');
        DB::table('analytics_events')->where('visitor_id', $visitor)->delete();
        DB::table('analytics_events')->insert($products->map(static fn (int $id): array => [
            'name' => AnalyticsEvent::PRODUCT_VIEWED, 'visitor_id' => $visitor, 'entity_type' => 'product', 'entity_id' => (string) $id, 'occurred_at' => now(),
        ])->all());

        return ['seen' => $products->count()];
    })(),
    'product' => ['slug' => DB::table('products')->where('status', 1)->where('request_status', 1)
        ->whereIn('id', DB::table('reviews')->where('status', 1)->select('product_id'))->orderBy('id')->value('slug')],
    'blank' => (static function () use ($argv, $pageOf, $market): array {
        $payload = app(StarterThemeLibrary::class)->payload($argv[2]);
        $payload['sections'] = array_values(array_filter($payload['sections'], static fn (array $section): bool => $section['page'] !== $argv[3]));
        $payload['theme']['name'] = 'Composed by hand ' . now()->format('Y-m-d H:i');
        $made = app(ThemePortabilityService::class)->import(payload: $payload, adminId: 1, storefront: $market);

        return ['theme' => $made['theme']->id, 'version' => $made['version']->id, 'sections' => $pageOf($argv[2], $argv[3])];
    })(),
    'composed' => (static function () use ($argv, $pageOf, $plain): array {
        $made = ThemeSection::query()->with('blocks')->where('theme_version_id', (int) $argv[2])->where('page', $argv[4])->orderBy('sort_order')->get()
            ->map(static fn (ThemeSection $section): array => ['type' => $section->type, 'settings' => (array) $section->settings,
                'blocks' => $section->blocks->map(static fn (ThemeBlock $card): array => ['type' => $card->type, 'settings' => (array) $card->settings])->all()])->all();
        $wanted = array_slice($plain($pageOf($argv[3], $argv[4])), (int) ($argv[5] ?? 0));
        $differs = [];
        $same = static fn (mixed $one, mixed $two): int => $one == $two || (is_string($one) && is_string($two) && preg_replace('#^https?://[^/]+#', '', $one) === $two) ? 0 : 1;
        foreach ($plain($made) as $place => $section) {
            $other = $wanted[$place] ?? ['type' => 'nothing', 'settings' => [], 'cards' => []];
            $cards = [];
            foreach ($section['cards'] as $number => $card) {
                $cards[$number] = array_udiff_assoc($card[1], $other['cards'][$number][1] ?? [], $same);
            }
            $apart = array_filter([
                'type' => $section['type'] === $other['type'] ? null : $other['type'], 'settings' => array_udiff_assoc($section['settings'], $other['settings'], $same),
                'cards' => array_filter($cards), 'count' => count($section['cards']) === count($other['cards']) ? null : [count($section['cards']), count($other['cards'])],
            ]);
            if ($apart !== []) {
                $differs[] = ($place + 1) . " {$section['type']}: " . json_encode($apart, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }

        return ['sections' => count($made), 'wanted' => count($wanted), 'differs' => $differs];
    })(),
    'draft' => (static function () use ($theme): array {
        $source = ThemeVersion::query()->where('theme_id', $theme->id)->orderByDesc('id')->firstOrFail();
        $draft = $source->status === ThemeVersion::STATUS_DRAFT ? $source : app(ThemeManager::class)->createDraftFrom(source: $source, label: 'Planned');

        return ['version' => $draft->id];
    })(),
    'planned' => ['at' => (string) ThemeVersion::query()->where('theme_id', $theme->id)->whereNotNull('publish_at')->value('publish_at')],
    'due' => (static function () use ($theme): array {
        ThemeVersion::query()->where('theme_id', $theme->id)->whereNotNull('publish_at')->update(['publish_at' => now()->subMinute()]);
        $strangers = ThemeVersion::dueToPublish()->where('theme_id', '!=', $theme->id)->count();
        if ($strangers === 0) {
            Artisan::call('theme:publish-due');
        }

        return ['strangers' => $strangers, 'said' => trim(Artisan::output()), 'versions' => ThemeVersion::query()->where('theme_id', $theme->id)->orderBy('id')->get(['id', 'status'])->all()];
    })(),
    'show' => ['shown' => app(ThemeManager::class)->activate(theme: $theme)->id],
}, JSON_THROW_ON_ERROR), PHP_EOL;
