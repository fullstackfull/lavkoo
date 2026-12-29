<?php

namespace Tests\Unit\Localization;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * The page of the texts writes the key beside a text. A few keys carry the name the platform has inside, or that of its maker, which whoever writes the texts of
 * a shop has never heard of (DEF-PORT-223). The script of the page is run as it is, with a table that only keeps what it is told.
 */
final class TheDeskOfTheTranslatorShowsNoInnerNameTest extends TestCase
{
    private const SCRIPT = __DIR__ . '/../../../public/assets/new/back-end/js/translate.js';

    private const PROGRAM = <<<'JS'
        let columns = [];
        const page = new Proxy(function () {}, {
            get: (_, name) => name === "ready" ? (run) => run() : name === "DataTable" ? (told) => { columns = told.columns; return page; } : name === Symbol.toPrimitive ? () => "" : page,
            apply: () => page,
        });
        global.$ = global.jQuery = page;
        global.document = { documentElement: { dir: "ltr" }, addEventListener() {}, querySelector: () => null, querySelectorAll: () => [], getElementById: () => null };
        global.window = global;
        try { new Function(require("fs").readFileSync(process.argv[1], "utf8"))(); } catch (stopped) { if (!columns.length) throw stopped; }
        const line = JSON.parse(process.argv[2]);
        console.log(columns.slice(1, 3).map((column) => column.render(line, "display", line, { row: 0 })).join("\n"));
        JS;

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function linesThatCarryAName(): array
    {
        return [
            'a look, read in Arabic' => [['key' => 'lavkoo_forest', 'original' => 'The evening look', 'value' => 'المساء'], 'The evening look'],
            'a look, in the list of the English texts' => [['key' => 'lavkoo_pure_ivory', 'original' => null, 'value' => 'The pure look'], 'The pure look'],
            'a name in the middle of a key' => [['key' => 'what_lavkoo_is_drawn_with', 'original' => 'What the shop is drawn with', 'value' => ''], 'What the shop is drawn with'],
            'the maker' => [['key' => 'add_Domain_(For_ex:_demo.6amtech.com)', 'original' => 'Add the domain', 'value' => ''], 'Add the domain'],
        ];
    }

    /** @param array<string, mixed> $line */
    #[DataProvider('linesThatCarryAName')]
    public function test_a_line_whose_key_carries_a_name_shows_its_text_alone(array $line, string $text): void
    {
        $shown = $this->shown($line);

        $this->assertStringContainsString("<bdi dir=\"ltr\" lang=\"en\">{$text}</bdi>", $shown);
        $this->assertStringContainsString("aria-label=\"{$text}\"", $shown);
        $this->assertDoesNotMatchRegularExpression('/lavkoo|6amtech|<code/i', $shown);
    }

    public function test_every_other_key_is_shown_beside_its_text_as_before(): void
    {
        $this->assertStringContainsString('<code dir="ltr">cash_on_delivery_help</code>', $this->shown(['key' => 'cash_on_delivery_help', 'original' => 'Pay when it comes', 'value' => '']));
        $this->assertStringContainsString('<bdi dir="ltr" lang="en">the restaurant</bdi>', $this->shown(['key' => 'the_restaurant', 'original' => null, 'value' => '']));
    }

    /** @param array<string, mixed> $line */
    private function shown(array $line): string
    {
        if ((new Process(['node', '--version']))->run() !== 0) {
            $this->markTestSkipped('node is not installed, so the script cannot be run.');
        }
        $page = new Process(['node', '-e', self::PROGRAM, self::SCRIPT, json_encode($line, JSON_THROW_ON_ERROR)]);
        $page->mustRun();

        return $page->getOutput();
    }
}
