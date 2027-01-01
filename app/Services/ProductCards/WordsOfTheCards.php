<?php

namespace App\Services\ProductCards;

use App\Models\ProductCardRequest;

/** What the panels call the parts of the rule, the reasons for a place and the steps of a request. */
final class WordsOfTheCards
{
    public static function rule(string $what): string
    {
        return match ($what) {
            OrderOfOffers::PRICE => translate('card_order_price'),
            OrderOfOffers::RATING => translate('card_order_rating'),
            OrderOfOffers::AGE => translate('card_order_age'),
        };
    }

    public static function meaningOf(string $what): string
    {
        return match ($what) {
            OrderOfOffers::PRICE => translate('card_order_says_price'),
            OrderOfOffers::RATING => translate('card_order_says_rating'),
            OrderOfOffers::AGE => translate('card_order_says_age'),
        };
    }

    public static function why(string $reason): string
    {
        return match ($reason) {
            CardsOfASeller::FIRST => translate('card_why_first'),
            CardsOfASeller::NOT_ON_SALE => translate('card_why_not_on_sale'),
            CardsOfASeller::SOLD_OUT => translate('card_why_sold_out'),
            CardsOfASeller::SHOP_CLOSED => translate('card_why_shop_closed'),
            OrderOfOffers::PRICE => translate('card_why_price'),
            OrderOfOffers::RATING => translate('card_why_rating'),
            OrderOfOffers::AGE => translate('card_why_age'),
        };
    }

    public static function step(string $status): string
    {
        return match ($status) {
            ProductCardRequest::WAITING => translate('card_request_waiting'),
            ProductCardRequest::JOINED => translate('card_request_joined'),
            ProductCardRequest::REFUSED => translate('card_request_refused'),
            ProductCardRequest::WITHDRAWN => translate('card_request_withdrawn'),
            ProductCardRequest::SEPARATED => translate('card_request_separated'),
        };
    }
}
