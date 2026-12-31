<?php

namespace App\Services\Catalog;

use App\Models\Attribute;
use App\Models\Product;
use App\Services\Marketplace\CategoryGovernanceService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Request;

/** The attributes the products of a category must have, chosen from those of the shop. Asked where a product is saved and where one is approved. */
class WhatACategoryAsksOfAProduct
{
    public function __construct(private readonly CategoryGovernanceService $categories)
    {
    }

    /** @return array<int, string> the attributes this product should have and does not, by their number. Only goods that are sent have any. */
    public function missingOf(int|string|null $categoryId, mixed $attributes, ?string $productType = 'physical'): array
    {
        $asked = $productType === 'digital' ? [] : $this->categories->requiredAttributes(categoryId: $categoryId);
        $has = is_string($attributes) ? json_decode($attributes, true) : $attributes;
        $missing = array_diff($asked, array_map(intval(...), array_filter((array) $has, is_scalar(...))));

        return $missing === [] ? [] : Attribute::query()->whereIn('id', $missing)->orderBy('name')->get()->pluck('name', 'id')->map(strval(...))->all();
    }

    /** @return array<int, string> */
    public function missingOn(object $product): array
    {
        return $this->missingOf(categoryId: $product->category_id, attributes: $product->attributes, productType: $product->product_type);
    }

    /** For a form that is checked by hand: what {@see self::refuse()} says is asked after its other rules. */
    public function guard(Validator $validator, Request $request, ?int $productId = null): void
    {
        $validator->after(fn (Validator $validator) => $this->refuse(validator: $validator, request: $request, productId: $productId));
    }

    /** Refuses a form that leaves out what its category asks for. A product that lacked it already goes on being saved, so that a new rule stops nobody's work. */
    public function refuse(Validator $validator, Request $request, ?int $productId = null): void
    {
        $missing = $this->missingOf(categoryId: $request['category_id'], attributes: $request['choice_attributes'], productType: $request['product_type']);
        $product = $missing === [] || $productId === null ? null : Product::withoutGlobalScopes()->find($productId, ['id', 'category_id', 'attributes', 'product_type']);
        $missing = $product === null ? $missing : array_diff_key($missing, $this->missingOn(product: $product));
        if ($missing !== []) {
            $validator->errors()->add('choice_attributes', self::inWords(missing: $missing));
        }
    }

    /** @param array<int, string> $missing */
    public static function inWords(array $missing): string
    {
        return translate('a_product_of_this_category_must_have') . ': ' . implode(', ', $missing);
    }
}
