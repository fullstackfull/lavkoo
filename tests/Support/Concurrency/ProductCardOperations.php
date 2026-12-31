<?php

namespace Tests\Support\Concurrency;

use App\Exceptions\CardCannotBeJoinedException;
use App\Models\Product;
use App\Models\ProductCardRequest;
use App\Services\ProductCards\CardsOfASeller;
use App\Services\ProductCards\JoiningOfOffers;

/** What a person of the administration and a seller do with the shared cards, each in a process of its own. */
final class ProductCardOperations
{
    /**
     * @param array{request_id: int} $args
     * @return array{card: int|null}
     */
    public static function join(array $args): array
    {
        try {
            return ['card' => app(JoiningOfOffers::class)->join(request: ProductCardRequest::query()->findOrFail($args['request_id']), adminId: 1)->id];
        } catch (CardCannotBeJoinedException) {
            return ['card' => null];
        }
    }

    /**
     * @param array{product_id: int, with_product_id: int, seller_id: int} $args
     * @return array{request: int|null}
     */
    public static function ask(array $args): array
    {
        try {
            return ['request' => app(CardsOfASeller::class)->ask(product: Product::query()->findOrFail($args['product_id']), withProductId: $args['with_product_id'], sellerId: $args['seller_id'])->id];
        } catch (CardCannotBeJoinedException) {
            return ['request' => null];
        }
    }
}
