<?php

namespace App\Services\Catalog;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\ProductPriceChange;
use App\Models\StockMovement;
use App\Services\Marketplace\TheTrailAsAStory;
use App\Utils\Helpers;
use Illuminate\Support\Facades\Schema;

/** What became of one product: its prices, its stock and the rest of it, the newest first and who did it. */
final class HistoryOfAProduct
{
    private const LINES = 6;

    /** @return array{prices: list<array<string, mixed>>, stock: list<array<string, mixed>>, rest: list<array<string, mixed>>, stockPage: ?string} */
    public static function of(Product $product): array
    {
        return [
            'prices' => self::prices(product: $product),
            'stock' => self::stock(product: $product),
            'rest' => self::rest(product: $product),
            'stockPage' => Helpers::module_permission_check('marketplace') ? route('admin.marketplace.inventory-adjustments.index', ['product_id' => $product->id]) : null,
        ];
    }

    private static function prices(Product $product): array
    {
        if (!Schema::hasTable('product_price_changes')) {
            return [];
        }

        return ProductPriceChange::where('product_id', $product->id)->latest('id')->take(self::LINES)->get()
            ->map(static fn (ProductPriceChange $change): array => [
                'before' => $change->isFirstPrice() || $change->previous_price === $change->new_price ? null : productMoney(product: $product, amount: $change->previous_price),
                'after' => productMoney(product: $product, amount: $change->new_price),
                'discount' => $change->new_discount > 0 && $change->previous_discount !== $change->new_discount ? self::discount(product: $product, change: $change) : null,
                'when' => self::when(date: $change->created_at),
                'who' => self::who(name: $change->actor_name),
            ])->all();
    }

    private static function discount(Product $product, ProductPriceChange $change): string
    {
        return $change->new_discount_type === 'percent' ? round($change->new_discount, 2) . '%' : productMoney(product: $product, amount: $change->new_discount);
    }

    private static function stock(Product $product): array
    {
        if (!Schema::hasTable('stock_movements')) {
            return [];
        }

        $movements = StockMovement::where('product_id', $product->id)->latest('id')->take(self::LINES)->get();
        $staff = Admin::whereIn('id', $movements->where('created_by_type', 'admin')->pluck('created_by')->filter()->unique())->pluck('name', 'id');

        return $movements->map(static fn (StockMovement $movement): array => [
            'units' => $movement->qty_change,
            'left' => $movement->balance_after,
            'what' => $movement->reference_type === 'order' ? translate('order') . ' ' . $movement->reference_id : translate($movement->reason ?: $movement->type),
            'when' => self::when(date: $movement->created_at),
            'who' => $staff[$movement->created_by] ?? null,
        ])->all();
    }

    private static function rest(Product $product): array
    {
        if (!Schema::hasTable('audit_logs')) {
            return [];
        }

        return AuditLog::where(['subject_type' => Product::class, 'subject_id' => $product->id])->latest('id')->take(self::LINES)->get()
            ->map(static fn (AuditLog $line): array => [
                'what' => self::what(line: $line),
                'when' => self::when(date: $line->created_at),
                'who' => self::who(name: $line->actor_name),
            ])->all();
    }

    private static function what(AuditLog $line): string
    {
        $after = (array) $line->after;
        if ($line->action === 'catalog.product_updated' && array_keys($after) === ['status']) {
            return translate((int) $after['status'] === 1 ? 'shown_to_customers' : 'hidden_from_customers');
        }
        if ($line->action !== 'catalog.product_updated') {
            return translateIfKnown('trail_' . str($line->action)->afterLast('_'));
        }

        return implode(' · ', array_map(TheTrailAsAStory::nameOf(...), array_slice(array_keys($after), 0, 4))) . (count($after) > 4 ? ' …' : '');
    }

    private static function when(mixed $date): string
    {
        return dateForItsReaders(date: $date, format: 'd M Y h:i A');
    }

    private static function who(?string $name): string
    {
        return in_array(trim((string) $name), ['', 'System'], true) ? translate('by_itself') : $name;
    }
}
