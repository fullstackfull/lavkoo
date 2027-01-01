<?php

namespace App\Enums\Markets;

/** Whether a market asks a customer for an e-mail address before an order is placed or a payment is started. A market that says nothing asks as it always did. */
enum CustomerEmail: string
{
    case ALWAYS = 'always';
    case WHEN_THE_WAY_TO_PAY_NEEDS_IT = 'when_the_way_to_pay_needs_it';
    case NOT_REQUIRED = 'not_required';

    public function label(): string
    {
        return match ($this) {
            self::ALWAYS => translate('customer_email_is_always_required'),
            self::WHEN_THE_WAY_TO_PAY_NEEDS_IT => translate('customer_email_is_required_only_where_the_way_to_pay_needs_it'),
            self::NOT_REQUIRED => translate('customer_email_is_not_required'),
        };
    }
}
