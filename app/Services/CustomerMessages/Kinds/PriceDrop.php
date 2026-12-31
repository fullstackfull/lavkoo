<?php

namespace App\Services\CustomerMessages\Kinds;

use App\Mail\PriceDropMail;
use App\Models\CustomerMessage;
use App\Services\CustomerMessages\MessageDraft;
use App\Services\CustomerMessages\PriceDrops;
use App\Services\CustomerMessages\WritesAMessage;
use Illuminate\Support\Facades\Mail;

/** Something on the wish list costs less than it did at any time of the last 30 days. */
final class PriceDrop implements WritesAMessage
{
    use SaysSomethingOfAProduct;

    public function draft(CustomerMessage $message): ?MessageDraft
    {
        $product = $this->productOf(message: $message);
        $before = (float) ($message->facts['before'] ?? 0);
        $now = $product === null ? 0.0 : PriceDrops::sellingPrice(price: (float) $product->unit_price, discount: (float) $product->discount, discountType: $product->discount_type);
        // The fall is over, or bigger by now: only what is true at this moment is said.
        if ($product === null || $now <= 0 || $now >= $before || $now > (float) ($message->facts['after'] ?? 0) + PriceDrops::A_COIN || !PriceDrops::isThere(product: $product)) {
            return null;
        }
        [$was, $is] = [webCurrencyConverter(amount: $before), webCurrencyConverter(amount: $now)];

        return new MessageDraft(
            title: translate('something_you_wished_for_costs_less'),
            text: strtr(translate(':product_now_costs_:price_instead_of_:before'), [':product' => (string) $product->name, ':price' => $is, ':before' => $was]),
            link: (string) $this->page(message: $message),
            image: $this->pictureOf(product: $product),
            push: $this->opensTheProduct(product: $product, status: 'price_dropped'),
            words: ['product.name' => (string) $product->name, 'product.price' => $is],
            letter: ['name' => (string) $product->name, 'was' => $was, 'is' => $is, 'more' => (int) ($message->facts['more'] ?? 0)],
        );
    }

    public function mail(string $email, MessageDraft $draft, ?string $unsubscribeUrl): void
    {
        Mail::to($email)->send(new PriceDropMail(draft: $draft, unsubscribeUrl: $unsubscribeUrl));
    }
}
