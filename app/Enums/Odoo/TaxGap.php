<?php

namespace App\Enums\Odoo;

/** Why a tax is not decided. Each is one thing a person can find out. */
enum TaxGap: string
{
    case NoCompany = 'no_company';
    case NoCountry = 'no_country';
    case NoTaxDate = 'no_tax_date';
    case NoCurrency = 'no_currency';
    case SellingCompanyUnknown = 'selling_company_unknown';
    case SellingCompanyNotInTheBooks = 'selling_company_not_in_the_books';
    case SellerRegistrationUnknown = 'seller_registration_unknown';
    case WebsiteOrAppUnknown = 'website_or_app_unknown';
    case BuyerPlaceUnknown = 'buyer_place_unknown';
    case CollectorUnknown = 'collector_unknown';
    case CollectedTaxUnknown = 'collected_tax_unknown';
    case RegistrationUnknown = 'registration_unknown';
    case NoRule = 'no_rule';
    case RuleOnlyProposed = 'rule_only_proposed';
    case RulesConflict = 'rules_conflict';
    case PartyCountryMissing = 'party_country_missing';
    case FactMissing = 'fact_missing';
    case PriceSideUnknown = 'price_side_unknown';
    case DeductionUnknown = 'deduction_unknown';
    case QuantityUnknown = 'quantity_unknown';
    case AnotherCurrency = 'another_currency';
    case OtherTaxNotDecided = 'other_tax_not_decided';
    case OriginalNotDecided = 'original_not_decided';
    case MoreThanTheOriginal = 'more_than_the_original';
}
