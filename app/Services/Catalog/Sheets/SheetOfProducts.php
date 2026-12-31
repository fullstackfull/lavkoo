<?php

namespace App\Services\Catalog\Sheets;

use App\Models\ProductWork;
use App\Models\ProductWorkLine;
use App\Services\Catalog\Works\ProductWorks;
use Illuminate\Http\UploadedFile;
use Rap2hpoutre\FastExcel\FastExcel;
use Throwable;

/**
 * A sheet that was brought to change products, or to bring more new ones than a page can wait for: it is read against the shop first, what it would do is
 * shown, and nothing is written before a person says so.
 */
final class SheetOfProducts
{
    public const MOST = 5000;

    /** The field in which the page says whether new ones begin, those that are there change, or both. */
    public const DOES = 'sheet_does';

    /** New products only, and no more than these, are taken at once, as they always were. */
    private const TAKEN_AT_ONCE = 300;

    private const LINES_AT_A_TIME = 500;

    /** The line of a sheet its first product stands in: the names of the columns stand above it. */
    private const FIRST_LINE = 2;

    public function __construct(private readonly ReadingOfASheet $reading, private readonly FullSheet $sheet, private readonly ProductWorks $works)
    {
    }

    /**
     * @param mixed $mode one of {@see ReadingOfASheet::MODES}; anything else is new products only
     * @param array{admin_id?: ?int, seller_id?: ?int, by_name: ?string} $by
     * @return ProductWork|array{message: string, faults: list<array<string, mixed>>}|null null for a sheet of a few new products, which is taken the way it always was
     */
    public function look(?UploadedFile $file, mixed $mode, ?string $country, int|string|null $shopId, array $by): ProductWork|array|null
    {
        if ($file === null || !ProductWorks::areKept()) {
            return null;
        }
        $mode = in_array($mode, ReadingOfASheet::MODES, true) ? $mode : ReadingOfASheet::ADD;

        try {
            $rows = (new FastExcel())->import($file);
        } catch (Throwable) {
            return null;
        }

        $columns = array_keys($rows->first() ?? []);
        if ($rows->isEmpty() || ($mode === ReadingOfASheet::ADD && !ReadingOfASheet::namesItsProducts(columns: $columns) && $rows->count() <= self::TAKEN_AT_ONCE)) {
            return null;
        }
        if ($rows->count() > self::MOST) {
            return ['message' => translate('a_sheet_holds_at_most_this_many_lines') . ' ' . number_format(self::MOST), 'faults' => []];
        }
        $strange = ReadingOfASheet::strangeColumns(columns: $columns);
        if ($strange !== []) {
            return ['message' => translate('the_columns_are_not_those_of_the_sheet'), 'faults' => array_map(static fn (string $column): array => ['line' => 1, 'column' => $column, 'isKnown' => false, 'product' => ''], $strange)];
        }

        $asked = ['mode' => $mode, 'country' => $country, 'seller_id' => $by['seller_id'] ?? null];
        $counts = array_fill_keys([ReadingOfASheet::IS_NEW, ReadingOfASheet::IS_CHANGED, ReadingOfASheet::IS_THE_SAME, ReadingOfASheet::IS_REFUSED], 0);
        $lines = [];
        foreach ($rows->map(ReadingOfASheet::filled(...))->filter()->chunk(self::LINES_AT_A_TIME) as $chunk) {
            foreach ($this->reading->read(lines: $chunk->mapWithKeys(static fn (array $cells, int $place): array => [$place + self::FIRST_LINE => $cells])->all(), asked: $asked) as $number => $read) {
                $counts[$read['is']]++;
                if ($read['is'] !== ReadingOfASheet::IS_THE_SAME) {
                    $lines[] = [
                        'line' => $number, 'product_id' => $read['is'] === ReadingOfASheet::IS_CHANGED ? $read['product_id'] : null, 'name' => $read['name'],
                        'asked' => ['cells' => $chunk[$number - self::FIRST_LINE], 'variant' => $read['variant'], 'is_new' => $read['is'] === ReadingOfASheet::IS_NEW],
                        'change' => $read['reason'] === null ? $read['change'] : ['column' => $read['column']], 'reason' => $read['reason'],
                    ];
                }
            }
        }

        ProductWork::where('kind', ProductWork::SHEET)->where('state', ProductWork::SEEN)->where('admin_id', $by['admin_id'] ?? null)->where('seller_id', $by['seller_id'] ?? null)->delete();

        return $this->works->start(
            kind: ProductWork::SHEET,
            settings: $asked + ['shop_id' => $shopId, 'file' => mb_substr($file->getClientOriginalName(), 0, 120), 'columns' => array_values(array_filter($columns, static fn (mixed $column): bool => $column !== '' && $column !== FullSheet::WHY)), 'counts' => $counts],
            lines: $lines, by: $by, state: ProductWork::SEEN,
        );
    }

    /** The refused lines as they came, each with why, to be put right and brought again. */
    public function writeTheRefused(ProductWork $work, string $path): void
    {
        $this->sheet->write(path: $path, columns: [...$work->settings['columns'], FullSheet::WHY], lines: (static function () use ($work): iterable {
            foreach ($work->lines()->where('state', ProductWorkLine::REFUSED)->orderBy('line')->cursor() as $line) {
                $column = $line->change['column'] ?? null;
                yield $line->asked['cells'] + [FullSheet::WHY => ($column === null ? '' : $column . ': ') . translate($line->reason)];
            }
        })());
    }
}
