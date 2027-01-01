<?php

namespace App\Enums\Odoo\Matching;

/** What about one event is compared, each by itself: a document that agrees says nothing of the money. */
enum Aspect: string
{
    case Document = 'document';
    case Stock = 'stock';
    case Settlement = 'settlement';
    case Bank = 'bank';
    case Tax = 'tax';

    public function column(): string
    {
        return $this->value . '_state';
    }
}
