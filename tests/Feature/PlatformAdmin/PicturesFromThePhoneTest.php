<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\Banner;
use App\Models\Seller;
use App\Services\Media\MediaSpecifications;
use App\Services\PlatformAdmin\Management\PlatformBanners;
use App\Services\Theme\ThemeBannerLink;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsDailyManagementWorld;
use Tests\Support\DoesDailyManagement;

/**
 * Putting a new picture on a banner from the phone (F-036), and what the phone is told of the pictures it sends.
 *
 * A file several rows share is the case that matters: a banner copied for another market or for a draft names the file of the banner it was copied from,
 * so the phone may take a picture off one banner and must not take it off the others.
 */
class PicturesFromThePhoneTest extends PlatformAdminTestCase
{
    use BuildsDailyManagementWorld;
    use DoesDailyManagement;

    private const OLD = 'banner/old-picture.webp';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->buildDailyManagementWorld();
        Storage::disk('public')->put(self::OLD, 'the picture it had');
        $this->token = $this->operator()['token'];
    }

    public function test_a_new_picture_takes_the_place_of_the_old_one_and_nothing_else_of_the_banner_changes(): void
    {
        $before = (array) DB::table('banners')->find(self::BANNER);

        $answer = $this->replace(pictures: ['picture' => self::picture()])->assertOk();

        $after = (array) DB::table('banners')->find(self::BANNER);
        $this->assertSame(['photo'], array_keys(array_diff_assoc(array_diff_key($after, ['updated_at' => true]), $before)));
        $this->assertStringContainsString($after['photo'], $answer->json('data.picture'));
        $this->assertNull($answer->json('data.mobile_picture'));
        Storage::disk('public')->assertExists('banner/' . $after['photo']);
        Storage::disk('public')->assertMissing(self::OLD);
    }

    public function test_the_picture_of_phones_is_put_on_apart(): void
    {
        $this->replace(pictures: ['mobile_picture' => self::picture()])->assertOk();

        $banner = Banner::query()->findOrFail(self::BANNER);
        $this->assertSame('old-picture.webp', $banner->photo);
        Storage::disk('public')->assertExists(['banner/' . $banner->mobile_photo, self::OLD]);
    }

    /** @return array<string, array{0: string}> */
    public static function holders(): array
    {
        return ['another banner' => ['banner'], 'another banner, on phones' => ['mobile'], 'a card of a theme' => ['card'], 'a campaign' => ['campaign']];
    }

    #[DataProvider('holders')]
    public function test_a_file_something_else_still_shows_is_kept(string $holder): void
    {
        match ($holder) {
            'banner' => $this->giveBanner(id: 71, markets: ['SA']),
            'mobile' => DB::table('banners')->insert(['id' => 71, 'title' => 'Other', 'photo' => 'c.webp', 'mobile_photo' => 'old-picture.webp', 'theme' => theme_root_path(), 'published' => 1]),
            'card' => DB::table('theme_blocks')->where('id', $this->slide->id)->update(['settings' => json_encode(['image' => 'https://shop.test/storage/banner/old-picture.webp'])]),
            'campaign' => DB::table('experience_campaigns')->insert(['name' => 'Spring', 'overrides' => json_encode([['image' => '/storage/banner/old-picture.webp']])]),
        };

        $this->replace(pictures: ['picture' => self::picture()])->assertOk();

        Storage::disk('public')->assertExists(self::OLD);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function whatIsNoPicture(): array
    {
        return [
            'nothing' => [[], 'picture'],
            'words in the place of a file' => [['picture' => 'https://example.test/a.png'], 'picture'],
            'a drawing with a script' => [['picture' => UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>')], 'picture'],
            'a file that says it is a picture' => [['mobile_picture' => UploadedFile::fake()->create('a.php', 4, 'image/png')], 'mobile_picture'],
        ];
    }

    /** @param array<string, mixed> $sent */
    #[DataProvider('whatIsNoPicture')]
    public function test_what_is_no_picture_is_refused_and_the_banner_keeps_the_one_it_has(array $sent, string $field): void
    {
        $refused = $this->replace(pictures: $sent)->assertStatus(422);

        $this->assertStringContainsString($field, $refused->getContent());
        $this->assertSame('old-picture.webp', DB::table('banners')->where('id', self::BANNER)->value('photo'));
        Storage::disk('public')->assertExists(self::OLD);
    }

    public function test_the_picture_of_a_banner_that_also_runs_elsewhere_or_belongs_to_a_theme_is_not_changed(): void
    {
        $this->giveBanner(id: 72, markets: ['KW', 'SA']);
        $this->giveBanner(id: 73, markets: ['KW'], type: ThemeBannerLink::THEME_BANNER_TYPE);

        $this->replace(pictures: ['picture' => self::picture()], id: 72)->assertConflict()->assertJsonPath('errors.0.reason', PlatformBanners::ALSO_ELSEWHERE);
        $this->replace(pictures: ['picture' => self::picture()], id: 73)->assertNotFound();
        $this->assertSame(['old-picture.webp', 'old-picture.webp'], DB::table('banners')->whereIn('id', [72, 73])->pluck('photo')->all());
        $this->assertSame([self::OLD], Storage::disk('public')->allFiles('banner'));
    }

    /** When the line cannot be written the banner keeps its picture, so the file must still be there. */
    public function test_a_change_the_trail_could_not_take_leaves_the_old_file_where_it_was(): void
    {
        DB::table('platform_admin_audit_tail')->delete();

        $this->replace(pictures: ['picture' => self::picture()])->assertStatus(500);

        $this->assertSame('old-picture.webp', DB::table('banners')->where('id', self::BANNER)->value('photo'));
        Storage::disk('public')->assertExists(self::OLD);
    }

    /** A token of the seller app is no token of this API: the door is shut before anything of the banner is read. */
    public function test_a_token_of_a_seller_or_of_nobody_opens_none_of_the_new_acts(): void
    {
        Seller::forceCreate(['f_name' => 'Owner', 'email' => 'seller@example.test', 'status' => 'approved', 'auth_token' => 'a-seller-token-of-the-app']);

        foreach (['banners/' . self::BANNER . '/picture' => ['picture' => self::picture()], 'theme-starts' => ['starter' => 'beauty_house'], 'theme-parts' => ['part' => 'story']] as $path => $body) {
            foreach (['a-seller-token-of-the-app', ''] as $token) {
                $this->send(token: $token, path: $path, body: $body)->assertUnauthorized();
            }
        }

        $this->assertSame('old-picture.webp', DB::table('banners')->where('id', self::BANNER)->value('photo'));
    }

    public function test_what_fits_each_picture_is_said_as_the_forms_of_the_panel_say_it(): void
    {
        $specifications = app(MediaSpecifications::class);

        $guides = $this->read(token: $this->token, path: 'banners')->assertOk()->json('meta.guides');
        $this->assertSame($specifications->for('main_banner')->toArray(), $guides['Main Banner']['picture']);
        $this->assertSame($specifications->for('main_banner_phone')->toArray(), $guides['Main Banner']['mobile_picture']);
        $this->assertArrayHasKey('Brand Banner', $guides, 'a banner of a place no new one is made for can still be given a picture');
        $this->assertArrayNotHasKey(ThemeBannerLink::THEME_BANNER_TYPE, $guides);

        $product = $specifications->for('product')->toArray();
        $this->assertSame($product, $this->read(token: $this->token, path: 'own-products')->json('meta.guide'));
        $this->assertSame($product, $this->read(token: $this->token, path: 'own-products/' . self::OWN_PRODUCT, query: [])->json('data.guide'));

        $card = $this->read(token: $this->token, path: "theme-sections/{$this->hero->id}")->assertOk()->json('data.cards.0');
        $guide = collect($card['fields'])->firstWhere('key', 'image')['guide'];
        $this->assertGreaterThan(0, $guide['width']);
        $this->assertNotSame([], $guide['formats']);
        $this->assertNull(collect($card['fields'])->firstWhere('key', 'title')['guide']);
    }

    public function test_the_pictures_a_slide_has_for_phones_and_for_the_app_are_changed_beside_its_own(): void
    {
        $slide = $this->hero->blocks()->firstOrFail();
        $form = fn (): Collection => collect($this->read(token: $this->token, path: "theme-sections/{$this->hero->id}")->assertOk()->json('data.cards.0.fields'))
            ->where('type', 'image')->pluck('guide.width', 'key');
        $this->assertFalse($form()->has('image_mobile'), 'a slide shown with one picture everywhere has one field for it');

        $slide->update(['settings' => ['image' => '/a.webp', 'image_mobile' => '/old-picture.webp', 'image_app' => '/c.webp'] + $slide->settings]);
        $this->assertLessThan($form()['image'], $form()['image_mobile']);
        $this->assertTrue($form()->has('image_app'));

        $stamp = $this->read(token: $this->token, path: 'theme-draft')->json('data.stamp');
        $this->send(token: $this->token, path: "theme-sections/{$this->hero->id}/words", body: ['stamp' => $stamp, 'card' => $slide->id, 'fields' => ['image_mobile' => '/d.webp']])->assertOk();
        $settings = $slide->refresh()->settings;
        $this->assertSame(['/a.webp', '/d.webp', '/c.webp'], [$settings['image'], $settings['image_mobile'], $settings['image_app']]);
    }

    /** @param array<string, mixed> $pictures */
    private function replace(array $pictures, int $id = self::BANNER): TestResponse
    {
        return $this->send(token: $this->token, path: "banners/{$id}/picture", body: $pictures);
    }
}
