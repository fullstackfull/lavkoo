<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\RestAPI\v1\CompareController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ACustomersCompareListIsTheirOwnTest extends TestCase
{
    private const CUSTOMER = 5;

    private const ANOTHER_CUSTOMER = 6;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('products');
        Schema::create('products', static function (Blueprint $table): void {
            $table->id();
            $table->string('storefront_country', 2)->default('SA');
        });
        Schema::dropIfExists('product_compares');
        Schema::create('product_compares', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('product_id');
            $table->timestamps();
        });
        if (!Schema::hasTable('business_settings')) {
            Schema::create('business_settings', static function (Blueprint $table): void {
                $table->id();
                $table->string('type');
                $table->text('value');
                $table->timestamps();
            });
        }
        DB::table('products')->insert([['id' => 1], ['id' => 2]]);
        DB::table('product_compares')->insert([
            ['id' => 10, 'user_id' => self::CUSTOMER, 'product_id' => 1],
            ['id' => 11, 'user_id' => self::ANOTHER_CUSTOMER, 'product_id' => 1],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('product_compares');
        Schema::dropIfExists('products');

        parent::tearDown();
    }

    public function test_a_customer_replaces_a_product_in_their_own_list(): void
    {
        $this->assertSame(200, $this->replace(['compare_id' => 10, 'product_id' => 2])->status());
        $this->assertSame(2, (int) DB::table('product_compares')->where('id', 10)->value('product_id'));
    }

    public function test_the_list_of_another_customer_is_left_as_it_was(): void
    {
        $this->replace(['compare_id' => 11, 'product_id' => 2]);

        $this->assertSame(1, (int) DB::table('product_compares')->where('id', 11)->value('product_id'));
    }

    public function test_a_request_without_a_product_is_told_so(): void
    {
        $this->assertSame(404, $this->replace([])->status());
        $this->assertSame(404, app(CompareController::class)->compare_product_store($this->askedWith([]))->status());
    }

    public function test_a_product_that_is_gone_can_still_be_taken_off_the_list(): void
    {
        DB::table('products')->where('id', 1)->delete();

        $this->assertSame(200, app(CompareController::class)->compare_product_store($this->askedWith(['product_id' => 1]))->status());
        $this->assertFalse(DB::table('product_compares')->where('user_id', self::CUSTOMER)->exists());
    }

    private function replace(array $input): JsonResponse
    {
        return app(CompareController::class)->compare_product_replace($this->askedWith($input));
    }

    private function askedWith(array $input): Request
    {
        $request = Request::create(uri: '/api/v1/customer/compare/product-replace', parameters: $input);
        $request->setUserResolver(static fn (): User => (new User())->forceFill(['id' => self::CUSTOMER]));

        return $request;
    }
}
