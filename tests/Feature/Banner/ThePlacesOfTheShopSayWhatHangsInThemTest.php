<?php

namespace Tests\Feature\Banner;

use App\Models\Banner;
use App\Services\Banner\BannersByTheirPlace;
use App\Services\Banner\WhatABannerOpens;
use App\Services\BannerService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The plan over the banner list shows the picture a place shows a customer now, and the list is found by the words of the page (F-066): a place
 * by its name in the reader's language, a banner by what it opens. Before, the words were looked for in a column that holds English names only.
 */
class ThePlacesOfTheShopSayWhatHangsInThemTest extends TestCase
{
    private BannersByTheirPlace $places;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('banners');
        Schema::create('banners', function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->string('banner_type');
            $table->integer('priority')->default(0);
            $table->string('resource_type')->nullable()->default('custom');
            $table->unsignedBigInteger('resource_id')->nullable();
            $table->string('url')->nullable();
            $table->boolean('published')->default(1);
            $table->timestamps();
        });
        foreach ([
            [1, 'Main Banner', 5, 1, 'https://shop.example.test/sale'],
            [2, 'Main Banner', 1, 1, 'https://shop.example.test/gifts'],
            [3, 'Main Banner', 0, 0, 'https://shop.example.test/winter'],
            [4, 'Main Section Banner', 0, 1, 'https://shop.example.test/hair'],
            [5, 'Popup Banner', 0, 1, 'https://shop.example.test/first'],
            [6, 'Popup Banner', 9, 1, 'https://shop.example.test/second'],
        ] as [$id, $place, $priority, $published, $url]) {
            Banner::query()->insert(['id' => $id, 'banner_type' => $place, 'priority' => $priority, 'published' => $published, 'url' => $url]);
        }
        // The names of the places as an Arabic reader sees them.
        $names = $this->createPartialMock(BannerService::class, ['getBannerTypes', 'getPlacementTag']);
        $names->method('getBannerTypes')->willReturn(['Main Banner' => 'البانر الرئيسي', 'Main Section Banner' => 'بانر القسم الرئيسي', 'Popup Banner' => 'بانر منبثق', 'Footer Banner' => 'بانر التذييل']);
        $this->app->instance(BannerService::class, $names);
        $this->places = app(BannersByTheirPlace::class);
    }

    public function test_a_place_shows_the_banner_a_customer_sees_there_and_counts_the_others(): void
    {
        $window = $this->places->window(banners: $this->banners());

        $this->assertSame([2, 2, 1], [$window['Main Banner']['seen']?->id, $window['Main Banner']['on'], $window['Main Banner']['off']]);
        $this->assertSame(6, $window['Popup Banner']['seen']?->id, 'a page with one popup shows the newest');
        $this->assertSame([null, 0, 0], array_values($window['Footer Banner']));
    }

    public function test_the_list_is_found_by_the_words_the_page_says(): void
    {
        $this->assertSame([5, 6], $this->foundBy('منبثق'));
        $this->assertSame([1, 2, 3], $this->foundBy('Main Banner'), 'the filter of a place is that place alone');
        $this->assertSame([2], $this->foundBy('GIFTS'));
        $this->assertSame([], $this->foundBy('nothing of the kind'));
    }

    public function test_the_list_shows_what_hangs_or_what_is_hidden(): void
    {
        $this->assertSame([1, 2, 4, 5, 6], $this->places->narrow(banners: $this->banners(), state: BannersByTheirPlace::SHOWN)->modelKeys());
        $this->assertSame([3], $this->places->narrow(banners: $this->banners(), state: BannersByTheirPlace::HIDDEN)->modelKeys());
    }

    public function test_a_place_has_the_shape_its_picture_is_asked_for_in(): void
    {
        $this->assertSame('1920 / 800', $this->places->shapeOf(place: 'Main Banner'));
        $this->assertSame('1200 / 1200', $this->places->shapeOf(place: 'Popup Banner'));
    }

    /** @return array<int, int> */
    private function foundBy(string $words): array
    {
        return $this->places->narrow(banners: $this->banners(), words: $words, leadTo: app(WhatABannerOpens::class)->namesOf(banners: $this->banners()))->modelKeys();
    }

    private function banners(): Collection
    {
        return Banner::query()->withoutGlobalScopes()->orderBy('id')->get();
    }
}
