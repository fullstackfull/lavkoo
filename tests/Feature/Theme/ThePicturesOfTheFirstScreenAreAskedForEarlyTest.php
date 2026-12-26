<?php

namespace Tests\Feature\Theme;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** On a slow phone the picture that opens a page came last, behind everything that stands before it in the markup. */
class ThePicturesOfTheFirstScreenAreAskedForEarlyTest extends TestCase
{
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Cache::put(CACHE_BUSINESS_SETTINGS_TABLE, collect(), 60);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_first_slide_of_the_first_section_is_named_in_the_head(): void
    {
        $page = $this->hero(index: 0, slides: [
            ['image' => 'https://shop.test/wide.jpg', 'image_mobile' => 'https://shop.test/phone.jpg', 'title' => 'One'],
            ['image' => 'https://shop.test/second.jpg', 'title' => 'Two'],
        ]);

        $this->assertSame(2, substr_count($page['head'], 'rel="preload" as="image"'));
        $this->assertMatchesRegularExpression('/media="\(max-width:767\.98px\)"\s+href="https:\/\/shop\.test\/phone\.jpg"/', $page['head']);
        $this->assertMatchesRegularExpression('/media="\(min-width:768px\)"\s+href="https:\/\/shop\.test\/wide\.jpg"/', $page['head']);
        $this->assertStringNotContainsString('second.jpg', $page['head']);
        $this->assertSame(1, substr_count($page['body'], 'fetchpriority="high"'));
    }

    public function test_a_slide_further_down_the_page_waits_for_its_turn(): void
    {
        $page = $this->hero(index: 3, slides: [['image' => 'https://shop.test/wide.jpg', 'title' => 'One']]);

        $this->assertSame('', $page['head']);
        $this->assertStringNotContainsString('fetchpriority', $page['body']);
    }

    /** @param array<int, array<string, string>> $slides
     *  @return array{head: string, body: string} */
    private function hero(int $index, array $slides): array
    {
        $page = Blade::render(
            string: "@include('theme-sections.partials.hero', ['slides' => \$slides, 'settings' => [], 'index' => \$index])<!-- head -->@stack('first_pictures')",
            data: ['slides' => $slides, 'index' => $index],
        );
        [$body, $head] = explode('<!-- head -->', $page, 2);

        return ['head' => trim($head), 'body' => $body];
    }
}
