<?php

namespace App\Services\ProductCards;

use App\Models\Product;

/** Writes on each product of a list of the app the card it stands on, under one new name. An app that did not ask for cards is told nothing. */
final readonly class CardsInTheApp
{
    public function __construct(private ProductCards $cards, private CardsAtAGlance $glance)
    {
    }

    /**
     * @template TProducts of iterable
     * @param TProducts $products
     * @return TProducts
     */
    public function writtenOn(iterable $products): iterable
    {
        if (!$this->cards->standOnce()) {
            return $products;
        }

        $models = collect($products)->filter(static fn (mixed $product): bool => $product instanceof Product);
        $this->glance->expect(productIds: $models->pluck('id')->filter()->all());
        foreach ($models as $product) {
            $card = $this->glance->of(productId: (int) $product->id);
            if ($card !== null) {
                $product['card'] = $card;
            }
        }

        return $products;
    }
}
