<?php

namespace Tests\Feature\Catalog;

use App\Http\Controllers\Admin\Product\AttributeOptionValueController;
use App\Models\Attribute;
use App\Services\Catalogue\AttributeOptionValues;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Where an operator RECORDS the option values an attribute is offered with (B-18).
 *
 * The reading half shipped first: the product forms offer whatever is recorded. Nothing could record it but SQL, which is why the criterion
 * was not closed by the reading half alone. This drives the screen that writes:
 *
 *  1. every action answers 404 while the feature is off, so an installation that has not turned it on has no screen that answers;
 *  2. a value is recorded against the attribute, with the market, the label and the order the operator gave;
 *  3. the same value is refused for the same attribute and market, and accepted for another market -- one answer per (attribute, market);
 *  4. switching a value off leaves it in the table (a product already carries the text) and takes it out of what the forms offer;
 *  5. removing one removes exactly that one;
 *  6. the four routes are registered under the attribute module.
 */
class AttributeOptionValueScreenTest extends TestCase
{
    private int $attributeId;

    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2027_02_06_100000_create_attribute_option_values_table.php'))->up();

        // `translate()` and the toast helper read the settings table, and the attribute model's storefront scope asks for it too.
        if (!Schema::hasTable('business_settings')) {
            Schema::create('business_settings', function (Blueprint $table): void {
                $table->id();
                $table->string('type')->nullable();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }

        // The attribute model loads its translations when it is read.
        if (!Schema::hasTable('translations')) {
            Schema::create('translations', function (Blueprint $table): void {
                $table->id();
                $table->string('translationable_type')->nullable();
                $table->unsignedBigInteger('translationable_id')->nullable();
                $table->string('locale')->nullable();
                $table->string('key')->nullable();
                $table->longText('value')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('attributes')) {
            Schema::create('attributes', function (Blueprint $table): void {
                $table->id();
                $table->string('name')->nullable();
                $table->timestamps();
            });
        }

        $this->attributeId = (int) DB::table('attributes')->insertGetId(['name' => 'Size', 'created_at' => now(), 'updated_at' => now()]);

        config([
            'gcc.catalog.option_values.enabled' => true,
            'gcc.storefronts.countries' => [
                'SA' => ['name' => 'Saudi Arabia'],
                'KW' => ['name' => 'Kuwait'],
            ],
        ]);
        app(AttributeOptionValues::class)->forget();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(AttributeOptionValues::TABLE);

        parent::tearDown();
    }

    private function controller(): AttributeOptionValueController
    {
        return app(AttributeOptionValueController::class);
    }

    /** @param array<string, mixed> $input */
    private function record(array $input): void
    {
        $this->controller()->store(Request::create('/', 'POST', $input), $this->attributeId);
        app(AttributeOptionValues::class)->forget();
    }

    private function rows(): array
    {
        return DB::table(AttributeOptionValues::TABLE)->orderBy('id')->get()->all();
    }

    public function test_every_action_answers_404_while_the_feature_is_off(): void
    {
        config(['gcc.catalog.option_values.enabled' => false]);
        app(AttributeOptionValues::class)->forget();

        foreach ([
            fn () => $this->controller()->index(Request::create('/'), $this->attributeId),
            fn () => $this->controller()->store(Request::create('/', 'POST', ['value' => 'XL']), $this->attributeId),
            fn () => $this->controller()->status(Request::create('/', 'POST', ['status' => 0]), $this->attributeId, 1),
            fn () => $this->controller()->delete(Request::create('/', 'POST'), $this->attributeId, 1),
        ] as $action) {
            try {
                $action();
                $this->fail('an action answered while the feature is off, so a panel that never turned it on has a screen');
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame([], $this->rows(), 'a refused action wrote a row');
    }

    public function test_a_value_is_recorded_with_its_market_label_and_order(): void
    {
        $this->record(['value' => ' XL ', 'label' => 'Extra large', 'market' => 'kw', 'sort_order' => '3']);

        $row = $this->rows()[0];

        $this->assertSame('XL', $row->value, 'the value was stored with the spaces the operator typed');
        $this->assertSame('Extra large', $row->label);
        $this->assertSame('KW', $row->market, 'the market was not stored as the two-letter code');
        $this->assertSame(3, (int) $row->sort_order);
        $this->assertSame(1, (int) $row->is_active);
        $this->assertSame($this->attributeId, (int) $row->attribute_id);
        $this->assertSame(['XL' => 'Extra large'], app(AttributeOptionValues::class)->valuesFor($this->attributeId, 'KW'));
    }

    public function test_a_market_the_store_does_not_serve_is_recorded_for_every_market_rather_than_invented(): void
    {
        $this->record(['value' => 'L', 'market' => 'ZZ']);

        $this->assertSame(
            AttributeOptionValues::EVERY_MARKET,
            $this->rows()[0]->market,
            'a market the storefront config does not name was written onto the row',
        );
    }

    public function test_one_answer_per_attribute_and_market(): void
    {
        $this->record(['value' => 'XL', 'market' => 'KW']);
        $this->record(['value' => 'XL', 'market' => 'KW']);

        $this->assertCount(1, $this->rows(), 'the same value was recorded twice for one market');

        $this->record(['value' => 'XL']);

        $this->assertCount(2, $this->rows(), 'the same value could not be recorded for every market beside one market');
    }

    public function test_switching_a_value_off_keeps_the_row_and_stops_offering_it(): void
    {
        $this->record(['value' => 'XL']);
        $id = (int) $this->rows()[0]->id;

        $this->controller()->status(Request::create('/', 'POST', ['status' => 0]), $this->attributeId, $id);
        app(AttributeOptionValues::class)->forget();

        $this->assertCount(1, $this->rows(), 'switching a value off deleted it, and a product already carries the text');
        $this->assertSame(0, (int) $this->rows()[0]->is_active);
        $this->assertSame([], app(AttributeOptionValues::class)->valuesFor($this->attributeId));
    }

    public function test_removing_a_value_removes_exactly_that_one(): void
    {
        $this->record(['value' => 'XL']);
        $this->record(['value' => 'L']);
        $id = (int) $this->rows()[0]->id;

        $this->controller()->delete(Request::create('/', 'POST'), $this->attributeId, $id);
        app(AttributeOptionValues::class)->forget();

        $this->assertSame(['L'], array_keys(app(AttributeOptionValues::class)->valuesFor($this->attributeId)));
    }

    public function test_the_four_routes_are_registered(): void
    {
        $names = array_map(static fn (string $name): string => $name, array_keys(Route::getRoutes()->getRoutesByName()));

        foreach (['index', 'store', 'status', 'delete'] as $action) {
            $this->assertContains(
                'admin.attribute.option-values.' . $action,
                $names,
                'the ' . $action . ' route of the option-values screen is not registered, so the screen cannot be reached',
            );
        }
    }

    /** A value is recorded for a market where the shop sells in several. A shop of one country is offered its own alone, and the page asks no question of one answer (DEF-PORT-61). */
    public function test_the_page_is_given_the_markets_the_shop_sells_in(): void
    {
        $markets = fn (): array => $this->controller()->index(Request::create('/'), $this->attributeId)->getData()['markets'];

        config([
            'gcc.storefronts.enabled' => false,
            'gcc.storefronts.default_country' => 'SA',
            'gcc.storefronts.countries' => [
                'SA' => ['name' => 'Saudi Arabia', 'path' => 'sa', 'currency' => 'SAR', 'active' => true],
                'KW' => ['name' => 'Kuwait', 'path' => 'kw', 'currency' => 'KWD', 'active' => false],
            ],
        ]);
        $this->assertSame(['SA'], array_keys($markets()));

        config(['gcc.storefronts.enabled' => true]);
        $this->assertSame(['SA', 'KW'], array_keys($markets()));
    }

    public function test_an_attribute_that_does_not_exist_is_not_found(): void
    {
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        $this->controller()->index(Request::create('/'), 987654);
    }
}
