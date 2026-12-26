<?php

namespace Tests\Feature\CustomerApi;

use App\Services\Media\MediaSpecifications;
use Tests\TestCase;

/** GET api/v1/media-specifications: what fits an upload of the apps, for anybody, kept for an hour, read from no table. */
class TheAppsAreToldWhatFitsAnUploadTest extends TestCase
{
    public function test_every_upload_of_the_apps_is_described_and_nothing_else_is(): void
    {
        $answer = $this->getJson('/api/v1/media-specifications')->assertOk()->json('specifications');

        $this->assertSame(MediaSpecifications::FOR_THE_APPS, array_keys($answer));
        foreach (['apple_key', 'software_archive', 'theme_file', 'payment_logo'] as $ofThePanel) {
            $this->assertArrayNotHasKey($ofThePanel, $answer);
        }
        $this->assertSame(
            ['key', 'kind', 'width', 'height', 'ratio', 'least_width', 'least_height', 'largest_kb', 'aim_kb', 'formats', 'preferred', 'fit', 'transparent', 'free_shape', 'safe', 'phone', 'app'],
            array_keys($answer['product']),
        );
        $this->assertSame([1200, 1200, '1:1', 'webp'], [$answer['product']['width'], $answer['product']['height'], $answer['product']['ratio'], $answer['product']['preferred']]);
        $this->assertSame(app(MediaSpecifications::class)->for('chat_media')->largest, $answer['chat_media']['largest_kb']);
    }

    public function test_it_is_kept_by_a_shared_cache_and_not_sent_again_unchanged(): void
    {
        $first = $this->getJson('/api/v1/media-specifications')->assertOk();

        $this->assertTrue($first->baseResponse->headers->hasCacheControlDirective('public'));
        $this->assertSame('3600', $first->baseResponse->headers->getCacheControlDirective('max-age'));
        $this->assertNull($first->baseResponse->headers->get('Set-Cookie'));
        $this->getJson('/api/v1/media-specifications', ['If-None-Match' => $first->headers->get('ETag')])->assertStatus(304);
    }

    public function test_it_can_be_read_and_not_written(): void
    {
        $this->postJson('/api/v1/media-specifications')->assertStatus(405);
    }
}
