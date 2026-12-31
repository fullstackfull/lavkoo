<?php

namespace App\Services\Catalog\Sheets;

use App\Models\Product;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Catalog\ProductSheet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Finds the product each line of a sheet is about, by its code, by the code of one of its kinds or by its barcode, among the goods of whoever brought it.
 *
 * It asks the shop once for some hundreds of lines and not once for each, and remembers what it has read, so that a code that stands twice is told.
 */
final class ReadingOfASheet
{
    public const ADD = 'add';
    public const CHANGE = 'change';
    public const BOTH = 'both';

    public const MODES = [self::ADD, self::CHANGE, self::BOTH];

    public const IS_NEW = 'new';
    public const IS_CHANGED = 'changed';
    public const IS_THE_SAME = 'same';
    public const IS_REFUSED = 'refused';

    /** What a product cannot begin without. */
    private const NEEDED = ['name', 'category_id', 'unit', 'unit_price'];

    /** @var array<string, true> */
    private array $met = [];

    /** @var array<string, array{0: int, 1: string}>|null the products of this shop by the codes of their kinds */
    private ?array $kindsByCode = null;

    public function __construct(private readonly ProductCodeScope $codes, private readonly LineAgainstItsProduct $line)
    {
    }

    /** A sheet with none of these is one of new products only, as it always was. */
    public static function namesItsProducts(array $columns): bool
    {
        return array_intersect([FullSheet::CODE, FullSheet::BARCODE], $columns) !== [];
    }

    /** @return list<string> the columns of a sheet nobody knows */
    public static function strangeColumns(array $columns): array
    {
        return array_values(array_diff(array_map(strval(...), $columns), [...FullSheet::columns(), ...array_keys(ProductSheet::COLUMNS), FullSheet::WHY, '']));
    }

    /** @return array<string, string> the cells that hold something, as they are written */
    public static function filled(array $row): array
    {
        $cells = [];
        foreach ($row as $column => $cell) {
            $written = match (true) {
                is_bool($cell) => $cell ? '1' : '0',
                is_float($cell) => rtrim(rtrim(number_format($cell, 6, '.', ''), '0'), '.'),
                is_scalar($cell) => trim((string) $cell),
                default => '',
            };
            if ($written !== '' && $column !== '' && $column !== FullSheet::WHY) {
                $cells[(string) $column] = $written;
            }
        }

        return $cells;
    }

    /**
     * @param array<int, array<string, string>> $lines the filled cells by the line of the sheet
     * @param array{mode: string, country: ?string, seller_id: ?int} $asked
     * @return array<int, array{is: string, product_id: ?int, name: ?string, variant: ?string, change: array<string, mixed>, reason: ?string, column: ?string}>
     */
    public function read(array $lines, array $asked): array
    {
        $codes = array_filter(array_column($lines, FullSheet::CODE));
        $barcodes = array_filter(array_column($lines, FullSheet::BARCODE));
        $holders = $codes === [] && $barcodes === [] ? collect() : $this->codes->restrictToCountry(query: DB::table('products'), country: $asked['country'])
            ->where(static fn ($any) => $any->whereIn('code', $codes)->orWhereIn('barcode', $barcodes))->get(['id', 'code', 'barcode']);
        $byCode = $holders->groupBy(static fn (object $holder): string => self::key($holder->code));
        $byBarcode = $holders->groupBy(static fn (object $holder): string => self::key($holder->barcode));

        $found = [];
        foreach ($lines as $number => $cells) {
            $code = $cells[FullSheet::CODE] ?? null;
            $ids = $code !== null ? $byCode->get(self::key($code)) : (isset($cells[FullSheet::BARCODE]) ? $byBarcode->get(self::key($cells[FullSheet::BARCODE])) : null);
            $found[$number] = ['ids' => $ids?->pluck('id')->all() ?? [], 'variant' => $cells[FullSheet::VARIANT] ?? null];
            if ($found[$number]['ids'] === [] && $code !== null && $found[$number]['variant'] === null && ($kind = $this->kindOfTheCode(code: $code, asked: $asked)) !== null) {
                $found[$number] = ['ids' => [$kind[0]], 'variant' => $kind[1]];
            }
        }

        $ids = array_unique(array_merge([], ...array_column($found, 'ids')));
        $products = $this->ownProducts(asked: $asked)->with('translations')->whereIn('id', $ids)->get()->keyBy('id');
        $taxes = FullSheet::taxesOf(productIds: $products->keys()->all());

        $read = [];
        foreach ($lines as $number => $cells) {
            $own = array_values(array_filter($found[$number]['ids'], static fn (int $id): bool => $products->has($id)));
            $product = $own === [] ? null : $products[$own[0]];
            $reason = $this->reasonOfTheMatch(cells: $cells, mode: $asked['mode'], isHeldByAnother: $found[$number]['ids'] !== [] && $own === [], own: $own, variant: $found[$number]['variant']);
            $barcode = $cells[FullSheet::BARCODE] ?? null;
            if ($reason === null && $barcode !== null && $byBarcode->get(self::key($barcode))?->contains(static fn (object $holder): bool => $holder->id !== $product?->id)) {
                $reason = ['another_product_has_this_code', FullSheet::BARCODE];
            }

            $answer = ['product_id' => $product?->id, 'name' => $product?->getRawOriginal('name') ?? $cells['name'] ?? $cells[FullSheet::CODE] ?? null, 'change' => [], 'reason' => $reason[0] ?? null, 'column' => $reason[1] ?? null, 'variant' => $found[$number]['variant']];
            if ($reason === null) {
                $answer = ($product ? $this->line->changes(product: $product, cells: $cells, variant: $found[$number]['variant'], taxIds: $taxes[$product->id] ?? []) : $this->ofANewOne(cells: $cells)) + $answer;
            }
            $read[$number] = $answer + ['is' => match (true) {
                $answer['reason'] !== null => self::IS_REFUSED,
                $product === null => self::IS_NEW,
                $answer['change'] === [] => self::IS_THE_SAME,
                default => self::IS_CHANGED,
            }];
        }

        return $read;
    }

    /**
     * @param array<string, string> $cells
     * @param list<int> $own
     * @return array{0: string, 1: ?string}|null
     */
    private function reasonOfTheMatch(array $cells, string $mode, bool $isHeldByAnother, array $own, ?string $variant): ?array
    {
        $isNamed = isset($cells[FullSheet::CODE]) || isset($cells[FullSheet::BARCODE]);
        $met = $isNamed ? ($own[0] ?? self::key($cells[FullSheet::CODE] ?? $cells[FullSheet::BARCODE])) . '|' . $variant : null;
        $isTwice = $met !== null && isset($this->met[$met]);
        if ($met !== null) {
            $this->met[$met] = true;
        }

        return match (true) {
            $isTwice => ['this_code_stands_twice_in_the_sheet', FullSheet::CODE],
            $isHeldByAnother => ['another_product_has_this_code', FullSheet::CODE],
            count($own) > 1 => ['more_than_one_product_has_this_code', FullSheet::CODE],
            $own !== [] => $mode === self::ADD ? ['there_is_a_product_with_this_code_already', FullSheet::CODE] : null,
            $mode === self::CHANGE => [$isNamed ? 'there_is_no_product_with_this_code' : 'the_line_names_no_code', FullSheet::CODE],
            $variant !== null => ['a_product_with_kinds_is_begun_on_its_page', FullSheet::VARIANT],
            default => null,
        };
    }

    /**
     * @param array<string, string> $cells
     * @return array{change: array<string, mixed>, reason: ?string, column: ?string}
     */
    private function ofANewOne(array $cells): array
    {
        foreach (self::NEEDED as $column) {
            if (!isset($cells[$column])) {
                return ['change' => [], 'reason' => 'is_empty_and_has_to_be_filled', 'column' => $column];
            }
        }
        foreach ($cells as $column => $cell) {
            $reason = $column === 'current_stock' && (int) $cell < 0 ? 'this_cell_holds_what_it_cannot' : $this->line->faultOf(column: $column, cell: $cell);
            if ($reason !== null) {
                return ['change' => [], 'reason' => $reason, 'column' => $column];
            }
        }
        $discount = (float) ($cells['discount'] ?? 0);
        if (FullSheet::isShare(type: $cells['discount_type'] ?? 'flat') ? $discount > 100 : $discount > 0 && $discount >= (float) $cells['unit_price']) {
            return ['change' => [], 'reason' => 'bulk_reason_discount_not_below_price', 'column' => 'discount'];
        }

        return ['change' => array_map(static fn (string $cell): array => [null, $cell], array_intersect_key($cells, array_flip(['name', 'unit_price', 'current_stock']))), 'reason' => null, 'column' => null];
    }

    /** @return array{0: int, 1: string}|null */
    private function kindOfTheCode(string $code, array $asked): ?array
    {
        if ($this->kindsByCode === null) {
            $this->kindsByCode = [];
            foreach ($this->ownProducts(asked: $asked)->setEagerLoads([])->where('variation', 'like', '%"sku"%')->select(['id', 'variation'])->toBase()->cursor() as $product) {
                foreach ((array) json_decode((string) $product->variation, true) as $kind) {
                    if (is_array($kind) && ($kind['sku'] ?? '') !== '' && isset($kind['type'])) {
                        $this->kindsByCode[self::key((string) $kind['sku'])] ??= [(int) $product->id, (string) $kind['type']];
                    }
                }
            }
        }

        return $this->kindsByCode[self::key($code)] ?? null;
    }

    /** What an employee or a seller may not see in the lists of the panel is not theirs to change by a sheet either: the scopes of the request stand. */
    private function ownProducts(array $asked): Builder
    {
        $products = Product::withoutGlobalScope('translate');
        $asked['seller_id'] === null ? $products->where('added_by', 'admin') : $products->where(['added_by' => 'seller', 'user_id' => $asked['seller_id']]);

        return $this->codes->restrictToCountry(query: $products, country: $asked['country']);
    }

    private static function key(mixed $code): string
    {
        return mb_strtolower(trim((string) $code));
    }
}
