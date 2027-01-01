<?php

namespace App\Services\Odoo\StockAndOrders\Orders;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which tax of the shop was charged on which line. The shop keeps the taxes of an order and the tax of each line, and not which belongs to which: with one tax on the goods it is plain, and
 * with several it is told by the quantity and the amount the tax was taken of. What cannot be told is said to be unknown, and never guessed.
 */
class TaxesOfAnOrder
{
    private const GOODS = 'basic';

    /** @var array<int, list<int>|null> */
    private array $ofLines = [];

    /** @var list<int>|null */
    private ?array $ofShipping = null;

    /** @param Collection<int, object> $details */
    public function of(object $order, Collection $details): self
    {
        $answer = new self();
        $rows = Schema::hasTable('order_taxes') ? DB::table('order_taxes')->where('order_id', $order->id)->get() : collect();
        $goods = $rows->where('tax_on', self::GOODS);
        $charged = (float) ($order->total_tax_amount ?? 0) > 0;
        foreach ($details as $detail) {
            $answer->ofLines[(int) $detail->id] = match (true) {
                $goods->isNotEmpty() && (float) ($detail->tax ?? 0) <= 0 => [],
                $goods->isNotEmpty() => $this->ofOneLine(goods: $goods, detail: $detail, isAlone: $goods->pluck('tax_id')->unique()->count() === 1),
                // An order that says it was charged a tax has to say which.
                default => null,
            };
        }
        $shipping = $rows->where('tax_on', '!=', self::GOODS)->pluck('tax_id')->map(static fn (mixed $id): int => (int) $id)->unique()->sort()->values()->all();
        $answer->ofShipping = $shipping !== [] || ($charged && $goods->isNotEmpty()) ? $shipping : null;

        return $answer;
    }

    /** @return list<int>|null */
    public function ofLine(int $detailId): ?array
    {
        return $this->ofLines[$detailId] ?? null;
    }

    /** @return list<int>|null */
    public function ofShipping(): ?array
    {
        return $this->ofShipping;
    }

    /** @return list<int>|null */
    private function ofOneLine(Collection $goods, object $detail, bool $isAlone): ?array
    {
        if ($isAlone) {
            return [(int) $goods->first()->tax_id];
        }
        $net = (float) $detail->price * (int) $detail->qty - (float) ($detail->discount ?? 0);
        $own = $goods->filter(static fn (object $tax): bool => (int) $tax->quantity === (int) $detail->qty && abs((float) $tax->before_tax_amount - $net) < 0.000001);
        // Two lines alike with different taxes leave it open which has which.
        $isPlain = $own->isNotEmpty() && abs($own->sum(static fn (object $tax): float => (float) $tax->tax_amount) - (float) $detail->tax) < 0.01;

        return $isPlain ? $own->pluck('tax_id')->map(static fn (mixed $id): int => (int) $id)->unique()->sort()->values()->all() : null;
    }
}
