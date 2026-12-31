<?php

namespace App\Services\ProductCards;

use App\Exceptions\CardCannotBeJoinedException;
use App\Models\Product;
use App\Models\ProductCard;
use App\Models\ProductCardRequest;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;

/** What the administration sees of the cards: the pairs that wait for its word, the cards there are, and the pairs it said no to. */
final readonly class CardsInThePanel
{
    public const WAITING = 'waiting';
    public const CARDS = 'cards';
    public const REFUSED = 'refused';
    public const PARTS = [self::WAITING, self::CARDS, self::REFUSED];

    private const NO = [ProductCardRequest::REFUSED, ProductCardRequest::SEPARATED];

    public function __construct(private StorefrontCurrency $currency)
    {
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        return [
            self::WAITING => $this->pairs(statuses: [ProductCardRequest::WAITING])->count(),
            self::CARDS => ProductCard::query()->open()->count(),
            self::REFUSED => $this->pairs(statuses: self::NO)->count(),
        ];
    }

    /** @return LengthAwarePaginator<int, ProductCardRequest> */
    public function requests(string $part, int $perPage): LengthAwarePaginator
    {
        return $this->pairs(statuses: $part === self::WAITING ? [ProductCardRequest::WAITING] : self::NO)
            ->with(['product.brand', 'product.category', 'product.seller.shop', 'withProduct.brand', 'withProduct.category', 'withProduct.seller.shop'])
            ->latest('id')->paginate($perPage)->withQueryString();
    }

    /** @return LengthAwarePaginator<int, ProductCard> */
    public function cards(string $words, int $perPage): LengthAwarePaginator
    {
        $words = trim($words);
        $like = '%' . addcslashes($words, '%_\\') . '%';

        return ProductCard::query()->open()
            ->when($words !== '', static fn (Builder $cards): Builder => $cards->where(static fn (Builder $either): Builder => $either
                ->where('name', 'like', $like)->orWhere('barcode', $words)
                ->orWhereHas('offers.product', static fn (Builder $products): Builder => $products->where('products.name', 'like', $like))))
            ->with(['face', 'brand', 'offers.product.seller.shop'])->latest('id')->paginate($perPage)->withQueryString();
    }

    /** Two products a person of the administration names themselves wait beside the others, so that they are looked at side by side before they are joined. */
    public function propose(int $productId, int $withProductId): ProductCardRequest
    {
        if ($productId === $withProductId || Product::query()->whereIn('id', [$productId, $withProductId])->count() !== 2) {
            throw CardCannotBeJoinedException::because(words: translate('choose_two_different_products'));
        }

        try {
            return ProductCardRequest::query()->create(['product_id' => $productId, 'with_product_id' => $withProductId, 'waits_as' => ProductCardRequest::pair($productId, $withProductId)]);
        } catch (UniqueConstraintViolationException) {
            throw CardCannotBeJoinedException::because(words: translate('these_two_products_wait_for_a_decision_already'));
        }
    }

    /**
     * What a person should look at twice before joining these two.
     *
     * @return list<string> in words
     */
    public function doubtsAbout(Product $one, Product $other): array
    {
        return array_keys(array_filter([
            translate('the_barcodes_are_not_the_same') => trim((string) $one->barcode) !== trim((string) $other->barcode),
            translate('the_brands_are_not_the_same') => (int) $one->brand_id !== (int) $other->brand_id,
            translate('the_categories_are_not_the_same') => (int) $one->category_id !== (int) $other->category_id,
        ]));
    }

    /** An amount in the money of the country the card is sold in. */
    public function money(float $amount, ?string $country): string
    {
        return $this->currency->within(country: $country, callback: static fn (): string => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount), currencyCode: getCurrencyCode(type: 'default')));
    }

    /** @param list<string> $statuses */
    private function pairs(array $statuses): Builder
    {
        return ProductCardRequest::query()->whereIn('status', $statuses)->whereHas('product')->whereHas('withProduct');
    }
}
