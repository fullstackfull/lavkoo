<?php

namespace Tests\Feature\Theme;

use App\Models\Category;
use App\Models\Product;
use App\Services\Storefront\StorefrontContext;
use App\Services\Theme\Components\CommonFields;
use App\Services\Theme\Components\ComponentSamples;
use App\Services\Theme\MainMenu;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\SectionVisibility;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\ViewerContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** A setting the merchant is offered in the theme editor changes what the website draws. */
class EverySettingOfASectionAndOfItsCardsIsDrawnTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private const BEFORE_ITS_CARDS_ARE_SHOWN = ['trending_searches' => ['terms_from' => 'written']];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildStaffPromotionTables();
        $this->runStaffScopeMigration();
        $this->primeTaxSystemCache();
        $this->buildThemeWorld();
        Schema::dropIfExists('product_collections');
        Schema::create('product_collections', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->boolean('status')->default(true);
            $table->json('rules')->nullable();
            $table->string('sort_by')->nullable();
            $table->json('merchandising')->nullable();
            $table->timestamps();
        });
        Schema::create('product_metrics', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
        });
        DB::table('product_collections')->insert(['id' => 1, 'name' => 'Gifts', 'slug' => 'gifts', 'rules' => '[]', 'sort_by' => 'newest']);
        Schema::create('currencies', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('symbol');
            $table->string('code');
            $table->decimal('exchange_rate', 14, 6)->default(1);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        DB::table('currencies')->insert(['id' => 1, 'name' => 'Riyal', 'symbol' => 'SR', 'code' => 'SAR']);
        config()->set('app.system_default_currency', 1);
        DB::table('business_settings')->updateOrInsert(['type' => 'system_default_currency'], ['value' => json_encode(1)]);
        DB::table('categories')->insert(['id' => 11, 'name' => 'Skin', 'position' => 0, 'parent_id' => 0]);
        DB::table('categories')->insert(['id' => 12, 'name' => 'Lips', 'position' => 0, 'parent_id' => 0]);
        $this->insertStaffProduct(id: 21, country: 'SA', extra: ['name' => 'Rose cream', 'category_id' => 11, 'brand_id' => 1, 'category_ids' => '[{"id":"11","position":1}]']);
        $this->insertStaffProduct(id: 22, country: 'SA', extra: ['name' => 'Amber oil', 'category_id' => 12]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('product_collections');
        Schema::dropIfExists('product_metrics');
        Schema::dropIfExists('currencies');
        $this->dropThemeWorld();
        $this->rollBackStaffScopeMigration();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_every_setting_of_every_card_changes_the_page(): void
    {
        $registry = app(SectionRegistry::class);
        $silent = [];
        foreach (array_keys($registry->blockTypes()) as $card) {
            $homes = array_filter(array_keys($registry->types()), static fn (string $type): bool => in_array($card, $registry->blockTypesFor($type), true));
            foreach ($registry->blockSchemaFor($card) as $key => $field) {
                foreach ($homes as $type) {
                    $before = $this->needed($registry->blockSchemaFor($card), $field);
                    foreach ($this->othersOf($field) as $value) {
                        if ($this->page($type, self::BEFORE_ITS_CARDS_ARE_SHOWN[$type] ?? [], [$card => $before]) !== $this->page($type, self::BEFORE_ITS_CARDS_ARE_SHOWN[$type] ?? [], [$card => [$key => $value] + $before])) {
                            continue 3;
                        }
                    }
                }
                $silent[] = "{$card} / {$key} ({$field['type']}) in " . implode(',', $homes);
            }
        }
        $this->assertSame(['look_point / title (text) in shop_the_look'], $silent, 'only the name a merchant gives a point for the list in the editor is not drawn, and the editor says so');
    }

    public function test_every_setting_all_sections_have_changes_the_page(): void
    {
        $silent = [];
        foreach (CommonFields::schema() as $key => $field) {
            $before = $this->needed(CommonFields::schema(), $field);
            foreach ($this->othersOf($field) as $value) {
                if ($this->page('content_columns', $before) !== $this->page('content_columns', [$key => $value] + $before)) {
                    continue 2;
                }
            }
            $silent[] = "{$key} ({$field['type']})";
        }
        $this->assertSame(['markets (markets)', 'only_brands (resource)', 'only_departments (resource)'], $silent, 'these decide whether the section stands on the page at all');
    }

    public function test_a_section_kept_for_a_market_stands_in_that_market_alone(): void
    {
        $stands = static fn (array $markets): bool => app(SectionVisibility::class)->passes(section: ['settings' => ['markets' => $markets]], viewer: new ViewerContext(platform: ViewerContext::PLATFORM_APP));
        $here = StorefrontContext::current()->storefront;

        $this->assertTrue($stands([]));
        $this->assertTrue($stands([$here]));
        $this->assertFalse($stands(array_values(array_diff(CommonFields::schema()['markets']['options'], [$here]))));
    }

    /** What has to be chosen before the setting is offered at all. */
    private function needed(array $schema, array $field): array
    {
        $needed = [];
        foreach ($field['depends_on'] ?? [] as $key => $values) {
            $needed += [$key => is_array($values) ? $values[0] : $values] + $this->needed($schema, $schema[$key] ?? []);
        }

        return $needed;
    }

    /** @return list<mixed> */
    private function othersOf(array $field): array
    {
        return match ($field['type']) {
            'text', 'textarea' => ['Words of the merchant'],
            'richtext' => ['<p>Words of the merchant</p>'],
            'image' => [ComponentSamples::picture('dropper')],
            'link' => ['/a-place-of-the-shop'],
            'color' => ['#123456'],
            'boolean' => [!($field['default'] ?? false)],
            'number' => [$field['max'] ?? 7, $field['min'] ?? 1],
            'focal' => ['10,20'],
            'datetime' => [now()->addDays(9)->format('Y-m-d\TH:i'), now()->subDay()->format('Y-m-d\TH:i')],
            'select' => $field['options'],
            'resource' => ($field['resource'] ?? null) === 'product' ? [21, 22] : [11, 12, 1],
            'source' => $field['options'],
            default => ['1'],
        };
    }

    private function page(string $type, array $settings = [], array $ofCards = []): string
    {
        $section = app(ComponentSamples::class)->section(type: $type, settings: $settings, ofCards: $ofCards);

        if (!in_array('home', app(SectionRegistry::class)->types()[$type]['pages'], true)) {
            request()->attributes->remove('theme.product_signs');
            $this->partialMock(StorefrontThemeRenderer::class, static fn (MockInterface $renderer) => $renderer->shouldReceive('sectionsFor')->andReturn([$section]));

            return $type === 'footer_columns'
                ? view('theme-sections.footer')->render()
                : view('theme-sections.header')->render() . $this->menuOfTheWebsite() . $this->signsOnTheCards();
        }

        return view('theme-sections.home', ['__pageSlug' => 'home', '__sections' => [$section]])->render();
    }

    /** Two parts lifted out of the header itself. */
    private function menuOfTheWebsite(): string
    {
        $header = file_get_contents(resource_path('themes/default/layouts/front-end/partials/_header.blade.php'));
        $part = static fn (string $from, string $to): string => $from . Str::before(Str::after($header, $from), $to);
        $departments = Category::query()->get()->each(static fn (Category $department) => $department->forceFill(['slug' => "department-{$department->id}"])->setRelation('childes', collect())->setRelation('translations', collect()));

        return Blade::render(
            $part(from: '@foreach($mainMenu->linksInTheBar()', to: "@if(getWebConfig(name: 'product_brand'))") . $part(from: '<ul class="category-menu">', to: '<li class="text-center">'),
            ['categories' => $departments, 'mainMenu' => app(MainMenu::class)],
        );
    }

    private function signsOnTheCards(): string
    {
        return Product::query()->withoutGlobalScopes()->get()
            ->map(static fn (Product $product): string => $product->id . view('theme-sections.partials.product-signs', ['product' => $product])->render())
            ->implode('');
    }
}
