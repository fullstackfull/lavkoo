<?php

namespace App\Enums\Payments;

/** The rule that chose the account of a gateway, in the order the rules are asked. */
enum WhyThisAccount: string
{
    case ONLY_ONE = 'only_one';
    case NARROWER_COUNTRY = 'narrower_country';
    case NARROWER_CHANNEL = 'narrower_channel';
    case NARROWER_METHOD = 'narrower_method';
    case NARROWER_AMOUNT = 'narrower_amount';
    case SMALLER_PRIORITY = 'smaller_priority';
    case OLD_SETTINGS = 'old_settings';
}
