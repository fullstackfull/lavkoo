<?php

namespace Tests\Unit\Architecture;

use App\Services\Media\MediaSpecification;
use App\Services\Media\MediaSpecifications;
use SplFileInfo;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Every field that takes a picture, a film or a file names its purpose in `data-picture`, and <x-media-guide> says beside it, from the one table, what fits it.
 *
 * To add a field: name the purpose (config/media-specifications.php), and put `<x-media-guide for="the purpose" />` under the field, in its view or in one that
 * view includes. A figure written by hand beside a field is refused, since it is true only until somebody changes the rule or the design.
 */
class EveryFileFieldSaysWhatItTakesTest extends TestCase
{
    /** Views whose file fields are no field of any form. */
    private const NO_FORM = [
        'resources/views/layouts/admin/components/single-image.blade.php' => 'the sheet of samples at admin/component: every box is an example of a shape, saves nothing and has no purpose',
        'resources/views/layouts/admin/components/multiple-image.blade.php' => 'the same sheet of samples',
        'resources/views/layouts/admin/components/file-upload.blade.php' => 'the same sheet of samples',
    ];

    /** Boxes a script fills with file fields: the purpose stands on the box. */
    private const BOXES = '~<div\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*\bclass="[^"]*\b(?:multi_image_picker|coba|coba_review)\b[^"]*"(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~s';

    /** A figure beside a field that is not about the file: what the pages of updates and add-ons ask of the server's own settings. */
    private const NOT_OF_A_FILE = '/value_is_grater_or_equal_to_\d+MB/';

    private const FIGURE_BY_HAND = '~THEME_RATIO|translate\(\s*[\'"][^\'"]*(?<![a-z\d])\d+[_ ]?(?:mb|kb|px)\b|translate\(\s*[\'"][^\'"]*(?:ratio|size)[^\'"]*\d+\s*[:x×]\s*\d+~i';

    public function test_every_field_names_a_purpose_and_stands_beside_its_guide(): void
    {
        $asked = 0;
        $wrong = [];

        foreach ($this->views() as $view => $source) {
            foreach ($this->fieldsOf($source) as $field) {
                $asked++;
                $line = $view . ':' . substr_count($source, "\n", 0, strpos($source, $field)) + 1;
                $purpose = $this->attribute($field, 'data-picture');
                match (true) {
                    $purpose === null => $wrong[] = "{$line} names no purpose in data-picture",
                    !str_contains($purpose, '{{') && !array_key_exists($purpose, $this->specifications()) => $wrong[] = "{$line} names `{$purpose}`, which config/media-specifications.php does not have",
                    !$this->hasGuide($view, $purpose) => $wrong[] = "{$line} has no <x-media-guide for=\"{$purpose}\" /> beside it",
                    default => null,
                };
            }
        }

        $this->assertSame([], $wrong);
        // A floor that shows the census still reads. It was 150 while the page that makes a thing and the page that changes it each wrote the same field; they share one form now.
        $this->assertGreaterThan(100, $asked);
    }

    public function test_a_field_lets_every_format_be_chosen_that_it_says_it_takes(): void
    {
        $wrong = [];
        $compared = 0;

        foreach ($this->views() as $view => $source) {
            foreach ($this->fieldsOf($source) as $field) {
                $accept = $this->attribute($field, 'accept');
                $purpose = $this->attribute($field, 'data-picture') ?? '';
                if (blank($accept) || str_contains($accept . $purpose, '{{') || !isset($this->specifications()[$purpose])) {
                    continue;
                }
                $compared++;
                $taken = array_map('trim', explode(',', strtolower($accept)));
                $kept = array_filter($this->specifications()[$purpose]->formats, static fn (string $format): bool => !self::lets($taken, $format));
                $kept === [] || $wrong[] = "{$view} ({$purpose}) offers " . implode(', ', $kept) . " and its accept=\"{$accept}\" hides them";
            }
        }

        $this->assertSame([], $wrong);
        $this->assertGreaterThan(20, $compared);
    }

    public function test_no_view_with_a_file_field_writes_a_figure_by_hand(): void
    {
        $wrong = [];
        foreach ($this->views() as $view => $source) {
            if (preg_match(self::FIGURE_BY_HAND, preg_replace(['/\{\{--.*?--\}\}/s', self::NOT_OF_A_FILE], '', $source), $found) === 1) {
                $wrong[] = "{$view}: {$found[0]}";
            }
        }

        $this->assertSame([], $wrong);
    }

    public function test_the_reader_finds_a_field_however_it_is_written(): void
    {
        $this->assertCount(4, $this->fieldsOf(<<<'BLADE'
            <input name="a" type="file" {{ $x > 1 ? 'required' : '' }} data-picture="brand_logo">
            <input
                type='file'
                @if(count($pictures) > 0) hidden @endif>
            <div class="d-flex multi_image_picker" data-picture="product"></div>
            <input name="plain" type="text"><script>const made = `<input type="file" name="b">`;</script>
            {{-- <input type="file"> --}}
            BLADE));
        $this->assertSame(1, preg_match(self::FIGURE_BY_HAND, "translate('max_size_2_mb')"));
        $this->assertSame(1, preg_match(self::FIGURE_BY_HAND, "translate('Ratio 3:1')"));
    }

    public function test_the_views_that_are_left_out_still_hold_fields(): void
    {
        foreach (array_keys(self::NO_FORM) as $view) {
            $this->assertNotSame([], $this->fieldsOf((string) file_get_contents(base_path($view))), "{$view} has no file field any more; take it off the list");
        }
    }

    /** @return iterable<string, string> the source of every view that has a file field, without its comments */
    private function views(): iterable
    {
        $finder = Finder::create()->files()->in(array_map(base_path(...), ['resources/views', 'resources/themes', 'Modules']))->name('*.blade.php')->contains('/type=[\'"]file[\'"]|multi_image_picker|coba/');

        foreach ($finder as $file) {
            $view = str_replace(base_path() . '/', '', $file->getPathname());
            if (!isset(self::NO_FORM[$view])) {
                yield $view => $file->getContents();
            }
        }
    }

    /** @return list<string> */
    private function fieldsOf(string $source): array
    {
        // A comment is blanked and not cut out, so that a field keeps its line.
        $source = preg_replace_callback('/\{\{--.*?--\}\}/s', static fn (array $comment): string => preg_replace('/[^\n]/', ' ', $comment[0]), $source);
        preg_match_all('~<input\b(?>\{\{.*?\}\}|@\w+\s*(\((?:[^()]|(?1))*\))|"(?:\{\{.*?\}\}|[^"])*"|\'(?:\{\{.*?\}\}|[^\'])*\'|[^>"\'])*>~s', $source, $inputs);
        preg_match_all(self::BOXES, $source, $boxes);

        return [...array_values(array_filter($inputs[0], static fn (string $tag): bool => preg_match('/\btype=[\'"]file[\'"]/', $tag) === 1)), ...$boxes[0]];
    }

    private function attribute(string $tag, string $name): ?string
    {
        return preg_match("~(?<![\\w-]){$name}=(?:\"((?:\\{\\{.*?\\}\\}|[^\"])*)\"|'((?:\\{\\{.*?\\}\\}|[^'])*)')~s", $tag, $value) === 1 ? ($value[1] ?: ($value[2] ?? '')) : null;
    }

    /** In the view itself, in one it includes, or in one that includes it. */
    private function hasGuide(string $view, string $purpose): bool
    {
        $named = '~<x-media-guide\s[^>]*\bfor="' . preg_quote($purpose, '~') . '"~';
        $workedOut = '~<x-media-guide\s[^>]*:(?:for|specification)=~';
        $source = (string) file_get_contents(base_path($view));
        if (preg_match($workedOut, $source) === 1) {
            return true;
        }
        $around = [$source, ...$this->included($source)];

        if (preg_match('~resources/(?:views|themes/default)/(.+)\.blade\.php$~', $view, $path) === 1) {
            $name = str_replace('/', '.', $path[1]);
            $around = [...$around, ...array_filter($this->everyView(), static fn (string $other): bool => str_contains($other, "'{$name}'") || str_contains($other, "'theme-views.{$name}'"))];
        }

        return array_filter($around, fn (string $one): bool => preg_match($named, $one) === 1
            // One that is worked out where it stands speaks for the field beside it, and for this field only where there is none.
            || (preg_match($workedOut, $one) === 1 && $this->fieldsOf($one) === [])) !== [];
    }

    /** @return list<string> */
    private function included(string $source, int $deep = 2): array
    {
        preg_match_all('~@include(?:If|When|Unless)?\([^\'"]*[\'"]([\w.\-/:]+)[\'"]~', $source, $names);
        $sources = [];
        foreach (array_unique($names[1]) as $name) {
            foreach (['resources/views/', 'resources/themes/default/'] as $root) {
                $path = base_path($root . str_replace('.', '/', $name) . '.blade.php');
                if (is_file($path)) {
                    $read = (string) file_get_contents($path);
                    $sources = [...$sources, $read, ...($deep > 1 ? $this->included($read, $deep - 1) : [])];
                }
            }
        }

        return $sources;
    }

    /** @return list<string> */
    private function everyView(): array
    {
        static $sources = null;

        return $sources ??= array_values(array_map(static fn (SplFileInfo $file): string => (string) file_get_contents($file->getPathname()), iterator_to_array(
            Finder::create()->files()->in([base_path('resources/views'), base_path('resources/themes')])->name('*.blade.php')->contains('x-media-guide'),
        )));
    }

    /** @return array<string, MediaSpecification> */
    private function specifications(): array
    {
        static $all = null;

        return $all ??= app(MediaSpecifications::class)->all();
    }

    /** @param list<string> $taken */
    private static function lets(array $taken, string $format): bool
    {
        $kinds = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'pdf' => 'application/pdf', 'json' => 'application/json', 'xml' => 'text/xml', 'zip' => 'application/zip'];
        $kind = $kinds[$format] ?? (in_array($format, ['png', 'webp', 'gif'], true) ? "image/{$format}" : "video/{$format}");

        return array_intersect($taken, [".{$format}", $kind, strtok($kind, '/') . '/*', '*', ...(in_array($format, ['jpg', 'jpeg'], true) ? ['.jpg', '.jpeg'] : [])]) !== [];
    }
}
