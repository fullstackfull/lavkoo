<?php

/**
 * What the acceptance run goes over: every component, every setting it offers and every kind of card, with rows of the test shop to choose from.
 *
 *   php tests/Browser/theme-builder/schema.php > schema.json
 */

use App\Services\Theme\Components\ComponentLibrary;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\ShopScreens;
use App\Services\Theme\StorefrontThemeResolver;
use App\Models\ThemeVersion;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$registry = app(SectionRegistry::class);
$rows = static fn (string $table, array $where = []): array => DB::table($table)->where($where)->orderBy('id')->limit(12)->pluck('id')->all();
$version = ThemeVersion::query()->with('theme')->findOrFail((int) ($argv[1] ?? ThemeVersion::query()->draft()->max('id')));

echo json_encode([
    'version' => $version->id,
    'address' => app(StorefrontThemeResolver::class)->previewAddressOf(version: $version, page: 'home'),
    'common' => $registry->commonSchema(),
    'screens' => ShopScreens::slugs(),
    'sections' => array_map(static fn (array $type, string $key): array => [
        'type' => $key, 'pages' => $type['pages'], 'category' => $type['category'], 'app' => ComponentLibrary::sections()[$key]['app'],
        'own' => $registry->ownSchemaFor($key), 'offered' => array_keys($registry->editableSchemaFor(type: $key, page: $key === ShopScreens::THE_PAGE ? 'shop-products' : $type['pages'][0], hasLook: true)),
        'inTheFooter' => in_array('footer', array_slice($type['pages'], 1), true) ? array_keys($registry->editableSchemaFor(type: $key, page: 'footer', hasLook: true)) : [],
        'cards' => $registry->blockTypesFor($key),
    ], $registry->types(), array_keys($registry->types())),
    'cards' => array_map(static fn (string $kind): array => $registry->blockSchemaFor($kind), array_combine(array_keys($registry->blockTypes()), array_keys($registry->blockTypes()))),
    'products' => DB::table('products')->where('status', 1)->orderBy('id')->limit(8)->pluck('slug')->all(),
    'rows' => [
        'product' => $rows('products', ['status' => 1]), 'category' => $rows('categories', ['position' => 0]), 'brand' => $rows('brands', ['status' => 1]),
        'shop' => $rows('shops'), 'flash_deal' => $rows('flash_deals', ['deal_type' => 'flash_deal']), 'product_collection' => $rows('product_collections'),
        'banner' => $rows('banners', ['published' => 1]),
    ],
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
