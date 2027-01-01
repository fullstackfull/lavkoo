<?php

namespace App\Enums\Odoo;

/** Why a tax is not decided. Each is one thing a person can find out. */
enum TaxGap: string
{
    case NoCompany = 'no_company';
    case NoCountry = 'no_country';
    case NoTaxDate = 'no_tax_date';
    case NoCurrency = 'no_currency';
    case CollectorUnknown = 'collector_unknown';
    case CollectedTaxUnknown = 'collected_tax_unknown';
    case RegistrationUnknown = 'registration_unknown';
    case NoRule = 'no_rule';
    case RuleOnlyProposed = 'rule_only_proposed';
    case RulesConflict = 'rules_conflict';
    case FactMissing = 'fact_missing';
    case PriceSideUnknown = 'price_side_unknown';
    case DeductionUnknown = 'deduction_unknown';
    case QuantityUnknown = 'quantity_unknown';
    case AnotherCurrency = 'another_currency';
    case OtherTaxNotDecided = 'other_tax_not_decided';
    case OriginalNotDecided = 'original_not_decided';
    case MoreThanTheOriginal = 'more_than_the_original';
}
