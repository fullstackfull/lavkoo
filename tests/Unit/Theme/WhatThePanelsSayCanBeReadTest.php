<?php

namespace Tests\Unit\Theme;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\ColoursOfTheLook;
use Tests\TestCase;

/** What the panels of the owner and of the sellers write is read by day and by night, in whichever colours a shop is painted: the pairs are measured from its own tokens. */
class WhatThePanelsSayCanBeReadTest extends TestCase
{
    private const TEXT = ColoursOfTheLook::TEXT;

    private const MARK = ColoursOfTheLook::MARK;

    /** A mark lies on a row that is read, chosen or merely there. */
    private const MARKED = 'color-mix(in srgb, var(--p-sand) 30%, transparent)';

    /** @return array<string, array{string, string, float}>  what is written, what it stands on, and how well it is read at least */
    public static function pairs(): array
    {
        $pairs = [];
        foreach (['--p-sand-text', '--p-em-text', '--p-muted'] as $word) {
            foreach (['var(--p-surface)', 'var(--p-canvas)', 'var(--p-surface-2)', 'var(--p-fill) over var(--p-surface)', 'var(--p-fill-2) over var(--p-surface)'] as $ground) {
                $pairs["{$word} on {$ground}"] = ["var({$word})", $ground, self::TEXT];
            }
        }
        foreach (['--p-em', '--p-bad', '--p-lamp', '--p-lamp-flat'] as $lit) {
            $pairs["the ink of a lamp on {$lit}"] = ['var(--p-lamp-ink)', "var({$lit})", self::TEXT];
        }
        foreach (['--p-surface', '--p-accent-soft', '--p-fill'] as $row) {
            $pairs["a mark on {$row}"] = ['var(--p-text)', self::MARKED . " over var({$row}) over var(--p-surface)", self::TEXT];
        }

        return $pairs + [
            'the tip of the menu by night' => ['var(--p-canvas)', 'var(--p-text)', self::TEXT],
            'the guide of a new seller' => ['var(--p-text-2)', 'var(--p-pane-over)', self::TEXT],
            'a step of the guide' => ['var(--p-text)', 'var(--p-surface-2)', self::TEXT],
            'the tick of a step that is done' => ['var(--p-surface)', 'var(--p-ok)', self::MARK],
            'a hint in a field' => ['var(--p-muted)', 'var(--p-field)', self::TEXT],
            'a tag' => ['var(--p-text)', 'var(--p-tint) over var(--p-surface)', self::TEXT],
            'what failed' => ['var(--p-bad)', 'var(--p-bad-soft)', self::TEXT],
            'an hour that comes near' => ['var(--p-warn)', 'var(--p-surface)', self::TEXT],
            'an hour that is over' => ['var(--p-bad)', 'var(--p-surface)', self::TEXT],
            'the dot of what is well' => ['var(--p-ok)', 'var(--p-surface)', self::MARK],
            'the dot of what comes soon' => ['var(--p-warn-mark)', 'var(--p-surface)', self::MARK],
            'the dot of what comes soon, on the page' => ['var(--p-warn-mark)', 'var(--p-canvas)', self::MARK],
        ];
    }

    #[DataProvider('pairs')]
    public function test_it_is_read_by_day_and_by_night(string $ink, string $ground, float $least): void
    {
        $colours = $this->colours();
        foreach (['day', 'night'] as $light) {
            $this->assertGreaterThanOrEqual($least, round($colours->read($ink, $ground, $light), 2), $light);
        }
    }

    /** "Well" and "soon" stand beside each other as dots and as parts of one bar. */
    public function test_what_is_well_is_told_from_what_comes_soon(): void
    {
        foreach (['day', 'night'] as $light) {
            $this->assertGreaterThanOrEqual(.1, $this->colours()->apart('var(--p-ok)', 'var(--p-warn-mark)', $light), $light);
        }
        foreach (['machine-watch', 'supply/_operations', 'channels/_shelves', 'channels/_quay', 'team'] as $sheet) {
            $this->assertSame(0, preg_match('/\.is-(good|confirmed|net|read|free)[^{}]*\{ background: var\(--p-em\)/', $this->sheets()["areas/{$sheet}.scss"]), $sheet);
        }
    }

    /** A colour that is called by a name nobody gave is no colour: the word stood there in the ink of whatever was around it. */
    public function test_a_state_is_called_by_the_name_it_has(): void
    {
        foreach ($this->sheets() as $name => $sheet) {
            $this->assertSame(0, preg_match('/var\(--p-(good|danger|success|error)\b/', $sheet), $name);
        }
    }

    /** The lamps turn by night: green with ivory by day, sand with dark green by night. An ink that is written out does not turn with them. */
    public function test_what_is_written_on_a_lit_tone_turns_with_it(): void
    {
        foreach ($this->sheets() as $name => $sheet) {
            preg_match_all('/\{[^{}]*background(?:-color)?: var\(--p-(?:em|bad|sand|ok|warn|lamp)\);[^{}]*/', $sheet, $lit);
            foreach ($lit[0] as $rule) {
                $this->assertDoesNotMatchRegularExpression('/(?<![-\w])color: (#f|white|var\(--p-(on-em|em-ink)\b)/i', $rule, $name);
            }
        }
    }

    public function test_what_waits_in_an_empty_field_is_not_faded(): void
    {
        foreach ($this->sheets() as $name => $sheet) {
            preg_match_all('/::placeholder \{([^}]*)\}/', $sheet, $hints);
            foreach ($hints[1] as $hint) {
                $this->assertDoesNotMatchRegularExpression('/opacity: \.\d/', $hint, $name);
            }
        }
    }

    /** What was found by a search is marked on whatever row it stands on, and its letters keep the main ink. */
    public function test_a_mark_is_laid_as_lightly_as_it_is_measured(): void
    {
        preg_match_all('/(?<![-\w])mark \{([^}]*)\}/', $this->sheets()['_shell.scss'], $marks);

        $this->assertCount(2, $marks[1]);
        foreach ($marks[1] as $mark) {
            $this->assertStringContainsString('background: ' . self::MARKED, $mark);
            $this->assertStringContainsString('color: var(--p-text)', $mark);
        }
    }

    /** A review that is hidden, a place that is empty and a month without a sale are still read by whoever decides about them. */
    public function test_pictures_are_dimmed_and_words_are_not(): void
    {
        $sheets = array_map(static fn (string $sheet): string => (string) file_get_contents(public_path("assets/lavkoo-panels/css/{$sheet}.css")), ['panels' => 'panels', 'shelf' => 'areas/shelf', 'reports' => 'areas/reports']);

        $this->assertSame(0, preg_match('/\.k-voice[^{}]*(__words|__of)[^{}>]*\{opacity/', $sheets['panels']));
        $this->assertSame(0, preg_match('/\.k-stand__place\.is-none\{opacity/', $sheets['shelf']));
        $this->assertSame(0, preg_match('/\.is-dry\{opacity/', $sheets['reports']));
    }

    /** The sheets of the template insist on their grey, so the look has to insist on its own tone. */
    public function test_the_old_price_and_the_tags_leave_the_grey_of_the_template(): void
    {
        $sheet = $this->sheets()['_parts.scss'];

        $this->assertStringContainsString('.price-range-with-discount del { color: var(--p-muted) !important; }', $sheet);
        $this->assertMatchesRegularExpression('/\.bootstrap-tagsinput \{.*?\.tag \{[^}]*background: var\(--p-tint\) !important; color: var\(--p-text\) !important;/', $sheet);
    }

    /** The first thing staff and sellers are told, a wrong password, came in the white and red box of the library. */
    public function test_the_doors_of_the_panels_say_things_as_the_panels_do(): void
    {
        foreach (['panels', 'entry'] as $sheet) {
            $this->assertStringContainsString('.toast-container.k-night .toast-item{', (string) file_get_contents(public_path("assets/lavkoo-panels/css/{$sheet}.css")), $sheet);
        }
        $this->assertStringContainsString("querySelector('.toast-container')?.classList.add('k-night')", (string) file_get_contents(resource_path('views/components/k/entry.blade.php')));
    }

    /** The folded menu and the guide of a new seller stood in the grey, the white and the letters of the template. */
    public function test_what_the_shell_opens_is_painted_with_the_tokens(): void
    {
        foreach (['admin', 'vendor'] as $panel) {
            $sheet = (string) file_get_contents(public_path("assets/back-end/css/{$panel}-v2.css"));
            preg_match_all('/^[^\n{}]*\.(?:v2-rail-flyout|v2-setup-popover|v2-setup-step)(?![^{}]*v2-setup-guide)[^{}]*\{([^}]*)\}/m', $sheet, $rules);
            $this->assertNotEmpty($rules[1], $panel);
            foreach ($rules[1] as $place => $rule) {
                $rule = (string) preg_replace('/var\((--v2-[\w-]+), [^)]*\)/', 'var($1)', $rule);
                $this->assertDoesNotMatchRegularExpression('/(?<![-\w])(background(-color)?|color|border(-color)?|font-family): [^;]*(#[0-9a-f]{3}|Inter)/i', $rule, $panel . ': ' . $rules[0][$place]);
            }
        }
    }

    private function colours(): ColoursOfTheLook
    {
        return ColoursOfTheLook::ofThePanels($this->sheets()['_tokens.scss']);
    }

    /** @return array<string, string> */
    private function sheets(): array
    {
        static $sheets = [];
        $folder = resource_path('assets/lavkoo-panels/');
        foreach ($sheets === [] ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) : [] as $file) {
            if ($file->getExtension() === 'scss') {
                $sheets[substr($file->getPathname(), strlen($folder))] = (string) file_get_contents($file->getPathname());
            }
        }

        return $sheets;
    }
}
