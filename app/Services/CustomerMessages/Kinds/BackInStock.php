<?php

namespace App\Services\CustomerMessages\Kinds;

use App\Mail\BackInStockMail;
use App\Models\CustomerMessage;
use App\Services\CustomerMessages\MessageDraft;
use App\Services\CustomerMessages\StockCameBack;
use App\Services\CustomerMessages\WritesAMessage;
use Illuminate\Support\Facades\Mail;

/** What somebody asked to be told about is there again. */
final class BackInStock implements WritesAMessage
{
    use SaysSomethingOfAProduct;

    public function draft(CustomerMessage $message): ?MessageDraft
    {
        $product = $this->productOf(message: $message);
        $shade = (string) ($message->facts['variant'] ?? '');
        if ($product === null || !StockCameBack::isThere(product: $product, variant: $shade)) {
            return null;
        }
        $name = trim($product->name . ($shade === '' ? '' : " ({$shade})"));

        return new MessageDraft(
            title: translate('it_is_there_again'),
            text: strtr(translate(':product_which_you_waited_for_is_in_stock_again'), [':product' => $name]),
            link: (string) $this->page(message: $message),
            image: $this->pictureOf(product: $product),
            push: $this->opensTheProduct(product: $product, status: 'product_restocked'),
            words: ['product.name' => $name],
            letter: ['name' => $name],
        );
    }

    public function mail(string $email, MessageDraft $draft, ?string $unsubscribeUrl): void
    {
        Mail::to($email)->send(new BackInStockMail(draft: $draft));
    }
}
