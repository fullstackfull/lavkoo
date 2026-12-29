<?php

namespace App\Services\Documents;

use App\Models\Currency;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The one dress of every sheet the platform gives out: a title with the day it was made, the facts it was asked for, the headings and the rows.
 *
 * The page of the sheet decides what stands where. The dress moves nothing: it only turns written figures and days into real ones and draws the rest.
 */
final class SheetDress
{
    private const GREEN = '053522';
    private const GOLD = 'C9A77E';
    private const CREAM = 'F7F4EA';
    public const SAND = 'E9E1CE';
    private const INK = '16211C';
    private const QUIET = '5C6A63';
    private const LINE = 'E4DDCB';

    private const NARROWEST = 11;
    private const WIDEST = 44;
    private const LINE_HEIGHT = 15;
    private const LINE_HEIGHT_OF_FACTS = 17;
    private const MOST_FOLDED_LINES = 12;
    private const MOST_LINES_OF_A_ROW = 26;
    private const HEIGHT_OF_A_PICTURE_ROW = 52;
    private const HIGHEST_HEAD_THAT_STAYS = 210;

    /** @var array<string, int> the place of a style in the book, by what it is made of */
    private array $styles = [];

    /** @var array<int, int> the most lines a cell of the row takes */
    private array $lines = [];

    private readonly bool $isRightToLeft;

    private int $headings;

    private int $lastColumn;

    private int $lastRow;

    /**
     * @param list<SheetPicture> $pictures one for each row of the table, for its second column, or none
     * @param bool $isCsv the sheet ends as a file of commas, whose writer knows the months in English alone
     */
    public function __construct(private readonly Worksheet $sheet, private readonly array $pictures = [], private readonly bool $isCsv = false)
    {
        $this->isRightToLeft = isReadFromTheRight();
    }

    public function wear(): void
    {
        $this->headings = $this->rowOfTheHeadings();
        $this->lastRow = max($this->headings, $this->sheet->getHighestDataRow());
        $this->lastColumn = $this->lastColumnOf(row: $this->headings);

        $this->sheet->setRightToLeft($this->isRightToLeft);
        $this->sheet->setShowGridlines(false);
        $this->sheet->getParent()?->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11)->getColor()->setRGB(self::INK);

        $this->title();
        $this->facts();
        $this->table();
        $this->nothingToList();
        $this->paper();
        $this->sheet->setSelectedCells('A' . ($this->headings + 1));
    }

    /** Beside the name of a group of facts a cell is left empty, so the headings are the first row that fills its first two cells. */
    private function rowOfTheHeadings(): int
    {
        for ($row = 2; $row < $this->sheet->getHighestDataRow(); $row++) {
            if ($this->textAt(column: 1, row: $row) !== '' && $this->textAt(column: 2, row: $row) !== '') {
                return $row;
            }
        }

        return $this->sheet->getHighestDataRow();
    }

    private function lastColumnOf(int $row): int
    {
        $column = Coordinate::columnIndexFromString($this->sheet->getHighestDataColumn());

        while ($column > 1 && $this->textAt(column: $column, row: $row) === '') {
            $column--;
        }

        return $column;
    }

    private function textAt(int $column, int $row): string
    {
        $address = Coordinate::stringFromColumnIndex($column) . $row;

        return $this->sheet->cellExists($address) ? trim((string) $this->sheet->getCell($address)->getValue(), " \n\r\t\u{00A0}") : '';
    }

    private function title(): void
    {
        $title = new RichText();
        $name = $title->createTextRun($this->textAt(column: 1, row: 1))->getFont();
        $name?->setBold(true)->setSize(17)->setColor(new Color('FF' . self::CREAM));
        $made = $title->createTextRun("\n" . $this->whenItWasMadeAndByWhom())->getFont();
        $made?->setSize(10)->setColor(new Color('FF' . self::GOLD));

        $this->sheet->setCellValue('A1', $title);
        $this->join(from: 1, to: $this->lastColumn, row: 1);
        $this->sheet->getStyle($this->across(row: 1))->applyFromArray([
            'fill' => $this->filled(colour: self::GREEN),
            'alignment' => $this->aligned(isFigure: false, vertical: Alignment::VERTICAL_CENTER, indent: 1),
        ]);
        $this->sheet->getRowDimension(1)->setRowHeight(60);
    }

    private function whenItWasMadeAndByWhom(): string
    {
        return translate('made_on') . ' ' . dateForItsReaders(date: now(), format: 'j F Y, H:i') . str_repeat("\u{2003}", 2) . getWebConfig(name: 'company_name');
    }

    private function facts(): void
    {
        for ($row = 2; $row < $this->headings; $row++) {
            $lines = 1;

            for ($column = 1; $column <= $this->lastColumn; $column++) {
                $text = $this->textAt(column: $column, row: $row);
                $next = $this->nextFilledColumn(after: $column, row: $row);

                if ($text !== '') {
                    $this->sheet->setCellValue(Coordinate::stringFromColumnIndex($column) . $row, $column === 1 ? $this->nameOfFacts(text: $text) : $this->pairs(text: $text));
                    $this->join(from: $column, to: min($this->lastColumn, $next - 1), row: $row);
                    $lines = max($lines, substr_count($text, "\n") + 1);
                }

                $column = $next - 1;
            }

            $this->sheet->getStyle($this->across(row: $row))->applyFromArray([
                'fill' => $this->filled(colour: self::CREAM),
                'alignment' => $this->aligned(isFigure: false, vertical: Alignment::VERTICAL_CENTER, indent: 1),
                'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::LINE]]],
            ]);
            $this->sheet->getRowDimension($row)->setRowHeight($lines * self::LINE_HEIGHT_OF_FACTS + 9);
        }
    }

    private function nextFilledColumn(int $after, int $row): int
    {
        for ($column = $after + 1; $column <= $this->lastColumn; $column++) {
            if ($this->textAt(column: $column, row: $row) !== '') {
                break;
            }
        }

        return $column;
    }

    private function nameOfFacts(string $text): RichText
    {
        $name = new RichText();
        $name->createTextRun($text)->getFont()?->setBold(true)->setColor(new Color('FF' . self::GREEN));

        return $name;
    }

    /** Each line reads "what: how much": the first half is quiet, the second is what a reader looks for. */
    private function pairs(string $text): RichText
    {
        $pairs = new RichText();

        foreach (explode("\n", $text) as $place => $line) {
            [$name, $value] = array_pad(explode(': ', trim($line), 2), 2, null);
            $before = $place === 0 ? '' : "\n";

            if ($value !== null) {
                $pairs->createTextRun($before . $name . ': ')->getFont()?->setColor(new Color('FF' . self::QUIET));
            }

            $pairs->createTextRun($value === null ? $before . $name : $this->inItsOwnOrder(text: $value))->getFont()?->setBold(true)->setColor(new Color('FF' . self::INK));
        }

        return $pairs;
    }

    /** A telephone number keeps its plus at its front between Arabic words. */
    private function inItsOwnOrder(string $text): string
    {
        return preg_match('/^\+\d/', $text) ? "\u{200E}" . $text : $text;
    }

    private function table(): void
    {
        $currencies = $this->currencies();

        for ($column = 1; $column <= $this->lastColumn; $column++) {
            $letter = Coordinate::stringFromColumnIndex($column);
            $texts = [];

            for ($row = $this->headings + 1; $row <= $this->lastRow; $row++) {
                $texts[$row] = $this->textAt(column: $column, row: $row);
            }

            $values = $this->valuesOf(texts: $texts, currencies: $currencies);

            $figures = count(array_filter($values, static fn (?SheetValue $value): bool => $value !== null && !$value->isDay));
            $isFigures = $figures > 0 && $figures * 2 >= count(array_filter($texts, static fn (string $text): bool => $text !== ''));
            $heading = $this->textAt(column: $column, row: $this->headings);
            $width = $this->widthOf(texts: $texts, heading: $heading, column: $column);

            $this->sheet->getColumnDimension($letter)->setAutoSize(false)->setWidth($width);
            $this->sheet->setCellValue($letter . $this->headings, $heading);
            $this->sheet->getStyle($letter . $this->headings)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => self::GREEN]],
                'fill' => $this->filled(colour: self::SAND),
                'alignment' => $this->aligned(isFigure: $isFigures, vertical: Alignment::VERTICAL_CENTER, indent: 1),
                'borders' => ['bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => self::GOLD]]],
            ]);

            foreach ($texts as $row => $text) {
                $value = $values[$row];

                if ($this->isCsv && $value?->isDay) {
                    [$text, $value] = [$value->dayInWords(), null];
                }

                $this->cell(address: $letter . $row, text: $text, value: $value, isFigures: $isFigures);
                $this->raise(row: $row, lines: $this->linesOf(text: $text, width: $width));
            }

            $this->raise(row: $this->headings, lines: $this->linesOf(text: $heading, width: $width));
        }

        foreach ($this->pictures as $place => $picture) {
            $row = $this->headings + 1 + $place;
            $picture->drawn()->setCoordinates('B' . $row)->setWorksheet($this->sheet);
            $this->sheet->getRowDimension($row)->setRowHeight(max(self::HEIGHT_OF_A_PICTURE_ROW, $this->sheet->getRowDimension($row)->getRowHeight()));
        }
    }

    /** A table without a row says so, so that nobody takes it for a sheet that broke off. */
    private function nothingToList(): void
    {
        if ($this->lastRow > $this->headings) {
            return;
        }

        $row = $this->headings + 1;
        $this->sheet->setCellValue('A' . $row, translate('no_data_found'));
        $this->join(from: 1, to: $this->lastColumn, row: $row);
        $this->sheet->getStyle($this->across(row: $row))->applyFromArray([
            'font' => ['color' => ['rgb' => self::QUIET]],
            'alignment' => $this->aligned(isFigure: false, vertical: Alignment::VERTICAL_CENTER, indent: 1),
        ]);
        $this->sheet->getRowDimension($row)->setRowHeight(36);
    }

    /**
     * A column in which one number carries its plus, or is longer than any figure, holds telephone numbers or numbers of papers, and none of them is a figure.
     *
     * @param array<int, string> $texts
     * @param list<string> $currencies
     *
     * @return array<int, ?SheetValue>
     */
    private function valuesOf(array $texts, array $currencies): array
    {
        $isOfNames = preg_grep('/^\+\d|^\d{10,}$/', $texts) !== [];

        return array_map(static fn (string $text): ?SheetValue => $text === '' || $isOfNames ? null : SheetValue::behind(written: $text, currencies: $currencies), $texts);
    }

    private function cell(string $address, string $text, ?SheetValue $value, bool $isFigures): void
    {
        $isArabic = (bool) preg_match('/\p{Arabic}/u', $text);
        $format = $value?->format ?? NumberFormat::FORMAT_TEXT;
        $key = implode('|', [$format, (int) $isArabic, (int) $isFigures]);

        if ($text !== '') {
            $this->sheet->setCellValueExplicit($address, $value?->value ?? $text, $value === null ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
        }

        if (!isset($this->styles[$key])) {
            $this->sheet->getStyle($address)->applyFromArray([
                'numberFormat' => ['formatCode' => $format],
                'alignment' => $this->aligned(isFigure: $isFigures, vertical: Alignment::VERTICAL_CENTER, indent: 1, readsRightToLeft: $isArabic || ($value?->isDay && $this->isRightToLeft)),
                'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::LINE]]],
            ]);
            $this->styles[$key] = $this->sheet->getCell($address)->getXfIndex();
        }

        $this->sheet->getCell($address)->setXfIndex($this->styles[$key]);
    }

    /** @param array<int, string> $texts */
    private function widthOf(array $texts, string $heading, int $column): float
    {
        if ($column === 2 && $this->pictures !== []) {
            return 16;
        }

        $longest = 0;

        foreach ($texts as $text) {
            foreach (explode("\n", $text) as $line) {
                $longest = max($longest, mb_strlen($line));
            }
        }

        $longestWord = max(array_map(mb_strlen(...), explode(' ', $heading)));

        return min(self::WIDEST, max(self::NARROWEST, $longest * 1.1 + 2, min(mb_strlen($heading), max($longestWord, 14)) * 1.15 + 5));
    }

    private function linesOf(string $text, float $width): int
    {
        $written = explode("\n", $text);
        $folded = array_sum(array_map(static fn (string $line): int => max(1, (int) ceil(mb_strlen($line) * 1.1 / $width)), $written));

        return min(self::MOST_LINES_OF_A_ROW, max(count($written), min(self::MOST_FOLDED_LINES, $folded)));
    }

    private function raise(int $row, int $lines): void
    {
        $this->lines[$row] = max($this->lines[$row] ?? 1, $lines);
        $this->sheet->getRowDimension($row)->setRowHeight($this->lines[$row] * self::LINE_HEIGHT + 9);
    }

    /** @return list<string> */
    private function currencies(): array
    {
        return Currency::query()->get(['code', 'symbol'])->flatMap(static fn (Currency $currency): array => [trim((string) $currency->code), trim((string) $currency->symbol)])->unique()->values()->all();
    }

    private function paper(): void
    {
        $head = 0;

        for ($row = 1; $row <= $this->headings; $row++) {
            $head += $this->sheet->getRowDimension($row)->getRowHeight();
        }

        if ($head <= self::HIGHEST_HEAD_THAT_STAYS) {
            $this->sheet->freezePane('A' . ($this->headings + 1));
        }

        $this->sheet->getPageSetup()
            ->setPaperSize($this->lastColumn > 14 ? PageSetup::PAPERSIZE_A3 : PageSetup::PAPERSIZE_A4)
            ->setOrientation($this->lastColumn > 6 ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd($this->headings, $this->headings);
        $this->sheet->getPageMargins()->setTop(0.4)->setBottom(0.6)->setLeft(0.4)->setRight(0.4);
        $this->sheet->getHeaderFooter()->setOddFooter('&C&9&P / &N');
    }

    private function join(int $from, int $to, int $row): void
    {
        if ($to > $from) {
            $this->sheet->mergeCells(Coordinate::stringFromColumnIndex($from) . $row . ':' . Coordinate::stringFromColumnIndex($to) . $row);
        }
    }

    private function across(int $row): string
    {
        return 'A' . $row . ':' . Coordinate::stringFromColumnIndex($this->lastColumn) . $row;
    }

    /** @return array{fillType: string, startColor: array{rgb: string}} */
    private function filled(string $colour): array
    {
        return ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $colour]];
    }

    /** @return array<string, mixed> words begin where their reader begins, and the last digits of figures stand under each other in every language */
    private function aligned(bool $isFigure, string $vertical, int $indent = 0, ?bool $readsRightToLeft = null): array
    {
        return [
            'horizontal' => $isFigure || $this->isRightToLeft ? Alignment::HORIZONTAL_RIGHT : Alignment::HORIZONTAL_LEFT,
            'vertical' => $vertical,
            'wrapText' => true,
            'indent' => $indent,
            'readOrder' => $readsRightToLeft ?? $this->isRightToLeft ? Alignment::READORDER_RTL : Alignment::READORDER_LTR,
        ];
    }
}
