<?php

namespace Tests\Feature\Theme;

use App\Models\Theme;
use App\Models\ThemeVersion;
use App\Services\Theme\Starters\StarterThemeLibrary;
use App\Services\Theme\Studio\PictureTones;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\OpensRealWebsitePages;
use Tests\TestCase;

/** The pictures of the ready-made looks leave their right side free, where a line of Arabic begins. A line of English begins on the left, and there it was written over the jars. */
final class TheWordsOfAFirstScreenStandBesideItsPictureTest extends TestCase
{
    use BuildsThemeWorld;
    use OpensRealWebsitePages;

    /** In these arrangements the picture has a half of the screen to itself, so no word can lie on it. */
    private const APART = ['split', 'editorial'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWebsite();
        $this->buildThemeWorld();
        $this->bootTheWebsite();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->dropTheWebsite();
        Cache::flush();

        parent::tearDown();
    }

    public function test_in_both_directions_the_words_of_a_ready_first_screen_begin_on_the_side_its_picture_leaves_free(): void
    {
        $asked = [];
        $covered = [];
        foreach (array_keys(app(StarterThemeLibrary::class)->all()) as $starter) {
            $this->wear(starter: $starter);
            foreach (['en' => ['ltr', 'left'], 'sa' => ['rtl', 'right']] as $language => [$direction, $begins]) {
                foreach ($this->wordsBesideAPicture(language: $language, direction: $direction) as [$stand, $free]) {
                    $asked[$starter] = true;
                    if ([$stand, $free] !== [$begins, $begins]) {
                        $covered[] = "{$starter}, {$direction}: a line begins on the {$begins}, the words stand on the {$stand}, the picture is free on the {$free}";
                    }
                }
            }
        }

        $this->assertArrayHasKey('signature_glass', $asked);
        $this->assertSame([], $covered);
    }

    /** The frame goes over into the page on the side of the words. Turned together with its picture it went over on the far side, and beside the words the picture broke off hard. */
    public function test_a_picture_is_turned_round_inside_its_frame(): void
    {
        $turned = [];
        foreach ([public_path('assets/lavkoo/css/signature.css'), ...glob(public_path('assets/lavkoo/css/areas/*.css'))] as $sheet) {
            preg_match_all('/([^{}]+)\{([^{}]*)\}/', (string) file_get_contents($sheet), $rules, PREG_SET_ORDER);
            foreach ($rules as [, $selectors, $says]) {
                if (preg_match('/scale(?:X\(|:\s*)-1/', $says) === 1) {
                    preg_match_all('/\[dir=(\w+)\][^,]*?\.lk-turned-(\w+)(?: (\S+))?(?=,|$)/', $selectors, $pictures, PREG_SET_ORDER);
                    array_push($turned, ...array_map(static fn (array $of): string => "{$of[1]} {$of[2]} " . ($of[3] ?? 'the frame'), $pictures));
                }
            }
        }

        $this->assertSame(['ltr ltr img', 'rtl rtl img'], $turned);
    }

    private function wear(string $starter): void
    {
        ['theme' => $theme, 'version' => $version] = app(StarterThemeLibrary::class)->install(starter: $starter, storefront: 'SA');
        Theme::query()->update(['is_active' => false]);
        $theme->update(['is_active' => true]);
        $version->update(['status' => ThemeVersion::STATUS_PUBLISHED, 'published_at' => now(), 'revision' => 1]);
        $this->forgetWhatTheThemeResolverLearnt();
        Cache::flush();
    }

    /** @return array<int, array{string, ?string}> for each slide with words at one side of its picture: the side they stand on, and the side the picture leaves free where it is seen */
    private function wordsBesideAPicture(string $language, string $direction): array
    {
        $page = $this->withSession(['local' => $language, 'direction' => $direction])->get('/')->assertOk()->getContent();
        $document = new DOMDocument();
        @$document->loadHTML($page);
        $xpath = new DOMXPath($document);
        $found = [];

        foreach ($xpath->query('//*[contains(concat(" ", @class, " "), " ml-hero__slide ")]') as $slide) {
            $arrangement = $xpath->evaluate('string((ancestor::*/@data-lk-own-hero | //body/@data-lk-hero)[last()])', $slide);
            $picture = $xpath->query('.//picture[contains(@class, "lk-picture")]', $slide)->item(0);
            preg_match('/\bis-(left|right)\b/', $slide->getAttribute('class'), $stand);
            if ($stand === [] || !$picture instanceof DOMElement || in_array($arrangement, self::APART, true)) {
                continue;
            }
            $isTurned = str_contains($picture->getAttribute('class'), "lk-turned-{$direction}");
            $free = app(PictureTones::class)->freeSideOf(address: $xpath->evaluate('string(.//img/@src)', $picture), section: [])['edge'] ?? null;
            $found[] = [$stand[1], $isTurned ? strtr((string) $free, ['left' => 'right', 'right' => 'left']) : $free];
        }

        return $found;
    }
}
