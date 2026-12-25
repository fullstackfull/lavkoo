<?php

namespace Tests\Support;

use App\Models\Theme;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Theme\Experience\ExperienceContract;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Puts a look and a whole home page on one market of the customer app's world, with products enough to fill it, so that a phone shows a shop and not a spacer.
 * The market's spacer stays the first thing on the page: the app's walk tells the markets apart by its height.
 *
 * The pictures are drawn here, so nobody's photograph is in the repository, and they are served from the folder of the world.
 */
trait DressesTheWorldOfTheCustomerApp
{
    /** Set to a preset's name by whoever serves a world to look at. Unset, the world is the plain one its tests describe. */
    public const LOOK = 'SERVED_WORLD_LOOK';

    /** @var array<string, array{0: int, 1: int, 2: int}> the ground of each picture */
    private const GROUNDS = ['sand' => [236, 224, 206], 'mint' => [214, 230, 220], 'blush' => [240, 219, 221], 'ivory' => [240, 236, 224]];

    private function dressTheMarket(string $market, string $preset): void
    {
        $this->addTheWordsAndPicturesOfTheShelves();
        $this->fillTheShelvesOf(market: $market);

        $theme = Theme::query()->where('storefront_country', $market)->firstOrFail();
        $version = ThemeVersion::query()->where('theme_id', $theme->id)->firstOrFail();
        $version->update(['settings' => ['experience' => ['engine' => ExperienceContract::ENGINE_SIGNATURE, 'preset' => $preset, 'motion' => ['celebration' => true]]]]);

        $slide = static fn (string $picture, string $title, string $subtitle): array => [
            'image' => "/storage/banner/{$picture}.png", 'eyebrow' => 'لافكو', 'title' => $title, 'subtitle' => $subtitle, 'link' => '/products', 'button_text' => 'تسوّق الآن',
        ];
        $this->giveSection(version: $version, type: 'hero_banner', settings: ['height' => 560], blocks: ['slide' => [
            $slide('one', 'جمال منتقى... عناية أرقى.', 'مختارات من العناية والجمال، في مكان واحد.'),
            $slide('two', 'طقوس يومية هادئة', 'اختر ما يناسب روتينك.'),
        ]]);
        $this->giveSection(version: $version, type: 'category_grid', settings: ['title' => 'تسوّق حسب القسم', 'style' => 'tiles', 'limit' => 6]);
        $this->giveSection(version: $version, type: 'product_slider', settings: ['title' => 'منتجات مميزة', 'source' => 'featured', 'style' => 'rail', 'limit' => 8]);
        $this->giveSection(version: $version, type: 'split_banner', blocks: ['split' => [
            ['image' => '/storage/banner/two.png', 'eyebrow' => 'عناية أرقى', 'title' => 'العناية تبدأ بالتفاصيل', 'body' => 'منتجات للبشرة والجسم من علامات متعددة.', 'link' => '/products', 'button_text' => 'تصفّح المجموعة'],
        ]]);
        $this->giveSection(version: $version, type: 'product_slider', settings: ['title' => 'وصل حديثًا', 'source' => 'new_arrival', 'style' => 'grid', 'limit' => 8]);
    }

    /** What the look draws, where the world keeps its uploads. */
    private function drawThePicturesIn(string $folder): void
    {
        $grounds = array_values(self::GROUNDS);
        foreach (range(1, 9) as $number) {
            $this->drawABottle(file: "{$folder}/storage/app/public/product/thumbnail/{$number}.png", width: 480, height: 480, ground: $grounds[$number % 4], tall: $number % 3);
            copy("{$folder}/storage/app/public/product/thumbnail/{$number}.png", $this->placeOf("{$folder}/storage/app/public/product/{$number}.png"));
            copy("{$folder}/storage/app/public/product/thumbnail/{$number}.png", $this->placeOf("{$folder}/storage/app/public/category/{$number}.png"));
        }
        $this->drawABottle(file: "{$folder}/storage/app/public/banner/one.png", width: 1200, height: 800, ground: self::GROUNDS['sand'], tall: 2);
        $this->drawABottle(file: "{$folder}/storage/app/public/banner/two.png", width: 1200, height: 800, ground: self::GROUNDS['mint'], tall: 1);
    }

    private function addTheWordsAndPicturesOfTheShelves(): void
    {
        foreach (['icon', 'icon_storage_type'] as $column) {
            if (!Schema::hasColumn('categories', $column)) {
                Schema::table('categories', static fn (Blueprint $table) => $table->string($column)->nullable());
            }
        }
    }

    private function fillTheShelvesOf(string $market): void
    {
        $products = ['سيروم مرطب للوجه', 'كريم ليلي غني', 'لوشن يومي للجسم بخلاصة اللوز وزبدة الشيا للبشرة الجافة', 'قطرات نباتية للشعر', 'ماء عطر مسائي', 'بلسم مهدئ', 'ماسك الطين', 'جل منظف'];
        $like = (array) DB::table('products')->where('storefront_country', $market)->first();
        $picture = static fn (int $number): array => [
            'thumbnail' => "{$number}.png", 'thumbnail_storage_type' => 'public', 'images' => json_encode([['image_name' => "{$number}.png", 'storage' => 'public']]),
        ];

        DB::table('products')->where('id', $like['id'])->update($picture(9) + ['featured' => 1, 'details' => '<p>نص تجريبي لبيئة الاختبار المعزولة.</p>']);
        foreach ($products as $index => $name) {
            $number = $index + 1;
            DB::table('products')->insert($picture($number) + [
                'id' => 100 + $number, 'name' => $name, 'slug' => "shelf-{$number}", 'code' => "SKU-{$number}", 'unit_price' => 35 + 12 * $number, 'featured' => 1, 'featured_status' => 1,
                'discount' => $number % 3 === 0 ? 15 : 0, 'discount_type' => 'percent', 'details' => '<p>نص تجريبي لبيئة الاختبار المعزولة.</p>',
            ] + $like);
        }
        foreach (['العناية بالبشرة', 'العناية بالشعر', 'المكياج', 'العطور', 'العناية الشخصية', 'الأم والطفل'] as $index => $name) {
            DB::table('categories')->insert([
                'name' => $name, 'slug' => 'category-' . ($index + 1), 'parent_id' => 0, 'position' => 0, 'home_status' => 1, 'priority' => $index + 1,
                'icon' => ($index + 1) . '.png', 'icon_storage_type' => 'public', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, array<int, array<string, mixed>>>  $blocks  by type
     */
    private function giveSection(ThemeVersion $version, string $type, array $settings = [], array $blocks = []): void
    {
        $section = ThemeSection::query()->create([
            'theme_version_id' => $version->id, 'uuid' => (string) Str::uuid(), 'page' => 'home', 'type' => $type, 'is_visible' => true, 'settings' => $settings,
            'sort_order' => 1 + (int) ThemeSection::query()->where('theme_version_id', $version->id)->max('sort_order'),
        ]);
        foreach ($blocks as $kind => $cards) {
            foreach ($cards as $order => $card) {
                ThemeBlock::query()->create(['theme_section_id' => $section->id, 'type' => $kind, 'sort_order' => $order, 'is_visible' => true, 'settings' => $card]);
            }
        }
    }

    private function placeOf(string $file): string
    {
        is_dir(dirname($file)) || mkdir(dirname($file), 0700, true);

        return $file;
    }

    /** @param array{0: int, 1: int, 2: int} $ground */
    private function drawABottle(string $file, int $width, int $height, array $ground, int $tall): void
    {
        $picture = imagecreatetruecolor($width, $height);
        for ($row = 0; $row < $height; $row++) {
            $light = (int) (14 * $row / $height);
            imageline($picture, 0, $row, $width, $row, imagecolorallocate($picture, $ground[0] - $light, $ground[1] - $light, $ground[2] - $light));
        }
        $side = (int) ($height * 0.17);
        [$left, $right, $foot] = [intdiv($width, 2) - $side, intdiv($width, 2) + $side, (int) ($height * 0.84)];
        $shoulder = (int) ($height * (0.5 - 0.08 * $tall));
        imagefilledellipse($picture, intdiv($width, 2), $foot, $side * 3, intdiv($side, 2), imagecolorallocate($picture, $ground[0] - 34, $ground[1] - 34, $ground[2] - 34));
        imagefilledrectangle($picture, $left, $shoulder, $right, $foot, imagecolorallocate($picture, 201, 167, 126));
        imagefilledrectangle($picture, $left + 6, $shoulder, $left + 26, $foot, imagecolorallocate($picture, 224, 198, 164));
        imagefilledrectangle($picture, $left + intdiv($side, 2), $shoulder - intdiv($side, 2), $right - intdiv($side, 2), $shoulder, imagecolorallocate($picture, 5, 53, 34));
        imagefilledrectangle($picture, $left + 34, $shoulder + $side, $right - 18, $shoulder + intdiv($side * 9, 5), imagecolorallocate($picture, 247, 244, 234));
        imagepng($picture, $this->placeOf($file));
        imagedestroy($picture);
    }
}
