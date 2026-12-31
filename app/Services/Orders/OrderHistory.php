<?php

namespace App\Services\Orders;

use Illuminate\Database\Eloquent\Builder;

/** What a customer looks for among their own orders: a number, a product, or the orders of one state. */
final class OrderHistory
{
    public const STATES = [
        'ongoing' => ['pending', 'confirmed', 'processing', 'out_for_delivery'],
        'delivered' => ['delivered'],
        'canceled' => ['canceled', 'failed', 'returned'],
    ];

    private const LONGEST = 80;

    public static function state(mixed $asked): ?string
    {
        return is_string($asked) && isset(self::STATES[$asked]) ? $asked : null;
    }

    public static function words(mixed $asked): string
    {
        return is_string($asked) ? mb_substr(trim($asked), 0, self::LONGEST) : '';
    }

    public function narrow(Builder $orders, ?string $state, string $words): Builder
    {
        return $orders
            ->when($state !== null, static fn (Builder $query): Builder => $query->whereIn('order_status', self::STATES[$state]))
            ->when($words !== '', fn (Builder $query): Builder => $query->where(fn (Builder $either): Builder => $this->withTheWords(orders: $either, words: $words)));
    }

    private function withTheWords(Builder $orders, string $words): Builder
    {
        $number = ltrim($words, '# ');
        $like = '%' . addcslashes($words, '%_\\') . '%';

        return $orders
            ->when(ctype_digit($number) && strlen($number) < 19, static fn (Builder $query): Builder => $query->where('id', (int) $number))
            ->orWhereHas('orderDetails.productAllStatus', static fn (Builder $product): Builder => $product
                ->withoutGlobalScopes()
                ->where(static fn (Builder $name): Builder => $name
                    ->where('name', 'like', $like)
                    ->orWhereHas('translations', static fn (Builder $translation): Builder => $translation
                        ->withoutGlobalScopes()->where('key', 'name')->where('value', 'like', $like))));
    }
}
