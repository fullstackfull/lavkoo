<?php

namespace App\Services\Payments\Engine\Routing;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;

/** The categories products stand in. Asked only for an assignment that closes some. */
#[Singleton]
final class ShelvesOfTheGoods
{
    /** @return list<int> */
    public function goodsOf(int $order): array
    {
        return DB::table('order_details')->where('order_id', $order)->pluck('product_id')->map(intval(...))->unique()->values()->all();
    }

    /**
     * @param list<int> $products
     * @return list<int>|null null where one of them is not known any more, so nobody can say where it stood
     */
    public function of(array $products): ?array
    {
        $rows = DB::table('products')->whereIn('id', $products)->get(['category_id', 'sub_category_id', 'sub_sub_category_id', 'category_ids']);
        if ($rows->count() !== count(array_unique($products))) {
            return null;
        }

        return $rows->flatMap(static function (object $row): array {
            $named = json_decode((string) $row->category_ids, true);

            return [$row->category_id, $row->sub_category_id, $row->sub_sub_category_id, ...(is_array($named) ? array_column($named, 'id') : [])];
        })->map(intval(...))->filter()->unique()->values()->all();
    }
}
