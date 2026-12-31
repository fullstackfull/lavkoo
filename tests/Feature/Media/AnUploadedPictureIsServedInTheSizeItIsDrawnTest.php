<?php

namespace Tests\Feature\Media;

use App\Services\FileManagerService;
use App\Services\Media\UploadedPictures;
use App\Services\Theme\Studio\PictureSizes;
use App\Utils\ImageManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** A phone is served a small copy of a shop's picture, and without a copy the picture itself. */
class AnUploadedPictureIsServedInTheSizeItIsDrawnTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['filesystems.default' => 'public']);
    }

    public function test_a_picture_without_copies_is_served_as_it_was_uploaded(): void
    {
        Storage::disk('public')->put('product/thumbnail/old.webp', $this->picture(width: 1000, height: 1000));

        $this->assertSame('src="https://shop.test/storage/app/public/product/thumbnail/old.webp"', (string) sizedPicture($this->addressOf('product/thumbnail/old.webp'), sizes: '44px'));
    }

    public function test_the_run_of_the_night_makes_the_copies_once_and_leaves_the_picture_alone(): void
    {
        $picture = $this->picture(width: 1000, height: 800);
        Storage::disk('public')->put('product/thumbnail/old.webp', $picture);
        Storage::disk('public')->put('category/tiny.webp', $this->picture(width: 100, height: 100));
        Storage::disk('public')->put('brand/broken.png', 'no picture');

        $this->artisan('pictures:sizes')->expectsOutputToContain('1 pictures have')->assertSuccessful();
        $this->artisan('pictures:sizes')->expectsOutputToContain('0 pictures have')->assertSuccessful();

        $this->assertSame($picture, Storage::disk('public')->get('product/thumbnail/old.webp'));
        $size = PictureSizes::of($this->addressOf('product/thumbnail/old.webp'));
        $this->assertSame([1000, 800], [$size['width'], $size['height']]);
        $choices = array_map(static fn (string $choice): string => (string) strrchr($choice, ' '), explode(', ', $size['srcset']));
        $this->assertSame([' 160w', ' 480w', ' 1000w'], $choices, 'a copy nearly as wide as the picture is not made');
        $this->assertSame(480, getimagesizefromstring(Storage::disk('public')->get('sized/product/thumbnail/old.webp.w480.webp'))[0]);
        $this->assertNull(PictureSizes::of($this->addressOf('category/tiny.webp')));
    }

    public function test_an_upload_is_stored_no_larger_than_a_screen_and_has_its_copies_after_the_page(): void
    {
        $name = null;
        Route::post('/upload-a-picture', function () use (&$name): string {
            $name = ImageManager::upload('category/', 'webp', request()->file('picture'));

            return 'stored';
        });

        $this->post('/upload-a-picture', ['picture' => UploadedFile::fake()->image('large.jpg', 3000, 1500)])->assertOk();

        $this->assertSame([2400, 1200], array_slice(getimagesizefromstring(Storage::disk('public')->get("category/{$name}")), 0, 2));
        Storage::disk('public')->assertExists("sized/category/{$name}.w160.webp");

        ImageManager::delete("category/{$name}");

        $this->assertSame([], Storage::disk('public')->allFiles('sized'));
    }

    public function test_what_a_customer_sends_and_what_stands_elsewhere_have_no_copies(): void
    {
        Storage::disk('public')->put('refund/evidence.webp', $this->picture(width: 1000, height: 1000));

        $this->assertFalse(iterator_to_array(app(UploadedPictures::class)->waiting()) !== []);
        $this->assertNull(PictureSizes::of('https://elsewhere.test/pictures/product/x.webp'));
        $this->assertNull(PictureSizes::of('https://shop.test/storage/app/public/product/../../../.env.webp'));
    }

    public function test_the_file_manager_does_not_show_the_copies(): void
    {
        Storage::disk('public')->put('sized/product/x.webp.w160.webp', 'x');
        Storage::disk('public')->put('product/x.webp', 'x');

        $this->assertSame(['product'], array_column(FileManagerService::getFoldersWithInfo('/'), 'path'));
    }

    private function addressOf(string $path): string
    {
        return "https://shop.test/storage/app/public/{$path}";
    }

    private function picture(int $width, int $height): string
    {
        ob_start();
        imagewebp(imagecreatetruecolor($width, $height));

        return (string) ob_get_clean();
    }
}
