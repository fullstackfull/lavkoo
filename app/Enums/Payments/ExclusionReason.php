<?php

namespace App\Enums\Payments;

/** Why a gateway, or one account of it, is not offered. Shown to whoever may see accounts; a customer is told only that the way is not available. */
enum ExclusionReason: string
{
    case GATEWAY_OFF = 'gateway_off';
    case MARKET_OFF = 'market_off';
    case CHANNEL_OFF = 'channel_off';
    case HIDDEN_BY_RULE = 'hidden_by_rule';
    case NO_ASSIGNMENT = 'no_assignment';
    case NOT_IN_FORCE = 'not_in_force';
    case ACCOUNT_OFF = 'account_off';
    case ACCOUNT_NOT_VERIFIED = 'account_not_verified';
    case ANOTHER_COMPANY = 'another_company';
    case NO_SELLING_COMPANY = 'no_selling_company';
    case ENVIRONMENT = 'environment';
    case CURRENCY = 'currency';
    case AMOUNT_BELOW = 'amount_below';
    case AMOUNT_ABOVE = 'amount_above';
    case AMOUNT_NOT_EXACT = 'amount_not_exact';
    case METHOD = 'method';
    case CHANNEL = 'channel';
    case REGION_UNKNOWN = 'region_unknown';
    case TWO_ACCOUNTS_ALIKE = 'two_accounts_alike';
    case NO_CONNECTOR = 'no_connector';
    case MISSING_CREDENTIALS = 'missing_credentials';
    case STOPPED_BY_SAFETY = 'stopped_by_safety';
    case OUTRANKED = 'outranked';
}
