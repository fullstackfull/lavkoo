<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Models\Product;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Trade\RemoteValue;
use App\Services\SalesChannels\Sync\ProductMatcher;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\DB;

/**
 * Which of our products an article of Odoo may be, by its codes. A code is evidence and no proof: it counts only while one thing here and one thing there have it, in the market and the
 * company of the scope.
 */
final readonly class FindsOurProduct
{
    public function __construct(private ProductMatcher $matcher, private LinesOfAProduct $lines, private ReadsOdoo $odoo)
    {
    }

    /** @param list<RemoteRecord> $variants @return list<array{variant: int, product_id: int, line: string, name: string, by: string}> */
    public function candidatesOf(OdooScope $scope, array $variants): array
    {
        $found = [];
        foreach ($variants as $variant) {
            $sku = RemoteValue::text(record: $variant, field: 'default_code');
            $barcode = RemoteValue::text(record: $variant, field: 'barcode');
            $matches = [
                ...array_map(static fn (array $match): array => [$match['product_id'], $match['variant_key'], $match['reason']], $this->matcher->candidates(sku: $sku, barcode: $barcode, country: $scope->storefrontCountry ?: null)),
                ...$this->digital(array_values(array_filter([$sku, $barcode]))),
            ];
            foreach ($matches as [$product, $line, $by]) {
                $found[] = ['variant' => $variant->ref->id, 'product_id' => $product, 'line' => $line, 'name' => '', 'by' => $by];
            }
        }
        $names = $this->namesInTheMarket(scope: $scope, ids: array_values(array_unique(array_column($found, 'product_id'))));

        return array_values(array_map(
            static fn (array $candidate): array => ['name' => $names[$candidate['product_id']]] + $candidate,
            array_filter($found, static fn (array $candidate): bool => isset($names[$candidate['product_id']])),
        ));
    }

    /**
     * The one product it is, with the line of each variant: every variant leads to one line of one product, no two to the same, and nothing else in the company has those codes.
     *
     * @param list<RemoteRecord> $variants
     * @param list<array{variant: int, product_id: int, line: string, name: string, by: string}> $candidates
     * @return array{product_id: int, lines: array<int, string>}|null
     */
    public function sureOne(OdooScope $scope, array $variants, array $candidates): ?array
    {
        $variants = array_filter($variants, static fn (RemoteRecord $variant): bool => RemoteValue::yes(record: $variant, field: 'active'));
        if ($variants === [] || count(array_unique(array_column($candidates, 'product_id'))) !== 1) {
            return null;
        }
        $product = Product::withoutGlobalScopes()->find($candidates[0]['product_id']);
        $keys = array_map(static fn (Line $line): string => $line->key, ($product === null ? null : $this->lines->of($product)) ?? []);
        $lines = [];
        foreach ($variants as $variant) {
            $own = array_values(array_unique(array_column(array_filter($candidates, static fn (array $candidate): bool => $candidate['variant'] === $variant->ref->id), 'line')));
            if (count($own) !== 1 || !in_array($own[0], $keys, true) || in_array($own[0], $lines, true) || !$this->isAlone(scope: $scope, variant: $variant)) {
                return null;
            }
            $lines[$variant->ref->id] = $own[0];
        }

        return ['product_id' => $product->id, 'lines' => $lines];
    }

    private function isAlone(OdooScope $scope, RemoteRecord $variant): bool
    {
        foreach (['default_code', 'barcode'] as $field) {
            $code = RemoteValue::text(record: $variant, field: $field);
            if ($code !== null && $this->odoo->count(scope: $scope, model: OdooTemplates::VARIANT, where: [[$field, '=', $code], ['active', 'in', [true, false]]]) !== 1) {
                return false;
            }
        }

        return true;
    }

    /** The matcher of the marketplaces knows only goods that are sent. @param list<string> $codes @return list<array{0: int, 1: string, 2: string}> */
    private function digital(array $codes): array
    {
        if ($codes === []) {
            return [];
        }
        $products = DB::table('products')->where(['added_by' => 'admin', 'product_type' => 'digital'])
            ->where(static fn ($query) => $query->whereIn('code', $codes)->orWhereIn('barcode', $codes))->pluck('id');
        $kinds = DB::table('digital_product_variations')->whereIn('sku', $codes)->get(['product_id', 'variant_key']);

        return [
            ...$products->map(static fn (int $id): array => [$id, '', 'product_code'])->all(),
            ...$kinds->map(static fn (object $kind): array => [(int) $kind->product_id, (string) $kind->variant_key, 'variant_sku'])->all(),
        ];
    }

    /** @param list<int> $ids @return array<int, string> */
    private function namesInTheMarket(OdooScope $scope, array $ids): array
    {
        return DB::table('products')->whereIn('id', $ids)->where('added_by', 'admin')
            ->when($scope->storefrontCountry !== '' && StorefrontCatalog::columnReady(), static fn ($query) => $query->where(StorefrontCatalog::COLUMN, $scope->storefrontCountry))
            ->pluck('name', 'id')->map(strval(...))->all();
    }
}
