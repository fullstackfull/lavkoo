<?php

namespace App\Services\Marketplace\ProductReview;

use App\Events\ProductRequestStatusUpdateEvent;
use App\Models\Seller;
use App\Services\Notification\SellerPhones;

/** Tells the phones of a seller what the administration answered about one of their products, each in its own language. */
class TheSellerOfAProduct
{
    public const APPROVED = 'product_request_approved_message';
    public const REJECTED = 'product_request_rejected_message';

    public function __construct(private readonly SellerPhones $phones)
    {
    }

    public function tell(object $product, string $key): void
    {
        $seller = Seller::query()->find($product['user_id']);
        if ($seller === null) {
            return;
        }
        foreach ($this->phones->ofProduct(seller: $seller, product: $product) as $phone) {
            $this->phones->inTheLanguageOf(
                phone: $phone,
                send: static fn () => ProductRequestStatusUpdateEvent::dispatch($key, 'seller', $phone->language ?? getDefaultLanguage(), $phone->token),
            );
        }
    }
}
