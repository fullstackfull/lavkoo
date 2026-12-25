<?php

/**
 * The server's side of the acceptance run, for an isolated test database only.
 *
 *   php tests/Browser/theme-builder/shop.php prepare          an empty draft of a theme of its own, and which theme the test shop shows now
 *   php tests/Browser/theme-builder/shop.php complete         a whole ready-made theme as a draft of its own, for the look that all pages wear
 *   php tests/Browser/theme-builder/shop.php others THEME     a fingerprint of everything that belongs to any other theme
 *   php tests/Browser/theme-builder/shop.php versions THEME   its versions, oldest first
 *   php tests/Browser/theme-builder/shop.php second THEME     publishes another version of it, with one section on its home
 *   php tests/Browser/theme-builder/shop.php seen COOKIE      the visitor of that cookie has looked at some products
 *   php tests/Browser/theme-builder/shop.php product          a product that is sold and has a review, for looking at its page
 *   php tests/Browser/theme-builder/shop.php show THEME       that theme is the one the test shop shows
 */

use App\Models\Theme;
use App\Models\ThemeVersion;
use App\Services\Analytics\AnalyticsEvent;
use App\Services\Theme\Starters\StarterThemeLibrary;
use App\Services\Theme\ThemeManager;
use App\Services\Theme\ThemePortabilityService;
use App\Services\Theme\StorefrontThemeResolver;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\DB;

require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if ($app->environment('production', 'live') || preg_match('/(test|studio|local|dev|_ci)/i', DB::getDatabaseName()) !== 1) {
    exit('This is not a test database: ' . DB::getDatabaseName() . PHP_EOL);
}

$theme = isset($argv[2]) && $argv[1] !== 'seen' ? Theme::query()->findOrFail((int) $argv[2]) : null;

echo json_encode(match ($argv[1] ?? '') {
    'prepare' => (static function (): array {
        $shown = app(StorefrontThemeResolver::class)->themeOf(storefront: 'SA')?->id;
        $whole = app(StarterThemeLibrary::class)->payload('signature_glass');
        // One section stands on its home, so that the first one added has something to be moved past.
        $payload = ['sections' => [['page' => 'home', 'type' => 'spacer', 'settings' => ['height' => 24], 'blocks' => []]], 'pages' => []] + $whole;
        $payload['theme']['name'] = 'Builder acceptance ' . now()->format('Y-m-d H:i');
        $made = app(ThemePortabilityService::class)->import(payload: $payload, adminId: 1, storefront: 'SA');

        return ['theme' => $made['theme']->id, 'version' => $made['version']->id, 'shown' => $shown];
    })(),
    'complete' => (static function (): array {
        $payload = app(StarterThemeLibrary::class)->payload('signature_glass');
        $payload['theme']['name'] = 'Look acceptance ' . now()->format('Y-m-d H:i');
        $made = app(ThemePortabilityService::class)->import(payload: $payload, adminId: 1, storefront: 'SA');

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
    'show' => ['shown' => app(ThemeManager::class)->activate(theme: $theme)->id],
}, JSON_THROW_ON_ERROR), PHP_EOL;
