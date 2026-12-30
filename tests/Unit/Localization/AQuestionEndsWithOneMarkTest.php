<?php

namespace Tests\Unit\Localization;

use Illuminate\Support\Facades\Session;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * What a window asks is a question, and it ends with exactly one mark, in the script of its reader: `asked()` writes it. Before, some texts brought a
 * mark and the page added another ("هل أنت متأكد؟?"), others had none, and the Latin one stood at the end of Arabic words.
 */
class AQuestionEndsWithOneMarkTest extends TestCase
{
    /** Attributes and calls whose words are put to the reader before something happens. */
    private const ASKS = '/(?:data-(?:k-)?(?:title|text|message|sure|asks?|warning-text|are-you-sure|confirm-message)\s*=\s*"\{\{\s*|confirm\((?:@js\(|\'\{\{\s*))translate\(\s*([\'"])(.+?)\1\s*\)/';

    public function test_the_mark_is_written_once_and_in_the_script_of_the_reader(): void
    {
        foreach (['هل أنت متأكد', 'هل أنت متأكد؟', 'هل أنت متأكد ?', 'هل أنت متأكد؟ ؟', 'هل أنت متأكد.'] as $text) {
            Session::put('direction', 'rtl');
            $this->assertSame('هل أنت متأكد؟', asked($text));
        }

        Session::put('direction', 'ltr');
        $this->assertSame('Are you sure?', asked('Are you sure'));
        $this->assertSame('Are you sure?', asked('Are you sure? '));
    }

    /** French keeps the mark off the word by a space that does not break the line. */
    public function test_a_french_question_keeps_its_space_before_the_mark(): void
    {
        Session::put('direction', 'ltr');
        Session::put('local', 'fr');

        $this->assertSame("Êtes-vous sûr\u{00A0}?", asked('Êtes-vous sûr ?'));
        $this->assertSame("Désactiver ce statut\u{00A0}?", asked('Désactiver ce statut'));
    }

    public function test_the_question_of_every_switch_is_written_as_one(): void
    {
        $others = [];
        foreach ($this->pages() as $page => $source) {
            preg_match_all('/data-(?:on|off)-title\s*=\s*"(?!\{\{\s*asked\()[^"]{0,90}/', $source, $found);
            foreach ($found[0] as $title) {
                $others[] = "$page: $title";
            }
        }

        $this->assertSame([], $others, "Write data-on-title=\"{{ asked(translate('…')) }}\":\n" . implode("\n", $others));
    }

    /** The window draws the switch that is asked about; no script reads the address of a picture. */
    public function test_a_switch_names_no_picture_for_its_question(): void
    {
        $named = array_filter($this->pages(), fn (string $source): bool => preg_match('/data-(?:on|off)-image/', $source) === 1);

        $this->assertSame([], array_keys($named));
    }

    public function test_no_page_puts_a_mark_behind_a_text_itself(): void
    {
        $glued = [];
        foreach ($this->pages() as $page => $source) {
            preg_match_all('/translate\((?:[^()]|\([^()]*\))*\)\s*(?:\}\}\s*[?؟]|\.\s*([\'"])\s*[?؟]|\.\s*\((?:Session::get|session)\(\'direction\'\)[^)]*\?[^)]*؟)/u', $source, $found);
            foreach ($found[0] as $text) {
                $glued[] = "$page: $text";
            }
        }

        $this->assertSame([], $glued, "A text may already have its mark; asked() writes exactly one:\n" . implode("\n", $glued));
    }

    public function test_every_question_before_a_deed_has_its_mark_in_every_language(): void
    {
        $without = [];
        $texts = $this->textsOfEveryLanguage();
        foreach ($this->pages() as $page => $source) {
            preg_match_all(self::ASKS, $source, $found, PREG_SET_ORDER);
            foreach ($found as [, , $key]) {
                $key = str_replace(' ', '_', $key);
                if (!str_starts_with($texts['sa'][$key] ?? '', 'هل ')) {
                    continue;
                }
                foreach ($texts as $language => $words) {
                    if (isset($words[$key]) && preg_match('/[?؟]/u', $words[$key]) !== 1) {
                        $without[] = "$page: $key ($language)";
                    }
                }
            }
        }

        $this->assertSame([], $without, "Wrap the text in asked():\n" . implode("\n", $without));
    }

    /** @return array<string, string> the source of each page, without its Blade comments */
    private function pages(): array
    {
        $pages = [];
        $folders = array_filter(['resources/views', 'resources/themes', 'Modules'], fn (string $folder): bool => is_dir(base_path($folder)));
        foreach ((new Finder())->files()->in(array_map(base_path(...), $folders))->name('*.blade.php')->notPath(['installation', 'admin/components', 'kohl']) as $file) {
            $pages[str_replace(base_path() . '/', '', $file->getPathname())] = preg_replace('/\{\{--.*?--\}\}/s', '', $file->getContents());
        }
        $this->assertGreaterThan(1000, count($pages));

        return $pages;
    }

    /** @return array<string, array<string, string>> */
    private function textsOfEveryLanguage(): array
    {
        $texts = [];
        foreach (['sa', 'ae', 'ks', 'en', 'bd', 'es', 'in'] as $language) {
            $texts[$language] = messagesOfLanguageFile(path: resource_path("lang/$language/messages.php")) + messagesOfLanguageFile(path: resource_path("lang/$language/new-messages.php"));
        }

        return $texts;
    }
}
