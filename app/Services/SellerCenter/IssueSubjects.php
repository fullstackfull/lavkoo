<?php

namespace App\Services\SellerCenter;

use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\RefundRequest;
use App\Models\SellerInsight;
use App\Services\Marketplace\SellerPrincipal;
use Illuminate\Support\Collection;

/**
 * The goods an issue is about, so that it is known by its face: two refunds of one order are two different things that came back.
 *
 * Whoever may not read the orders or the products of the shop is shown the issue without them.
 */
final class IssueSubjects
{
    /**
     * @param  iterable<int, SellerInsight|object{id: int, entity_type: ?string, entity_id: mixed}>  $issues
     * @return array<int, array{name: string, picture: mixed, more: int}>  by the number of the issue
     */
    public function of(iterable $issues, SellerPrincipal $reader): array
    {
        $issues = collect($issues);
        $lines = $reader->can('orders.view') || $reader->can('orders.manage') ? $this->lines($issues) : collect();
        $productOf = $issues->mapWithKeys(static fn (object $issue): array => [$issue->id => $issue->entity_type === 'product' ? (int) $issue->entity_id : (int) ($lines[$issue->id]->product_id ?? 0)])->filter();
        $products = $productOf->isEmpty() || !($reader->can('products.view') || $reader->can('products.manage') || $lines->isNotEmpty())
            ? collect()
            : Product::withoutGlobalScope('translate')->where(['added_by' => 'seller', 'user_id' => $reader->sellerId()])->whereIn('id', $productOf->unique())->get()->keyBy('id');

        return $issues->mapWithKeys(function (object $issue) use ($lines, $products, $productOf): array {
            $line = $lines[$issue->id] ?? null;
            $product = $products[$productOf[$issue->id] ?? 0] ?? null;
            $name = $product?->getRawOriginal('name') ?: ($line === null ? null : (json_decode((string) $line->product_details)?->name ?? null));

            return [$issue->id => $name === null ? null : ['name' => $name, 'picture' => $product?->thumbnail_full_url, 'more' => max(0, (int) ($line->lines ?? 1) - 1)]];
        })->filter()->all();
    }

    /** The line an issue about an order or a refund speaks of. @return Collection<int, OrderDetail> */
    private function lines(Collection $issues): Collection
    {
        $refunds = RefundRequest::withoutGlobalScopes()->whereIn('id', $issues->where('entity_type', 'refund_request')->pluck('entity_id'))->pluck('order_details_id', 'id');
        $orders = $issues->where('entity_type', 'order')->pluck('entity_id', 'id');
        $ofOrders = $orders->isEmpty() ? collect() : OrderDetail::query()->whereIn('order_id', $orders->unique())->groupBy('order_id')->selectRaw('order_id, MIN(id) as first_line, COUNT(*) as number')->get()->keyBy('order_id');
        $lines = OrderDetail::query()->whereIn('id', $refunds->concat($ofOrders->pluck('first_line'))->filter()->unique())->get(['id', 'order_id', 'product_id', 'product_details'])->keyBy('id');

        return $issues->mapWithKeys(static function (object $issue) use ($refunds, $ofOrders, $lines): array {
            $isRefund = $issue->entity_type === 'refund_request';
            $line = $lines[$isRefund ? $refunds[$issue->entity_id] ?? 0 : ($issue->entity_type === 'order' ? $ofOrders[$issue->entity_id]->first_line ?? 0 : 0)] ?? null;

            return [$issue->id => $line === null ? null : (object) ['product_id' => $line->product_id, 'product_details' => $line->product_details, 'lines' => $isRefund ? 1 : $ofOrders[$issue->entity_id]->number]];
        })->filter();
    }
}
