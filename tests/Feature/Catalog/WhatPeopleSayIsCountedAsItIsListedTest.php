<?php

namespace Tests\Feature\Catalog;

use App\Contracts\Repositories\ReviewRepositoryInterface;
use App\Models\Shop;
use App\Services\Catalog\ReviewsOfShops;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Over the reviews stands how their stars are spread, and each bar is the filter that lists exactly the reviews it counts. */
class WhatPeopleSayIsCountedAsItIsListedTest extends TestCase
{
    private const OF_THE_PLATFORM = 1;

    private const OF_A_SHOP = 2;

    private const THE_SELLER = 7;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['reviews', 'review_replies', 'products', 'translations', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('reviews', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('comment')->nullable();
            $table->integer('rating')->default(0);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        Schema::create('review_replies', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('review_id');
            $table->text('reply_text')->nullable();
            $table->timestamps();
        });
        Schema::create('products', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('added_by');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });

        Schema::create('users', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
        });

        DB::table('users')->insert(['id' => 9, 'name' => 'Test customer']);
        DB::table('products')->insert([
            ['id' => self::OF_THE_PLATFORM, 'name' => 'Rose cream', 'added_by' => 'admin', 'user_id' => 1],
            ['id' => self::OF_A_SHOP, 'name' => 'Oat soap', 'added_by' => 'seller', 'user_id' => self::THE_SELLER],
        ]);
        foreach ([
            [1, self::OF_THE_PLATFORM, null, 5, 1],
            [2, self::OF_THE_PLATFORM, null, 5, 1],
            [3, self::OF_THE_PLATFORM, null, 2, 0],
            [4, self::OF_A_SHOP, null, 4, 1],
            [5, self::OF_A_SHOP, null, 1, 1],
            [6, self::OF_A_SHOP, 3, 1, 1],
        ] as [$id, $product, $courier, $rating, $status]) {
            DB::table('reviews')->insert(['id' => $id, 'product_id' => $product, 'delivery_man_id' => $courier, 'customer_id' => 9, 'rating' => $rating, 'status' => $status]);
        }
        DB::table('reviews')->insert(['id' => 7, 'product_id' => self::OF_THE_PLATFORM, 'customer_id' => 404, 'rating' => 3, 'status' => 1]);
        DB::table('review_replies')->insert(['review_id' => 1, 'reply_text' => 'Thank you']);
    }

    public function test_every_bar_counts_what_it_lists_and_what_a_courier_was_given_is_not_among_them(): void
    {
        $reviews = app(ReviewRepositoryInterface::class);

        $stars = $reviews->countByRating(nullFields: ['delivery_man_id']);

        $this->assertSame([5 => 2, 4 => 1, 3 => 1, 2 => 1, 1 => 1], $stars);
        foreach ($stars as $star => $many) {
            $this->assertCount($many, $reviews->getListWhereIn(globalScope: false, filters: ['rating' => $star], nullFields: ['delivery_man_id'], dataLimit: 'all'), "{$star} stars");
        }
    }

    public function test_what_waits_for_an_answer_of_the_platform_is_its_own_goods_without_a_reply_to_a_customer_who_is_still_here(): void
    {
        $waiting = ['is_answered' => false, 'product_user_id' => '0'];
        $reviews = app(ReviewRepositoryInterface::class);

        $this->assertSame([3, 2], $reviews->getListWhereIn(globalScope: false, orderBy: ['id' => 'desc'], filters: $waiting, nullFields: ['delivery_man_id'], dataLimit: 'all')->pluck('id')->all());
        $this->assertSame(2, array_sum($reviews->countByRating(filters: $waiting, nullFields: ['delivery_man_id'])));
    }

    public function test_a_shop_is_offered_with_the_published_reviews_of_its_goods(): void
    {
        $platform = (new Shop)->forceFill(['author_type' => 'admin', 'seller_id' => 1]);
        $shop = (new Shop)->forceFill(['author_type' => 'vendor', 'seller_id' => self::THE_SELLER]);
        $newcomer = (new Shop)->forceFill(['author_type' => 'vendor', 'seller_id' => 8]);

        ReviewsOfShops::writtenOn(shops: collect([$platform, $shop, $newcomer]));

        $this->assertSame([[3, 13 / 3], [2, 2.5], [0, 0.0]], array_map(static fn (Shop $one): array => [$one->review_count, $one->average_rating], [$platform, $shop, $newcomer]));
    }
}
