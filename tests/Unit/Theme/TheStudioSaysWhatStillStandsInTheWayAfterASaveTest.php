<?php

namespace Tests\Unit\Theme;

use PHPUnit\Framework\TestCase;

/**
 * A section somebody has just filled in is no longer called unfinished.
 *
 * The studio saved the words and went on saying that the version cannot be published, until the page was opened again. The script now reads the notices, the panel that
 * publishes and the mark of each row again after a save. The walk that does it in a browser is tests/Browser/validation/e6-b-studio-there-and-back.js.
 */
class TheStudioSaysWhatStillStandsInTheWayAfterASaveTest extends TestCase
{
    private static function script(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/public/assets/lavkoo/js/builder.js');
    }

    private static function bodyOf(string $function): string
    {
        preg_match('/^    function ' . $function . '\(.*?^    }$/ms', self::script(), $found);

        return $found[0] ?? '';
    }

    public function test_a_save_asks_again_what_stands_in_the_way(): void
    {
        $this->assertStringContainsString('askWhatStillStandsInTheWay()', self::bodyOf('runAutosave'));
        $this->assertStringContainsString('readAgain().then(sayWhatStandsInTheWay)', self::bodyOf('askWhatStillStandsInTheWay'));
        $this->assertMatchesRegularExpression('/if \(!panel\.hidden\) readAgain\(\)\.then\(sayWhatStandsInTheWay\)/', self::script(), 'the panel that publishes opens with today\'s answer');
    }

    public function test_every_place_the_script_renews_is_one_the_page_draws(): void
    {
        $views = dirname(__DIR__, 3) . '/resources/views/admin-views/theme';
        $page = file_get_contents($views . '/builder.blade.php') . file_get_contents($views . '/partials/_studio-notices.blade.php');
        preg_match_all("/getElementById\\('([^']+)'\\)/", self::bodyOf('sayWhatStandsInTheWay'), $places);

        $this->assertSame(['tb-publish-panel', 'ts-notices', 'ts-publish-demo'], collect($places[1])->unique()->sort()->values()->all());
        foreach ($places[1] as $place) {
            $this->assertStringContainsString('id="' . $place . '"', $page);
        }
        $this->assertMatchesRegularExpression('/tb-item__flag--\{\{ \$section\[\'readiness\'\]\[\'state\'\] \}\}" data-not-ready/', $page, 'the mark of a section that is not ready');
    }
}
