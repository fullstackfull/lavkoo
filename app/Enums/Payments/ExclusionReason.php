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
    case CONTRACT_NOT_IN_FORCE = 'contract_not_in_force';
    case MARKET_NOT_IN_CONTRACT = 'market_not_in_contract';
    case CURRENCY_NOT_IN_CONTRACT = 'currency_not_in_contract';
    case ORDER_COUNTRY = 'order_country';
    case PRODUCT = 'product';
    case GOODS = 'goods';
    case SITE = 'site';
    case NOT_PROVED = 'not_proved';
    case CONNECTOR_TOO_OLD = 'connector_too_old';
    case AMOUNT_BELOW = 'amount_below';
    case AMOUNT_ABOVE = 'amount_above';
    case AMOUNT_NOT_EXACT = 'amount_not_exact';
    case METHOD = 'method';
    case WAY_OFF = 'way_off';
    case PROGRAMME_OFF = 'programme_off';
    case PLAN_NOT_OFFERED = 'plan_not_offered';
    case PAYER_NOT_NAMED = 'payer_not_named';
    case CHANNEL = 'channel';
    case REGION_UNKNOWN = 'region_unknown';
    case TWO_ACCOUNTS_ALIKE = 'two_accounts_alike';
    case NO_CONNECTOR = 'no_connector';
    case MISSING_CREDENTIALS = 'missing_credentials';
    case ADDRESS_OF_THE_CONTRACT = 'address_of_the_contract';
    case TERMINAL_NOT_RECORDED = 'terminal_not_recorded';
    case STOPPED_BY_SAFETY = 'stopped_by_safety';
    case OUTRANKED = 'outranked';
}
