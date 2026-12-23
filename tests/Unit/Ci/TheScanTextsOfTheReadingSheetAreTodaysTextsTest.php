<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * A native reader answers on one sheet, so the sheet has to hold the words the product shows today (`k:298`, `k:299`).
 *
 * The two sentences of the server are compared with the language files. The twelve of the seller app live in another repository, whose own
 * test pins them; what is held here is that the sheet asks about every one of them. And an answer without a name and a date is no answer.
 */
class TheScanTextsOfTheReadingSheetAreTodaysTextsTest extends TestCase
{
    private const SHEET = 'docs/gcc/audits/2026-11-26-arabic-native-read-sheet.md';

    private const SERVER_TEXTS = [
        'the_scanned_code_matches_more_than_one_product',
        'the_country_must_be_one_of_the_configured_storefront_countries',
    ];

    private const APP_TEXTS = [
        'scan_shared_code_title', 'scan_shared_code_choose_country', 'scan_shared_code_open_list', 'scan_open_product_list',
        'scan_market_unavailable', 'scan_country_sa', 'scan_country_ae', 'scan_country_kw', 'scan_country_qa', 'scan_country_bh',
        'scan_country_om', 'scan_item_or_add_from_item',
    ];

    public function test_the_two_server_sentences_are_the_ones_the_language_files_hold(): void
    {
        $rows = $this->rows();

        foreach (self::SERVER_TEXTS as $key) {
            $this->assertArrayHasKey($key, $rows, $key . ' is not on the sheet.');
            [$english, $arabic] = $rows[$key];

            $this->assertSame($this->textOf(locale: 'en', key: $key), $english, $key . ': the English of the sheet is not today\'s.');
            $this->assertSame($this->textOf(locale: 'sa', key: $key), $arabic, $key . ': the Arabic of the sheet is not today\'s, so a reader would approve words nobody shows.');
            $this->assertSame($this->textOf(locale: 'ae', key: $key), $arabic, $key . ': the sheet says one text for `sa` and `ae`, and the two files differ.');
        }
    }

    public function test_the_two_server_sentences_have_a_text_in_every_language_the_panel_offers(): void
    {
        foreach (glob($this->root() . '/resources/lang/*/new-messages.php') ?: [] as $file) {
            $texts = require $file;
            foreach (self::SERVER_TEXTS as $key) {
                $this->assertNotSame('', trim((string) ($texts[$key] ?? '')), $key . ' has no text in ' . basename(dirname($file)) . '.');
            }
        }
    }

    public function test_the_sheet_asks_about_every_scan_text_of_the_seller_app(): void
    {
        $rows = $this->rows();

        $this->assertSame([], array_values(array_diff(self::APP_TEXTS, array_keys($rows))), 'scan texts of the app the reader is not asked about');
        foreach (self::APP_TEXTS as $key) {
            $this->assertMatchesRegularExpression('/[\x{0600}-\x{06FF}]/u', $rows[$key][1], $key . ' has no Arabic on the sheet.');
        }
    }

    public function test_an_answer_carries_a_name_and_a_date(): void
    {
        foreach ($this->rows() as $key => $cells) {
            $answer = trim((string) end($cells));
            $this->assertTrue(
                $answer === '' || preg_match('/\S.*,\s*\S.*,\s*20\d\d-\d\d-\d\d$/u', $answer) === 1,
                $key . ': "' . $answer . '" is not an answer, a name and a date.',
            );
        }
    }

    public function test_the_reader_is_sent_to_the_sheet_and_every_picture_of_it_is_here(): void
    {
        $this->assertStringContainsString(basename(self::SHEET), $this->contentsOf('docs/gcc/reviews/R5-native-arabic-reader.md'), 'the reader\'s own page does not link the sheet.');

        preg_match_all('/!\[[^\]]*\]\(\.\/([^)]+)\)/', $this->contentsOf(self::SHEET), $pictures);
        $this->assertCount(6, $pictures[1], 'three screens at two text sizes');
        foreach ($pictures[1] as $picture) {
            $this->assertFileExists($this->root() . '/' . dirname(self::SHEET) . '/' . $picture);
        }
    }

    /** @return array<string, list<string>> the cells after the key, by key */
    private function rows(): array
    {
        preg_match_all('/^\| `([a-z_]+)` \| (.*) \|$/mu', $this->contentsOf(self::SHEET), $found, PREG_SET_ORDER);

        return array_column(array_map(static fn (array $row): array => [$row[1], array_map('trim', explode(' | ', $row[2] . ' '))], $found), 1, 0);
    }

    private function textOf(string $locale, string $key): string
    {
        return (string) ((require $this->root() . '/resources/lang/' . $locale . '/new-messages.php')[$key] ?? '');
    }

    private function contentsOf(string $path): string
    {
        return (string) file_get_contents($this->root() . '/' . $path);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
