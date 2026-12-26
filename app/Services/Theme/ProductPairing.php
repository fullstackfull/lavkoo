<?php

namespace App\Services\Theme;

use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * A product and what goes with it as one offer to put in the basket together. Nothing is priced here that a page of its own would price differently, nothing is taken
 * off for taking them together, and each is asked for by the request its own page would send.
 */
final class ProductPairing
{
    private const COMPANIONS = 2;

    public function __construct(private readonly ProductChoices $choices)
    {
    }

    /**
     * @param  Collection<int, Product>  $companions
     * @return list<array{product: Product, quantity: int, shades: array<string, string>, options: list<array{name: string, title: string, options: list<string>}>, chosen: array<string, string>, told: array<string, mixed>}> the product first, or nothing where it cannot be bought here or has nobody beside it
     */
    public function of(Product $product, Collection $companions): array
    {
        $together = array_filter([$this->offered(product: $product), ...$companions->map(fn (Product $companion): ?array => $this->offered(product: $companion))->all()]);

        return ($together[0] ?? null) === null || count($together) < 2 ? [] : array_slice(array_values($together), 0, self::COMPANIONS + 1);
    }

    /** @return array<string, mixed>|null null for one that is gone, or whose choice is a file and not an option */
    private function offered(Product $product): ?array
    {
        if ($product->product_type !== 'physical' && $product->digitalVariation->isNotEmpty()) {
            return null;
        }

        $quantity = max(1, (int) $product->minimum_order_qty);
        $told = $this->choices->toTell(product: $product, quantity: $quantity);
        $options = array_map(static fn (object $choice): array => ['name' => $choice->name, 'title' => $choice->title, 'options' => $choice->options], json_decode($product->choice_options ?? '[]') ?: []);
        $chosen = $this->firstThatIsThere(told: $told, options: $options);

        return $chosen === null ? null : [
            'product' => $product, 'quantity' => $quantity, 'shades' => $told['names'], 'options' => $options, 'chosen' => $chosen, 'told' => $told,
        ];
    }

    /**
     * @param  array<string, mixed>  $told
     * @param  list<array{name: string, title: string, options: list<string>}>  $options
     * @return array<string, string>|null
     */
    private function firstThatIsThere(array $told, array $options): ?array
    {
        if ($told['any'] !== null) {
            return $told['any']['is_there'] && $told['names'] === [] && $options === [] ? [] : null;
        }

        $ways = [[]];
        foreach ([...($told['names'] === [] ? [] : [['name' => 'color', 'options' => array_keys($told['names'])]]), ...$options] as $choice) {
            $ways = array_merge(...array_map(static fn (array $way): array => array_map(static fn (string $option): array => $way + [$choice['name'] => $option], $choice['options']), $ways));
        }

        foreach ($ways as $way) {
            $name = implode('-', array_map(static fn (string $kind, string $option): string => $kind === 'color' ? $told['names'][$option] : str_replace(' ', '', $option), array_keys($way), $way));
            if ($told['variants'][$name]['is_there'] ?? false) {
                return $way;
            }
        }

        return null;
    }
}
