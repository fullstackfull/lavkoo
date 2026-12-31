<?php

namespace App\Services\CustomerMessages;

use App\Mail\BackInStockMail;
use App\Mail\NewsletterMail;
use App\Mail\OrderNewsMail;
use App\Mail\PriceDropMail;
use App\Mail\ReviewInvitationMail;
use App\Models\Product;
use App\Services\CustomerMessages\Kinds\OrderNews;
use Illuminate\Mail\Mailable;

/** The letter of a kind as a customer would read it, about a product of the shop and an order that does not exist. Nothing is sent and nothing is written down. */
final class MessagePreview
{
    private const AN_ORDER = '100001';

    public function of(MessageKind $kind): Mailable
    {
        $product = Product::query()->active()->where('unit_price', '>', 0)->latest('id')->first();
        $name = (string) ($product?->name ?? translate('product'));
        $price = (float) ($product?->unit_price ?? 0);
        $image = $product === null ? '' : (string) getStorageImages(path: $product->thumbnail_full_url, type: 'product');

        return match ($kind) {
            MessageKind::BackInStock => new BackInStockMail(draft: new MessageDraft(
                title: translate('it_is_there_again'),
                text: strtr(translate(':product_which_you_waited_for_is_in_stock_again'), [':product' => $name]),
                link: url('/'),
                image: $image,
                letter: ['name' => $name],
            )),
            MessageKind::PriceDrop => new PriceDropMail(draft: new MessageDraft(
                title: translate('something_you_wished_for_costs_less'),
                text: $name,
                link: url('/'),
                image: $image,
                letter: ['name' => $name, 'was' => webCurrencyConverter(amount: $price), 'is' => webCurrencyConverter(amount: $price * 0.8), 'more' => 2],
            ), unsubscribeUrl: url('/')),
            MessageKind::ReviewInvitation => new ReviewInvitationMail(draft: new MessageDraft(
                title: translate('how_was_it'),
                text: strtr(translate('you_have_had_:product_for_some_days_a_word_from_you_helps_others_to_choose'), [':product' => $name]),
                link: url('/'),
                letter: ['names' => [$name]],
            ), unsubscribeUrl: url('/')),
            MessageKind::Campaign => new NewsletterMail(title: translate('the_heading_you_write'), text: translate('the_words_you_write'), unsubscribeUrl: url('/')),
            default => new OrderNewsMail(draft: new MessageDraft(
                title: OrderNews::titleOf(kind: $kind),
                text: OrderNews::textOf(kind: $kind, order: self::AN_ORDER, amount: webCurrencyConverter(amount: $price)),
                link: url('/'),
                letter: ['kind' => $kind, 'order' => self::AN_ORDER, 'courier' => '', 'parcels' => [['number' => 'TRK-0000001', 'link' => null]]],
            )),
        };
    }
}
