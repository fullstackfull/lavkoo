<?php

namespace Tests\Unit\Architecture;

use App\Services\Storefront\StorefrontResolver;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StorefrontKeyReaderScanner;
use Tests\TestCase;

/**
 * a:211 -- "A Storefront has an identity distinct from its Country."
 *
 * The census of that sentence: every place of the application that reads the key of a storefront, with the one of the two it means and why. The
 * STOREFRONT is the shop: its catalogue, prices, stock, theme, carts, cache, domain, path, stored key and `X-Storefront` header. The COUNTRY is where
 * the shop stands: the addresses, the border, the selling company, the tax setup, the gateways, how a phone number and a postal code are written, the
 * region of a search tag, an employee's country, and the one wallet a customer has there.
 *
 * ## Why a list
 *
 * The two are one code for every storefront the platform ships with, so no test of the six markets can see a reader that takes one for the other: it
 * answers right until a second shop opens in a country. {@see StorefrontKeyReaderScanner} finds the readers and says which of the two each NAMES; this
 * list says which it MEANS. A reader in neither list fails, and so does an entry nothing matches any more, so the list cannot become a comment that used
 * to be true. A file that asks for both is in both.
 *
 * The key as a row or the configuration stores it has no name of its own that tells the two apart, so a file is not enough there: a second reading in a
 * file already listed could take the shop for the country with nothing to see. {@see STORED_READINGS} therefore counts those readings method by method,
 * each with the one it is taken for, and one more or one fewer is red.
 *
 * ## When it fails on a reader you have just written
 *
 * Decide which of the two you mean, ask for that one -- `StorefrontCatalog::storefront()` and the context's `->storefront` for the shop,
 * `StorefrontCatalog::country()`, `->country` and `StorefrontCountry::of()` for the country -- and add the file to that list with the reason. The key as
 * a row or the configuration stores it has no name of its own: the file is listed under what its reader takes it for, and the reading is counted in
 * {@see STORED_READINGS} beside its method.
 *
 * What this does not prove is that a reason is right. That is behaviour, and {@see \Tests\Feature\Storefront\AStorefrontIsNotItsCountryTest} takes a
 * second shop in Saudi Arabia through a real checkout beside the first.
 */
class EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest extends TestCase
{
    /** Every reading of the stored key: file => what it is taken for => method => how many times. */
    private const STORED_READINGS = 'tests/Fixtures/storefront-key-stored-readings.php';

    /** @var array<string, string> the readers that mean the COUNTRY the shop stands in, and why */
    private const COUNTRY = [
        'app/Console/Commands/MyFatoorahTestAccountCommand.php' => 'a merchant account is tried by the country it is filed under',
        'app/Console/Commands/PaymentGatewayAccountUpsertCommand.php' => 'a merchant account is opened by the company of a country and filed under it',
        'app/Console/Commands/StorefrontCurrencyReadinessCommand.php' => 'says of a second shop where the platform\'s own money stands because of its country',
        'app/Console/Commands/StorefrontLifecycleCommand.php' => 'tells an operator which country a second shop stands in, and when its entry names one it cannot',
        'app/Console/Commands/StorefrontMoneyCommand.php' => 'the wallet limits and the points of a country are set once for it, so a second shop there is refused them',
        'app/Console/Commands/StorefrontTaxCommand.php' => 'a tax setup is a country\'s',
        'app/Console/Commands/WalletBackfillMarketAccountsCommand.php' => 'a customer has one account in a country, whichever of its shops the movements were made in',
        'app/Console/Commands/WalletProveMarketAccountsCommand.php' => 'a customer has one account in a country, and it is the country\'s accounts that are proven',
        'app/Enums/Wallet/MarketBalanceKind.php' => 'names the column a ledger row is read by when the balance of a country is added up',
        'app/Http/Controllers/Admin/Customer/CustomerWalletController.php' => 'the balance a credit is answered with is the wallet of the country',
        'app/Http/Controllers/Admin/OperationalCosts/RuleInWords.php' => 'a price of a contract holds for the countries the goods go to',
        'app/Http/Controllers/Admin/Profiles/CommissionRuleController.php' => 'an agreement about earnings holds for a country, and the page offers the countries served',
        'app/Http/Controllers/Admin/Profiles/ProfileSettingsController.php' => 'a sheet of settings is written for a country, and its page has that country in the address',
        'app/Http/Controllers/Admin/Profiles/ProfileTypeController.php' => 'the page shows the words that hold for every country',
        'app/Http/Controllers/Admin/Shipping/CrossBorderPairController.php' => 'the pairs an operator opens are pairs of countries',
        'app/Http/Controllers/Admin/Shipping/CrossBorderRouteRateController.php' => 'a route is priced from a country to a country',
        'app/Http/Controllers/Admin/Storefront/MarketRegisterController.php' => 'a second shop is offered in a country the platform already serves',
        'app/Http/Controllers/Admin/Storefront/MarketSetupController.php' => 'the company, the tax and the legal review are of a country and of all its shops',
        'app/Http/Controllers/Customer/Auth/ForgotPasswordController.php' => 'the dialling code a telephone number starts with is the country\'s',
        'app/Http/Controllers/Admin/ThirdParty/GatewayAccountController.php' => 'the page opens a merchant account for a country, and a second shop there has none of its own',
        'app/Http/Controllers/RestAPI/v1/ConfigController.php' => 'the dialling code a phone number of the app starts with is the country\'s',
        'app/Http/Middleware/ScopeGatewaySettingsToStaffCountries.php' => 'an employee reaches the merchant accounts of the countries they work with',
        'app/Http/Requests/Admin/GatewayAccountRequest.php' => 'a merchant account is opened for a country',
        'app/Http/Requests/Admin/GatewayAgreementRequest.php' => 'what a provider confirmed is recorded with the merchant account of a country',
        'app/Http/Requests/Admin/Profiles/CommissionRuleRequest.php' => 'an agreement about earnings is written for a country the platform serves',
        'app/Http/Requests/Admin/Storefront/NewMarketRequest.php' => 'a second shop stands in a country the platform already serves',
        'app/Models/AddFundBonusCategories.php' => 'a top-up bonus is given in the money of a country, by its one company',
        'app/Models/PaymentGatewayAccount.php' => 'the row names the country whose company opened the account',
        'app/Models/Profile/ProfileCommissionRule.php' => 'an agreement about earnings names the country it holds for, or none',
        'app/Models/Profile/ProfileName.php' => 'a kind of page may be called otherwise in a country',
        'app/Models/Profile/ProfileSettingSheet.php' => 'a sheet of settings names the country it holds for, or none',
        'app/Models/Scopes/OneMarketsSettingsRowScope.php' => 'a withdrawal method and a top-up bonus are the company\'s, and a country has one',
        'app/Models/WithdrawalMethod.php' => 'a shop is paid by the company of a country',
        'app/Services/Accounting/Odoo/OdooConnections.php' => 'a set of books is a company\'s, and the company is a country\'s',
        'app/Services/Address/AddressCatalog.php' => 'the regions and cities a customer chooses from are the country\'s',
        'app/Services/Address/AddressSchema.php' => 'the national address of one country has pages of its own, and the panel leads to them where the shop stands in that country',
        'app/Services/Address/AddressCountry.php' => 'a new address starts in the country the shop stands in',
        'app/Services/Address/CheckoutAddressGuard.php' => 'a sale crosses a border when the country of the shop is not the country of the address',
        'app/Services/Address/CityAliasNamespace.php' => 'a city is called the same in every shop of a country',
        'app/Services/Approvals/GoodsWaitingToLeave.php' => 'the people who may let the goods of an order go are those of the country it was sold in',
        'app/Services/Approvals/PanelChange.php' => 'the people who may agree to new keys of a merchant account are those of its country',
        'app/Services/Approvals/RefundApproval.php' => 'who may agree to a refund is an administrator of the country the order was sold in',
        'app/Services/AuditTrail.php' => 'the line of a merchant account names the country whose company opened it',
        'app/Services/Customer/CustomerPointsWriter.php' => 'the points a movement is judged against are the country\'s, read out of the shop the row names',
        'app/Services/Customer/CustomerSheetTotals.php' => 'a customer has one balance in a country, so the sheet adds it up by country',
        'app/Services/Customer/CustomerWalletWriter.php' => 'the balance a movement is judged against is the country\'s, read out of the shop the row names',
        'app/Services/Customer/PointsOnStrings.php' => 'points are one balance of a country, so the strings are strung by country',
        'app/Services/Fulfillment/AccountOfThePage.php' => 'a carrier has one account for a country, whichever of its shops sold the parcel',
        'app/Services/Fulfillment/CodPolicy.php' => 'the account whose cash is verified is a country\'s',
        'app/Services/Fulfillment/ProductProviderAssignmentService.php' => 'a carrier serves a route between countries, asked for the country of the shop a product is sold in',
        'app/Services/Fulfillment/ProviderConnectionManager.php' => 'a carrier\'s account is filed under a country',
        'app/Services/Fulfillment/ProviderStockOwnership.php' => 'whose warehouse counts a product is asked of the country its shop stands in',
        'app/Services/Fulfillment/Support/DestinationCountry.php' => 'a parcel goes to a country, and one without an address of its own to the country its shop stands in',
        'app/Services/Fulfillment/Support/MarketPhone.php' => 'how a telephone number is written is a rule of the country',
        'app/Services/Fulfillment/Support/MarketPostalCode.php' => 'how a postal code is written is a rule of the country',
        'app/Services/Fulfillment/Support/ProductsOfAnAccount.php' => 'a country\'s warehouse counts the stock of every shop in it',
        'app/Services/Identity/CustomerPhone.php' => 'a local number is completed with the dialling code of the country',
        'app/Services/Localization/NamesOfTheMonths.php' => 'the months are called as the country calls them, in every shop of it',
        'app/Services/Marketing/MarketingConsent.php' => 'a second shop of a country is a market of its own for a consent',
        'app/Services/Marketing/MarketingConsentGate.php' => 'whether consent has to be asked first is the law of a country',
        'app/Services/Marketing/MarketingMarket.php' => 'a refusal that names no shop is filed under every one, the second shops of a country too',
        'app/Services/Analytics/Reporting/WordsOfTheVisits.php' => 'the market whose own money a visit was counted in is named by its country',
        'app/Services/Marketplace/AccountInTheGrant.php' => 'whether a line of a shop\'s account that names no market is for whoever holds the default store\'s country, and which currencies the held countries sell in',
        'app/Services/Marketplace/AccountsPerMarket.php' => 'a bank account and a paper of a shop are filed under the country whose company pays into it or asks for it, and one company serves every shop of its country',
        'app/Services/Marketplace/CommissionInvoices.php' => 'the numbers of the invoices are those of a company, and a company is registered in a country',
        'app/Services/Marketplace/OrderFollowsItsParcel.php' => 'an employee is given countries, and moves an order of the country its shop stands in',
        'app/Services/Marketplace/PackingOfAnOrder.php' => 'an employee is given countries, and packs an order of the country its shop stands in',
        'app/Services/Marketplace/PaymentRoutingService.php' => 'a rule may name the country an order goes to beside the shop it was sold in',
        'app/Services/Marketplace/PayoutDestinations.php' => 'which account the money of a country is paid into: the company that pays stands in a country, whichever of its shops the sale was made in',
        'app/Services/Marketplace/PayoutService.php' => 'the country whose company owes a seller a balance; a shop key a grant names is turned into its country first',
        'app/Services/Marketplace/SellerMarketConfig.php' => 'the seller app writes addresses and numbers with the country code; the shop is `market`',
        'app/Services/Marketplace/ThreadsOfPayment.php' => 'a rule may name the country an order goes to, and what is sold in a shop is sent inside the country it stands in',
        'app/Services/Marketplace/VendorWithdrawalMethod.php' => 'a withdrawal is sent by the company of the country that owes it',
        'app/Services/Markets/MarketConfirmations.php' => 'cash and transfers are collected in a country, for every shop of it',
        'app/Services/Markets/MarketRegisterWriter.php' => 'a country whose own shop is retired has no second shop left standing in it',
        'app/Services/Markets/MarketRules.php' => 'a row of the register names the country its shop stands in',
        'app/Services/Markets/MarketSetup.php' => 'the company, the tax and what a provider confirmed are of the country of the shop that is set up',
        'app/Services/Markets/NewMarketBalances.php' => 'a wallet and its points are of a country, whichever of its shops earned them',
        'app/Services/Markets/NewMarketReadiness.php' => 'a company is registered and a gateway confirmed for a country',
        'app/Services/Markets/NewMarketShipping.php' => 'a second shop of the country the platform started in counts its money as that country does',
        'app/Services/Markets/ShippedMarkets.php' => 'the dialling code and the postal rule of a shop are those of its country',
        'app/Services/MyFatoorah/AddressesWrittenInThePanel.php' => 'the provider gives every country an address of its own',
        'app/Services/MyFatoorah/CompanyConnection.php' => 'a merchant account belongs to the company of a country',
        'app/Services/Payments/Bnpl/BnplAmountRange.php' => 'the amounts a provider lends are its rule for a country',
        'app/Services/Payments/Bnpl/BnplMode.php' => 'a provider is switched on for a country',
        'app/Services/Payments/Bnpl/BnplOffer.php' => 'a provider confirms a country and not a shop',
        'app/Services/Payments/Bnpl/BnplPaymentStart.php' => 'the provider is asked for the country it confirmed',
        'app/Services/Payments/Bnpl/Providers/TabbyProvider.php' => 'the provider keeps an address of its own for the merchants of one country',
        'app/Services/Payments/ConfirmedGatewayPolicy.php' => 'what a gateway is confirmed to do it is confirmed to do in a country',
        'app/Services/Payments/GatewayAccountDirectory.php' => 'the company behind an account is its country\'s',
        'app/Services/Payments/GatewayAccountRegistry.php' => 'the merchant account of a country takes the payments of every shop there',
        'app/Services/Payments/GatewayAccountWriter.php' => 'a merchant account is filed under the company of its country',
        'app/Services/Payments/GatewayAgreements.php' => 'a provider confirms the merchant account of a country, which takes the payments of every shop there',
        'app/Services/Payments/GatewayCapabilityRegistry.php' => 'the methods, the currencies and the limits of a gateway are recorded for a country',
        'app/Services/Payments/MethodsThisMarketCanCollectWith.php' => 'which methods a gateway can collect with is recorded for a country',
        'app/Services/Payments/PaymentAccountBinding.php' => 'the account that takes the money is the one of the country\'s company',
        'app/Services/Payments/PaymentMethodsOnTheRoute.php' => 'a way to pay is open on a route between two countries, the first read out of the shop a line is sold in',
        'app/Services/Platform/Policy.php' => 'how long a record is kept is written down for a country, by whose law it is kept',
        'app/Services/PlatformAdmin/PlatformLegalEntities.php' => 'a selling company is registered once for a country',
        'app/Services/PlatformAdmin/PlatformMarketOperations.php' => 'counts the employees of the country; everything else it counts is the shop\'s and handed on by its key',
        'app/Services/PlatformAdmin/PlatformReportService.php' => 'a settlement is its company\'s, so it is reported once for the country the company sells in',
        'app/Services/Privacy/ConsentRules.php' => 'whether consent has to be asked first is the law of a country, and the owner chooses for each country served',
        'app/Services/Profiles/Carry/CarriedAgreements.php' => 'an agreement brought from another shop is compared with the one in force for the same country',
        'app/Services/Profiles/Carry/SettingsFile.php' => 'a file of settings names countries, and one that is not served here is told',
        'app/Services/Profiles/Carry/SettingsOfThisShop.php' => 'the sheets and words are taken out with the country each holds for',
        'app/Services/Profiles/Commission/CommissionRules.php' => 'an agreement about earnings holds for a country, so for every shop that stands there',
        'app/Services/Profiles/ProfileNames.php' => 'a kind of page may be called otherwise in a country, so in every shop that stands there',
        'app/Services/Profiles/ProfileSettings.php' => 'a sheet of settings holds for a country, so for every shop that stands there',
        'app/Services/Profiles/ProfileSheets.php' => 'a sheet is found by the country it holds for, and its audit line names that country',
        'app/Services/Profiles/ProfileSteps.php' => 'the page of the steps goes through the countries served, with the sheet of each',
        'app/Services/Refund/WhenACancellationRefundsTheWallet.php' => 'money goes back the way it was paid by the law of the country the shop stands in',
        'app/Services/Reports/MoneyOnThePage.php' => 'a line in one currency is called by the country that trades in it',
        'app/Services/Reports/WalletBonusReport.php' => 'a wallet belongs to a country, and an employee is given countries: the report is narrowed by one',
        'app/Services/Retention/HistoricalRecords.php' => 'a record is kept for as long as the country that asks for the longest',
        'app/Services/Returns/CrossBorderReturn.php' => 'a parcel comes back from a country to a country, both read out of the rows of the order',
        'app/Services/SalesChannels/Dispatch/BuyerEchoScrubber.php' => 'a number is dialled with the code of a country',
        'app/Services/SalesChannels/Dispatch/ChannelOrderMarket.php' => 'a parcel is delivered in a country',
        'app/Services/SalesChannels/Listings/RegulatedProductGate.php' => 'what may be listed is decided by the regulator of a country',
        'app/Services/SalesChannels/Support/ChannelSettings.php' => 'a marketplace sells in a country, and an account of it may sell for any shop there',
        'app/Services/Seo/StorefrontSeo.php' => 'the region of a search tag is a country',
        'app/Services/Shipping/CheckoutCustomsQuote.php' => 'duty is owed when a parcel leaves a country',
        'app/Services/Shipping/CrossBorderPairs.php' => 'the pairs that are open are pairs of countries',
        'app/Services/Shipping/CrossBorderRouteRate.php' => 'a route is priced from a country to a country',
        'app/Services/Shipping/CrossBorderRouteRateBook.php' => 'the book of routes is kept from a country to a country',
        'app/Services/Shipping/DestinationCountryCode.php' => 'the one place the shipping rules read a code: what they compare is always a country',
        'app/Services/Shipping/ShippingEligibility.php' => 'a line may be sent where the country of its shop may send, and that is read out of the row by `DestinationCountryCode`',
        'app/Services/ShippingAddressService.php' => 'the places an address may name are listed by country, so every shop of a country lists the same',
        'app/Services/Staff/StaffByMarket.php' => 'somebody who works in a market is held to the country it stands in',
        'app/Services/Staff/StaffCountryScope.php' => 'an employee is given countries, and sees every shop of each',
        'app/Services/Storefront/AuctionMarkets.php' => 'an operator names the countries that are offered auctions, and every shop of a country is offered them or none is',
        'app/Services/Storefront/CompanyNumberSeries.php' => 'the series is the company\'s, so its numbers read the same whichever shop of the country sold',
        'app/Services/Storefront/InvoiceNumberAllocator.php' => 'hands the order to the series, whose numbers read the same whichever shop of the country sold',
        'app/Services/Storefront/LegalEntityRegistry.php' => 'one company sells for every shop of a country',
        'app/Services/Storefront/MarketOfASettingsRow.php' => 'a withdrawal method and a top-up bonus are the company\'s, and a country has one',
        'app/Services/Storefront/SellingCompanyWriter.php' => 'a selling company is registered once for a country',
        'app/Services/Storefront/StorefrontTaxWriter.php' => 'a tax setup is a country\'s',
        'app/Services/Storefront/StorefrontCatalog.php' => 'hands the country of the shop being served to the readers above',
        'app/Services/Storefront/StorefrontChoice.php' => 'a second shop is called by the name of its country and its own key',
        'app/Services/Storefront/StorefrontCountry.php' => 'where a shop\'s country is read out of its entry',
        'app/Services/Storefront/StorefrontCurrency.php' => 'the wallet limits and the points are the country\'s, and the platform\'s own money stands in every shop of the default one\'s',
        'app/Services/Storefront/StorefrontDefault.php' => 'the default storefront is a country\'s own shop',
        'app/Services/Storefront/StorefrontLegalReviewPack.php' => 'a lawyer is handed the company registered for the country',
        'app/Services/Storefront/StorefrontListing.php' => 'tells the apps which country a second shop stands in',
        'app/Services/Storefront/StorefrontPaymentMethods.php' => 'a way to pay the country has switched off is off in every shop there',
        'app/Services/Storefront/StorefrontResolver.php' => 'puts the country beside the shop in the context, and refuses a default that is a second shop',
        'app/Services/Storefront/StorefrontTax.php' => 'a sale is taxed by the country',
        'app/Services/Storefront/StorefrontTaxApproval.php' => 'what is approved is the tax of a country',
        'app/Services/Wallet/CustomerMarketBalances.php' => 'a customer has one balance in a country',
        'app/Services/Wallet/MarketBalanceAuthority.php' => 'which of the two records of a balance is believed is decided for a country',
        'app/Services/Wallet/MarketBalanceReader.php' => 'the balance of a country is what every shop of it recorded',
        'app/Services/Wallet/MarketShadowWrite.php' => 'the account a movement is mirrored in is the country\'s, read out of the shop the row names',
        'app/Services/Wallet/MarketsOfAHandMadeCredit.php' => 'the wallet a credit is put into is a country\'s',
        'app/Services/Wallet/ProvenMarketAccounts.php' => 'the proof is of the accounts of a country, read out of the shop a movement names',
        'app/Services/Wallet/Reconciliation/MarketAccountReconciler.php' => 'an account is compared with the rows of every shop of its country',
        'database/seeders/TestWorld/MarketGround.php' => 'the ground of a market is laid in a country the platform serves',
        'resources/themes/default/layouts/front-end/app.blade.php' => 'the dialling code a phone number starts with is the country\'s',
        'resources/themes/default/layouts/front-end/partials/_place.blade.php' => 'the flag beside the name of a shop is its country\'s',
        'resources/themes/default/web-views/blogs/blog-layouts.blade.php' => 'the dialling code a phone number starts with is the country\'s',
        'resources/views/admin-views/advertising/index.blade.php' => 'a file of products is named by the country its shop stands in',
        'resources/views/admin-views/creator-commissions/_rule-form.blade.php' => 'an agreement about earnings is written for one country or for every one',
        'resources/views/admin-views/creator-commissions/rules.blade.php' => 'an agreement is shown with the country it holds for',
        'resources/views/vendor-views/auth/forgot-password/index.blade.php' => 'the dialling code a telephone number starts with is the country\'s',
        'resources/views/admin-views/settings/partials/_days-by-country.blade.php' => 'the field that asks each country for how long it keeps a record',
        'app/Http/Controllers/Admin/Accounting/OdooTaxReportController.php' => 'a company, its books and its day are of a country',
        'app/Http/Controllers/Admin/Payments/ContractController.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Fulfillment/Decision/Parcels/ParcelsOfGoods.php' => 'a parcel leaves from the country the shop stands in',
        'app/Services/Fulfillment/Report/ReportByCompany.php' => 'a parcel leaves from the country the shop stands in',
        'app/Services/Geography/Address/DeliveryCountries.php' => 'the places and the destinations of a shop are those of the country it stands in',
        'app/Services/Geography/Coverage/Coverage.php' => 'the places and the destinations of a shop are those of the country it stands in',
        'app/Services/Geography/Matching/CarrierScopes.php' => 'the places and the destinations of a shop are those of the country it stands in',
        'app/Services/Geography/Matching/PlacesCentre.php' => 'the places and the destinations of a shop are those of the country it stands in',
        'app/Services/Markets/NewMarketAmounts.php' => 'a second shop is measured by the country it stands in',
        'app/Services/Markets/UnitsOfTheCurrency.php' => 'a second shop is measured by the country it stands in',
        'app/Services/Markets/WhatAMarketNeeds.php' => 'a second shop is measured by the country it stands in',
        'app/Services/Odoo/Channels/ChannelMoney.php' => 'a company, its books and its day are of a country',
        'app/Services/Odoo/Documents/Entries/MarketOfACurrency.php' => 'a company, its books and its day are of a country',
        'app/Services/Odoo/Expenses/ExpenseAccess.php' => 'a company, its books and its day are of a country',
        'app/Services/Odoo/Matching/MatchingScopes.php' => 'a company, its books and its day are of a country',
        'app/Services/Odoo/Taxes/Sources/TaxDays.php' => 'a tax is a country\'s',
        'app/Services/Odoo/Taxes/Who/TaxShops.php' => 'a tax is a country\'s',
        'app/Services/Payments/Bnpl/Connectors/PromiseConnector.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Bnpl/Connectors/PromisesOfTheEngine.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Doors/PlansToChoose.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Engine/Accounts/MerchantAccounts.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Engine/Compare/ComparesTheChoices.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Engine/Data/PaymentContext.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Engine/Move/CarriesOldAccountsOver.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Engine/Move/MovesAGateway.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Engine/Routing/FitsAContract.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Engine/Routing/PaymentRouter.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/Panel/Engine/AccountsOfTheEngine.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Payments/PayPlans/PriceBeingShown.php' => 'the merchant account and the terms of a payment are of the country the shop stands in',
        'app/Services/Shipping/DestinationsOutsideMarkets.php' => 'a parcel goes to a country',
        'app/Services/Fulfillment/Centre/PageOfAnAccount.php' => 'who may read what a carrier costs is asked for the country of the account',
        'resources/views/admin-views/fulfillment/partials/_own-parcel.blade.php' => 'who may read what a parcel costs is asked for the country of its order',
        'resources/views/admin-views/fulfillment/fulfillment-show.blade.php' => 'who may read what a shipment costs is asked for the country of its order',
    ];

    /** @var array<string, string> the readers that mean the SHOP itself, and why */
    private const STOREFRONT = [
        'app/Console/Commands/CatalogCodeReadinessCommand.php' => 'a product code is unique in one shop\'s catalogue',
        'app/Console/Commands/Concerns/ChecksStaffCountryCommandInput.php' => 'says whether products record the shop a scope narrows them by',
        'app/Console/Commands/CouponsOpenToEverybodyCommand.php' => 'tells an operator which shop gives a coupon',
        'app/Console/Commands/NotificationReadinessCommand.php' => 'each shop writes to its customers under its own name',
        'app/Console/Commands/SalesChannelsAccountMarketBackfillCommand.php' => 'a marketplace account sells one shop\'s catalogue',
        'app/Console/Commands/StorefrontBrandCommand.php' => 'a brand is a shop\'s',
        'app/Console/Commands/StorefrontDefaultCommand.php' => 'chooses the shop the bare address serves',
        'app/Console/Commands/StorefrontLifecycleCommand.php' => 'a shop is opened, paused and closed by itself',
        'app/Console/Commands/StorefrontMoneyCommand.php' => 'the minimum order and the free delivery are a shop\'s',
        'app/Console/Commands/StorefrontQueuesCommand.php' => 'the work waiting is a shop\'s',
        'app/Console/Commands/ThemeStartersCommand.php' => 'a ready-made theme is added to one shop, named by the operator',
        'app/Http/Controllers/Admin/CartMarketingController.php' => 'a cart is filled in one shop',
        'app/Http/Controllers/Admin/Marketplace/AuditLogController.php' => 'the trail is filtered by the shop a change was made for',
        'app/Http/Controllers/Admin/Marketplace/PaymentRoutingController.php' => 'a rule is written for a shop; the country it also names is where the order goes',
        'app/Http/Controllers/Admin/Order/OrderController.php' => 'the delivery countries and post codes an order may be sent to are those of the shop it was placed in',
        'app/Http/Controllers/Admin/Order/OrderEditController.php' => 'products are added to an order from the catalogue it was sold from',
        'app/Http/Controllers/Admin/Order/RefundController.php' => 'the trail of a refund names the shop the order was placed in',
        'app/Http/Controllers/Admin/Product/AttributeOptionValueController.php' => 'an option value is offered in a shop\'s catalogue',
        'app/Http/Controllers/Admin/Product/ProductArchiveController.php' => 'the products shown are the shops\' the scope has already read out of the employee\'s countries',
        'app/Http/Controllers/Admin/Product/ProductController.php' => 'a product is saved in, and copied to, one shop',
        'app/Http/Controllers/Admin/Promotion/FlashDealController.php' => 'the products offered first are those of the shops the deal runs in',
        'app/Http/Controllers/Admin/SalesChannels/ChannelProductController.php' => 'an account is linked to products of the shop it sells for',
        'app/Http/Controllers/Admin/SalesChannels/ChannelTaxonomyController.php' => 'a category is mapped for a shop\'s catalogue',
        'app/Http/Controllers/Admin/SalesChannels/Support/AccountForm.php' => 'an account is opened to sell one shop\'s catalogue',
        'app/Http/Controllers/Admin/SalesChannels/Support/StockAttention.php' => 'a pool is one shop\'s stock',
        'app/Http/Controllers/Admin/Settings/DeliveryRestrictionController.php' => 'a post code is delivered to by one shop',
        'app/Http/Controllers/Admin/Settings/ThemeManagementController.php' => 'a theme is made for a shop',
        'app/Http/Controllers/Admin/Settings/ThemeStudioController.php' => 'kept sections know the shop they were kept in, and only pasted in that one do they keep its products and pictures',
        'app/Http/Controllers/Admin/Storefront/StorefrontLegalTextController.php' => 'a legal text is published by a shop',
        'app/Http/Controllers/Admin/Vendor/VendorController.php' => 'the delivery countries and post codes an order may be sent to are those of the shop it was placed in',
        'app/Http/Controllers/RestAPI/PlatformAdmin/v1/MarketReadinessController.php' => 'a shop is ready to be sold in, and its currency is asked for with it',
        'app/Http/Controllers/RestAPI/v1/AttributeController.php' => 'the options a new product may have are a shop\'s',
        'app/Http/Controllers/RestAPI/v1/ConfigController.php' => 'the ways to pay an app is offered follow the rules written for the shop it has open',
        'app/Http/Controllers/RestAPI/v3/seller/OrderController.php' => 'a seller filters their orders by shop',
        'app/Http/Controllers/RestAPI/v3/seller/POSCartController.php' => 'a quote is counted in the money of the shop whose goods are in it',
        'app/Http/Controllers/RestAPI/v3/seller/POSController.php' => 'tells two products of one code apart by the shop that sells each',
        'app/Http/Controllers/RestAPI/v3/seller/SellerInventoryController.php' => 'a seller\'s stock is counted by shop',
        'app/Http/Controllers/RestAPI/v3/seller/VendorPaymentInfoController.php' => 'a way to be paid is offered in one shop, and the app of the seller is told which',
        'app/Http/Controllers/RestAPI/v3/seller/shippingController.php' => 'what a department costs to deliver is kept for each shop',
        'app/Http/Controllers/Admin/Shipping/ShippingMethodController.php' => 'the cost of a method comes back from its form in the money of the shop that offers it',
        'app/Http/Controllers/RestAPI/v3/seller/ShippingMethodController.php' => 'a delivery method is sold through one shop: the market written on a new one and the money its cost is typed in',
        'app/Http/Controllers/Vendor/Order/OrderController.php' => 'the delivery countries and post codes an order may be sent to are those of the shop it was placed in',
        'app/Http/Controllers/Vendor/Order/OrderEditController.php' => 'products are added to an order from the catalogue it was sold from',
        'app/Http/Controllers/Vendor/Product/ProductController.php' => 'a sheet of products is read into one shop\'s catalogue',
        'app/Http/Middleware/ApplySeoRedirects.php' => 'a redirect rule is written for one shop\'s addresses',
        'app/Http/Middleware/EnsureStorefrontIsAvailable.php' => 'the shop that is asked for is the one that may be closed',
        'app/Http/Middleware/FileSessionPerStorefront.php' => 'what a visitor\'s session holds of a shop is filed under that shop',
        'app/Http/Middleware/ScopeMoneyToMarket.php' => 'a price is typed in the money of the shop the product is sold in',
        'app/Http/Middleware/ServeStorefrontPathPrefix.php' => 'the path names a shop',
        'app/Http/Requests/Admin/ShippingMethodRequest.php' => 'a new method names the added shop it is for',
        'app/Http/Requests/Admin/Storefront/NewMarketRequest.php' => 'a second shop sells in the money of the first shop of its country',
        'app/Http/Requests/ProductAddRequest.php' => 'a product code is unique in one shop\'s catalogue',
        'app/Jobs/Concerns/MarketOfTheWork.php' => 'a job goes to the queue of the shop its order or product belongs to',
        'app/Jobs/Middleware/ServeInItsStorefront.php' => 'a job runs inside the shop it was written for',
        'app/Listeners/SendReferralRegistrationNotificationListener.php' => 'the message is written by the shop the friend registered in',
        'app/Models/AnalyticScript.php' => 'a measuring script stands on the pages of one shop',
        'app/Models/ArchivedProduct.php' => 'a product that is gone is kept with the shop that sold it',
        'app/Models/AuditLog.php' => 'the trail names the shop a change was made for',
        'app/Models/CategoryShippingCost.php' => 'the cost of a category is a shop\'s price',
        'app/Models/Coupon.php' => 'a coupon is given by a shop',
        'app/Models/DeliveryCountryCode.php' => 'a country is delivered to by one shop',
        'app/Models/DeliveryZipCode.php' => 'a post code is delivered to by one shop',
        'app/Models/ErrorLogs.php' => 'an address was not found in the shop it was asked in',
        'app/Models/LoyaltyPointTransaction.php' => 'the row names the shop the points were earned in; the balance is the country\'s',
        'app/Models/OfflinePaymentMethod.php' => 'an account outside a gateway is offered at the checkout of one shop',
        'app/Models/Product.php' => 'a product is sold in one shop',
        'app/Models/Redirect.php' => 'a redirect rule is written for one shop\'s addresses',
        'app/Models/RefundTransaction.php' => 'a refund gives back a sale of one shop',
        'app/Models/RobotsMetaContent.php' => 'what a page says to a search engine is a shop\'s',
        'app/Models/Scopes/NewsletterMarketScope.php' => 'a subscriber subscribed to one shop\'s letter',
        'app/Models/Scopes/OneMarketsSettingsRowScope.php' => 'a visitor reads the settings of the shop they are in, and an employee those of the shops they work with',
        'app/Models/Scopes/SellerMarketProductScope.php' => 'a seller is let into shops',
        'app/Models/Scopes/StaffCountryProductRowScope.php' => 'the rows are the shops\' the scope has already read out of the employee\'s countries',
        'app/Models/Scopes/StaffCountryProductScope.php' => 'the products are the shops\' the scope has already read out of the employee\'s countries',
        'app/Models/ShippingMethod.php' => 'a way to ship is offered by a shop',
        'app/Models/StorefrontEntityVisibility.php' => 'what the shops share, such as a category or a brand, is shown or hidden in each',
        'app/Models/StorefrontLegalAcceptance.php' => 'a customer accepted the terms of the shop they bought from',
        'app/Models/Subscription.php' => 'a subscriber subscribed to one shop\'s letter',
        'app/Models/Theme.php' => 'a theme dresses one shop',
        'app/Models/ThemeSavedPart.php' => 'sections are kept from the theme of one shop',
        'app/Models/WalletTransaction.php' => 'the row names the shop the money moved in; the balance is the country\'s',
        'app/Observers/ProductTrailObserver.php' => 'the line about a product names the shop that sells it',
        'app/Observers/SellerWebhookEventObserver.php' => 'the shop an order was placed in or a product is sold in, compared with the markets the seller is granted',
        'app/Repositories/OrderRepository.php' => 'orders are filtered by the shop they were placed in',
        'app/Repositories/ProductRepository.php' => 'products are filtered by the shop that sells them',
        'app/Repositories/RobotsMetaContentRepository.php' => 'what a page says to a search engine is a shop\'s',
        'app/Repositories/SalesFiguresRepository.php' => 'a goal is reached by the orders placed in its shop, and the stock of a market is of the products its shop sells',
        'app/Rules/NewCouponCountryInStaffScope.php' => 'the shop a new coupon is stored for is one the employee may see',
        'app/Rules/NewProductCountryInStaffScope.php' => 'the shop a new product is stored in is one the employee may see',
        'app/Services/Accounting/Odoo/OdooConnections.php' => 'reads the money of the entry the company\'s country has',
        'app/Services/Advertising/ProductFeed.php' => 'a file of products is one shop\'s catalogue, written as that shop',
        'app/Services/AuditLogger.php' => 'the trail names the shop a change was made in',
        'app/Services/BannerPlacementService.php' => 'a banner hangs in a shop',
        'app/Services/CartService.php' => 'a point-of-sale cart holds one shop\'s products',
        'app/Services/Catalog/BulkImportCountry.php' => 'a file is imported into one shop\'s catalogue',
        'app/Services/Catalog/ProductArchive.php' => 'a product comes back into the shop that sold it, where its code has to be free',
        'app/Services/Catalog/ProductCodeIndex.php' => 'a product code is unique in one shop\'s catalogue',
        'app/Services/Catalog/ProductCodeIndexBlocked.php' => 'a product code is unique in one shop\'s catalogue',
        'app/Services/Catalog/ProductCodeReadiness.php' => 'the codes two shops share are counted by shop',
        'app/Services/Catalog/ProductCodeScope.php' => 'a product code is unique in one shop\'s catalogue',
        'app/Services/Catalog/ProductCodeSites.php' => 'the record of where a code is looked for inside one shop\'s catalogue',
        'app/Services/Catalog/ProductCopyRefused.php' => 'names the field that chooses the shop a product is copied to',
        'app/Services/Catalog/ProductCopyToCountry.php' => 'the copy is sold by another shop',
        'app/Services/Catalog/ProductFormPrefill.php' => 'a copy keeps its source\'s figures while it stays in the same shop',
        'app/Services/Catalog/Works/AskerOfAWork.php' => 'the shops an employee works with are those the scope has already read out of their countries',
        'app/Services/Catalog/Works/WorkOnASheet.php' => 'a new product of a sheet is put into one shop\'s catalogue',
        'app/Services/Catalogue/ProductMoneyUnit.php' => 'a price is typed in the money of the shop the product is sold in',
        'app/Services/Checkout/OrderCurrencyBackfill.php' => 'the money of an order is the money of the shop that sold it',
        'app/Services/Checkout/PointOfSaleSaleRule.php' => 'whether a counter sale is allowed is asked of the shop whose products are in it',
        'app/Services/Commerce/CampaignCoupons.php' => 'The shop a customer buys in, to say whether a campaign that names the coupon is live there. A coupon belongs to one shop (CouponCountry), and a second shop of the country has coupons and campaigns of its own.',
        'app/Services/Coupon/CouponAllowance.php' => 'what a customer has used of a coupon is counted in the shop that gives it',
        'app/Services/Coupon/CouponRedemption.php' => 'a use of a coupon is recorded for the shop of the order',
        'app/Services/Coupon/CouponsThatNameNobody.php' => 'the audit line of a coupon names the shop that gives it',
        'app/Services/CouponService.php' => 'a coupon is given by a shop',
        'app/Services/CustomerMessages/CustomerMessenger.php' => 'a message is written as the shop it speaks for',
        'app/Services/CustomerMessages/Kinds/WordsToAGroup.php' => 'a letter to a group is dressed as the shop it speaks for',
        'app/Services/CustomerMessages/MarketOfTheMessage.php' => 'a message about an order or a product speaks for the shop of it',
        'app/Services/DeliverySyria/NumberOfAParcel.php' => 'the audit line of a number written by hand names the shop of the order',
        'app/Services/DeliverySyria/ParcelOfAnOrder.php' => 'a way to ship is offered by a shop, and an order of another one is not sent by it',
        'app/Services/DiscountShares/DiscountTerms.php' => 'the shop that gives a coupon is one of the terms a seller agrees to',
        'app/Services/Customer/WalletOrderDebit.php' => 'a debit is given back at the places of the shop whose checkout took it',
        'app/Services/Customer/WhatACustomerHolds.php' => 'what a customer holds in a country is printed in the money of its own shop',
        'app/Services/Dashboard/FiguresInMoney.php' => 'the currencies stand in the order of the shops that sell in them, and a zero is written in the money of a shop',
        'app/Services/Dashboard/SalesGoals.php' => 'a goal is set for one shop, in its own money',
        'app/Services/DeepLink/AppLinkService.php' => 'a link opens the app in a shop',
        'app/Services/Fulfillment/OrderItemOwnershipSnapshotter.php' => 'a line is recorded for the shop that sold it',
        'app/Services/Fulfillment/OrderPaymentStatusByHand.php' => 'the trail names the shop the order was placed in',
        'app/Services/Fulfillment/OwnershipHistory.php' => 'a line is recorded for the shop that sold it',
        'app/Services/Fulfillment/Providers/M5azn/M5aznProductImporter.php' => 'the products are imported into one shop\'s catalogue',
        'app/Services/Fulfillment/Support/RefusalInWords.php' => 'names the refusal of a connection whose shop is not one of the configured ones; it reads no row',
        'app/Services/Fulfillment/ProviderSettingsForm.php' => 'a connection says whose catalogue its products are looked for in',
        'app/Services/Fulfillment/ProviderStorefrontCountry.php' => 'a connection says whose catalogue its products are looked for in',
        'app/Services/Marketing/MarketingMarket.php' => 'a customer answers one shop, and an answer to it is none to another',
        'app/Services/Marketing/MarketingStorefront.php' => 'a message is sent as the shop it speaks for',
        'app/Services/Analytics/Reporting/WordsOfTheVisits.php' => 'which shops sell in a currency, and whether the place a visit came from is one of the shops',
        'app/Services/Marketplace/AccountInTheGrant.php' => 'the currency each shop key sells in, and which keys are of a country somebody holds',
        'app/Services/Marketplace/FeeSimulatorService.php' => 'the sale it works out is one of the shop the product is sold in, in the money of that shop',
        'app/Services/Marketplace/GoodsByNumber.php' => 'a product found by its name is told with the shop it is sold in',
        'app/Services/Marketplace/PaymentRoutingService.php' => 'a rule is written for the shop an order is placed in',
        'app/Services/Marketplace/SellerAuditTrailService.php' => 'a seller reads the trail of the shops they are let into',
        'app/Services/Marketplace/SellerMarketListing.php' => 'a seller is let into shops',
        'app/Services/Marketplace/SellerMarketScope.php' => 'a seller is let into shops',
        'app/Services/Marketplace/SellerMarketTotals.php' => 'a seller\'s orders are counted by shop',
        'app/Services/Marketplace/SellerStorefront.php' => 'the shop the seller app has open',
        'app/Services/Marketplace/ShopInTheGrant.php' => 'a seller who sold nothing reads it in the money of the first shop they are let into',
        'app/Services/Marketplace/TellTheSellersSystem.php' => 'what a seller\'s system is told is about a product or an order of one shop',
        'app/Services/Marketplace/UnitsPromisedToOrders.php' => 'the orders of the shop a product is sold in hold its units',
        'app/Services/Marketplace/WarehouseMarkets.php' => 'a warehouse serves the shops whose products it holds',
        'app/Services/Markets/MarketConfirmations.php' => 'a shipping method belongs to one shop',
        'app/Services/Markets/MarketRegister.php' => 'a row of the register is one shop, laid as an entry of the configured shops',
        'app/Services/Markets/MarketRegisterWriter.php' => 'a shop is added, retired and deleted under its own key',
        'app/Services/Markets/MarketSetup.php' => 'one shop is set up at a time, with its own rows and in its own money',
        'app/Services/Markets/NewMarketReadiness.php' => 'a shop has shelves and products of its own',
        'app/Services/Markets/NewMarketShipping.php' => 'a way to ship is offered by a shop, and an added one is priced in its own money',
        'app/Services/Markets/ShippedMarkets.php' => 'a row is compared with the entry of the shop it names',
        'app/Services/MyFatoorah/CompanyConnection.php' => 'reads the money a country\'s own shop trades in',
        'app/Services/MyFatoorah/GatewayAvailability.php' => 'asks whether a shop is served at all',
        'app/Services/Notification/BroadcastMarkets.php' => 'a broadcast is sent by a shop',
        'app/Services/Notification/BrowserPushTopics.php' => 'a browser is told the news of the shop it is reading',
        'app/Services/Notification/CartMarketingMarkets.php' => 'a cart is reminded of by the shop it was filled in',
        'app/Services/Notification/MarketEmailTemplate.php' => 'a letter is written by a shop',
        'app/Services/Notification/MarketNotificationText.php' => 'a message is worded by a shop',
        'app/Services/Notification/MarketTemplateWriter.php' => 'a letter is written by a shop',
        'app/Services/Notification/MarketWording.php' => 'a message is worded by a shop',
        'app/Services/Notification/MessageLanguage.php' => 'a shop writes in a language it presents',
        'app/Services/Notification/NewsletterMarkets.php' => 'a subscriber subscribed to one shop\'s letter',
        'app/Services/Notification/NotificationAccountBoard.php' => 'a shop sends from its own account',
        'app/Services/Notification/NotificationAttemptLog.php' => 'a message was tried for a shop',
        'app/Services/Notification/NotificationProfiles.php' => 'a shop sends under its own name',
        'app/Services/Notification/OperatorMarkets.php' => 'an operator writes for a shop',
        'app/Services/Notification/SellerPhones.php' => 'a person is told of the orders and the products of the shops they are let into',
        'app/Services/OperationalCosts/Reports/ProductNames.php' => 'the products named are the shops\' the scope has already read out of the employee\'s countries',
        'app/Services/OperationalCosts/Support/StockLocationResolver.php' => 'goods are received on the shelf of the shop they are bought for',
        'app/Services/Orders/Reconciliation/OrderJudge.php' => 'a payment is held against its order, and both record the shop',
        'app/Services/Orders/Reconciliation/OrderMoney.php' => 'the money of orders is counted by the shop each was placed in',
        'app/Services/Orders/Reconciliation/OrderMoneyReader.php' => 'reads the shop an order, a payment and a refund record',
        'app/Services/Orders/Reconciliation/PaymentJudge.php' => 'a payment of no order is counted by the shop it was made in',
        'app/Services/Orders/Reconciliation/RefundJudge.php' => 'a refund is counted by the shop its order was placed in',
        'app/Services/Panel/MarketsOfTheReader.php' => 'a list is put in order by an amount only while the shops it stands for trade in one money',
        'app/Services/Payments/Bnpl/BnplAccountCard.php' => 'reads the money a country\'s own shop trades in',
        'app/Services/Payments/Bnpl/BnplEligibility.php' => 'reads the money a country\'s own shop trades in',
        'app/Services/Payments/Bnpl/BnplPaymentStart.php' => 'an attempt records the shop it was made in',
        'app/Services/Payments/Bnpl/BnplPromiseDesk.php' => 'a line of the trail names the shop it is about',
        'app/Services/Payments/Bnpl/BnplSettlement.php' => 'a line of the trail names the shop it is about',
        'app/Services/Payments/GatewayAgreements.php' => 'reads the money a country\'s own shop trades in',
        'app/Services/Payments/PaymentAccountBinding.php' => 'a payment is stamped with the shop its order was placed in, so the two can be compared',
        'app/Services/Payments/PaymentBelongsToOrder.php' => 'the shop a payment was started in is the shop of the order it pays',
        'app/Services/Payments/PaymentCases.php' => 'the payments shown are the shops\' the scope has already read out of the employee\'s countries',
        'app/Services/Payments/PaymentReturnsToItsStorefront.php' => 'a customer comes back from the gateway to the shop they left',
        'app/Services/Payments/WaysToPayInEachMarket.php' => 'what a customer can pay with is asked in every open shop, the way its checkout asks',
        'app/Services/Platform/Policy.php' => 'an amount that waits for a second person is written for every money a shop of this platform sells in',
        'app/Services/PlatformAdmin/Management/PlatformBanners.php' => 'an operator who sees every shop shows a popup of them all',
        'app/Services/PlatformAdmin/Management/PlatformCouponDrafts.php' => 'a coupon is drafted for a shop',
        'app/Services/PlatformAdmin/Management/PlatformCoupons.php' => 'a coupon is in the currency of its shop',
        'app/Services/PlatformAdmin/Management/PlatformOwnProducts.php' => 'a product of the platform is sold in a shop',
        'app/Services/PlatformAdmin/Management/PlatformProductSets.php' => 'a set of products belongs to every shop, so it is changed by an operator who sees them all',
        'app/Services/PlatformAdmin/Management/PlatformThemePublications.php' => 'a theme is seen in shops, and is published by an operator who sees them all',
        'app/Services/PlatformAdmin/PlatformAlertAcknowledgements.php' => 'an alert is raised for a shop',
        'app/Services/PlatformAdmin/PlatformAlertPushes.php' => 'what the phones were told is remembered for the shop the alert is about',
        'app/Services/PlatformAdmin/PlatformHealthService.php' => 'the payments and the accounts that need attention are counted by shop',
        'app/Services/PlatformAdmin/PlatformMarketConfiguration.php' => 'says how one shop is configured',
        'app/Services/PlatformAdmin/PlatformMarketFigures.php' => 'the figures are a shop\'s',
        'app/Services/PlatformAdmin/PlatformMarketNotes.php' => 'a note is written about a shop',
        'app/Services/PlatformAdmin/PlatformMarketOperationalSettings.php' => 'the settings are a shop\'s',
        'app/Services/PlatformAdmin/PlatformOrderExport.php' => 'orders are exported by the shop they were placed in',
        'app/Services/PlatformAdmin/PlatformOverviewService.php' => 'says which column each figure of a shop is read from',
        'app/Services/PlatformAdmin/PlatformPaymentOrigins.php' => 'a payment is put in the shop its order was placed in',
        'app/Services/PlatformAdmin/PlatformSellerTaskApprovals.php' => 'a task is approved for a shop',
        'app/Services/PlatformAdmin/PlatformStockReviews.php' => 'stock is reviewed in the shop that holds it',
        'app/Services/PlatformAdmin/PlatformSupportIssues.php' => 'an issue is about a shop',
        'app/Services/PlatformAdmin/PlatformWebhookFailures.php' => 'a courier\'s event is counted in the shop of the order it is about',
        'app/Services/Pos/SellerAppSale.php' => 'a counter sale is counted in the money of the shop whose goods are sold',
        'app/Services/Pos/TillCart.php' => 'an amount taken off a counter is read in the money of the shop whose goods are on it',
        'app/Services/Pos/TillCounter.php' => 'the reader of the balance is handed the shop whose goods are on the counter, and asks for its country itself',
        'app/Services/Pos/TillSaleWriter.php' => 'a counter sale is converted in the money of the shop whose goods are sold',
        'app/Services/Privacy/ConsentRules.php' => 'what a visitor is asked is asked by the shop they are in',
        'app/Services/ProductService.php' => 'a product is saved in one shop',
        'app/Services/Marketplace/ProductReview/ProductChangeReview.php' => 'the audit line of an answer names the shop of the product',
        'app/Services/Profiles/Commission/CommissionBase.php' => 'what is earned is reckoned from an order, with the shop it was placed in',
        'app/Services/Profiles/Commission/CommissionLines.php' => 'a line of earnings is written for the shop of its order',
        'app/Services/Profiles/Credit/ProfileCoupons.php' => 'the audit line of a coupon given or taken names the shop of the coupon',
        'app/Services/Profiles/ProfileSettings.php' => 'the theme that has a say is the one the shop wears',
        'app/Services/Profiles/StorefrontVisit.php' => 'somebody came to a page in one shop, and that counts in that shop alone',
        'app/Services/Refund/CancellationRefund.php' => 'the audit line of a cancellation names the shop the order was placed in',
        'app/Services/Refund/ExchangeOfAReturn.php' => 'what is sent in the place of a return is an order of the shop the first one was placed in',
        'app/Services/Refund/HowAReturnReachesTheWallet.php' => 'the account a return goes into is the one of the shop the order was placed in',
        'app/Services/Refund/MoneyOwedAfterACancellation.php' => 'the audit line of money given back names the shop the order was placed in',
        'app/Services/Refund/SecondLookAtARefusal.php' => 'the audit line of a second look names the shop the order was placed in',
        'app/Services/Reports/WalletBonusReport.php' => 'a country is offered while its own shop serves visitors, and a total is of the shop its movements were made in',
        'app/Services/Retention/AbandonedCartService.php' => 'a cart is reminded of by the shop it was filled in',
        'app/Services/SalesChannels/ChannelAccountService.php' => 'an account is opened to sell one shop\'s catalogue',
        'app/Services/SalesChannels/Dispatch/ChannelOrderMarket.php' => 'an order from a marketplace is a sale of the shop its account sells for',
        'app/Services/SalesChannels/Inventory/Allocation/DirtyPools.php' => 'a pool is one shop\'s stock',
        'app/Services/SalesChannels/Inventory/Allocation/PoolMarket.php' => 'a pool is one shop\'s stock',
        'app/Services/SalesChannels/Inventory/InventoryLocationMarket.php' => 'a location holds one shop\'s stock',
        'app/Services/SalesChannels/Inventory/InventoryLocationService.php' => 'a location holds one shop\'s stock',
        'app/Services/SalesChannels/Inventory/LocationStockPage.php' => 'a location holds one shop\'s stock',
        'app/Services/SalesChannels/Inventory/LocationStockReader.php' => 'a location holds one shop\'s stock',
        'app/Services/SalesChannels/Inventory/PoolKey.php' => 'a pool is one shop\'s stock',
        'app/Services/SalesChannels/Publishing/ChannelMarketMatch.php' => 'an account publishes products of the shop it sells for',
        'app/Services/SalesChannels/Support/ChannelAccountCountry.php' => 'the shop a marketplace account sells for',
        'app/Services/SalesChannels/Support/ChannelAccountMarketStop.php' => 'an account stops when the shop it sells for does',
        'app/Services/SalesChannels/Support/ChannelMoney.php' => 'a listing is priced in the money of its shop',
        'app/Services/SalesChannels/Support/ChannelSettings.php' => 'an account names the shop it sells for',
        'app/Services/SellerCenter/Diary.php' => 'a change of the shop a row belongs to is said by the name of that shop',
        'app/Services/SellerIntelligence/InsightMoney.php' => 'an amount in a sentence is written in the money of the shop its rows were sold in',
        'app/Services/SellerIntelligence/Producers/FinanceIntegrityProducer.php' => 'an amount in a sentence is written in the money of the shop its rows were sold in',
        'app/Services/SellerIntelligence/Producers/InventoryRiskProducer.php' => 'the figure beside a warning is in the money of the shop its row was sold in',
        'app/Services/SellerIntelligence/Producers/OrderSlaProducer.php' => 'the figure beside a warning is in the money of the shop its row was sold in',
        'app/Services/SellerIntelligence/Producers/OrderStateProducer.php' => 'an amount in a sentence is written in the money of the shop its rows were sold in',
        'app/Services/SellerIntelligence/Producers/OrderStuckProducer.php' => 'the figure beside a warning is in the money of the shop its row was sold in',
        'app/Services/SellerIntelligence/Producers/PricingRiskProducer.php' => 'an amount in a sentence is written in the money of the shop its rows were sold in',
        'app/Services/SellerIntelligence/Producers/ReturnsRiskProducer.php' => 'the figure beside a warning is in the money of the shop its row was sold in',
        'app/Services/SellerIntelligence/Producers/ShippingExceptionProducer.php' => 'an amount in a sentence is written in the money of the shop its rows were sold in',
        'app/Services/SellerIntelligence/Producers/StaleInventoryProducer.php' => 'an amount in a sentence is written in the money of the shop its rows were sold in',
        'app/Services/Seo/AddressNotFound.php' => 'an address was not found in the shop it was asked in',
        'app/Services/Seo/ProductsGoneForGood.php' => 'an address that led to a product is remembered for the shop that sold it',
        'app/Services/Seo/SlugRedirectSuggester.php' => 'a renamed page is redirected in the shop that has it',
        'app/Services/Seo/StorefrontPageMeta.php' => 'what a page says to a search engine is a shop\'s',
        'app/Services/Seo/StorefrontRobotsFile.php' => 'the rules and the paths of the file are the shops\'',
        'app/Services/Seo/StorefrontSeo.php' => 'an address, and whether it may be indexed, is a shop\'s',
        'app/Services/Seo/StorefrontSitemap.php' => 'a sitemap lists one shop\'s catalogue',
        'app/Services/Shipping/DestinationShippingCost.php' => 'a cart is filled in one shop; the book of routes reads its country out of it',
        'app/Services/ShippingMethodService.php' => 'a way to ship is offered by a shop',
        'app/Services/Staff/StaffByMarket.php' => 'the people are counted beside the name of every shop that is served',
        'app/Services/Staff/StaffCountryScope.php' => 'the money of a rider is of the shops that sell in its currency',
        'app/Services/Staff/StaffOrderVisibility.php' => 'the orders are the shops\' the scope has already read out of the employee\'s countries',
        'app/Services/Staff/StaffSearchHits.php' => 'the products are the shops\' the scope has already read out of the employee\'s countries',
        'app/Services/StockClearanceProductService.php' => 'a discount is typed in the money of the shop the product is sold in',
        'app/Services/Storefront/CheckoutLegalAcceptance.php' => 'a customer accepted the terms of the shop they bought from',
        'app/Services/Storefront/CouponCountry.php' => 'a coupon is given by a shop',
        'app/Services/Storefront/LedgerAttribution.php' => 'a ledger row names the shop the movement came from',
        'app/Services/Storefront/LegacyModeSafety.php' => 'counts the rows of the shops that would be read as the default one\'s',
        'app/Services/Storefront/MarketOfAHistoricalRow.php' => 'a row of before the storefronts is given the shop its sale was made in',
        'app/Services/Storefront/MarketOfAPayment.php' => 'a payment records the shop it was made in',
        'app/Services/Storefront/MarketOfASettingsRow.php' => 'a settings row is written for one shop',
        'app/Services/Storefront/OrderMarketReading.php' => 'tells a customer which shop sold them an order',
        'app/Services/Storefront/OrderNotificationContext.php' => 'a message about an order is written by the shop it was placed in',
        'app/Services/Storefront/OrderStorefront.php' => 'an order is labelled with, and found by, the shop it was placed in',
        'app/Services/Storefront/OrderStorefrontSnapshot.php' => 'an order is stamped with the shop it is placed in; its company is asked of the registry',
        'app/Services/Storefront/PaymentStorefront.php' => 'a payment is finished in the shop it was started in',
        'app/Services/Storefront/ProductCountry.php' => 'a product is saved in one shop',
        'app/Services/Storefront/PromotionMarkets.php' => 'a promotion runs in shops',
        'app/Services/Storefront/RefundOrderMoney.php' => 'a refund copies the shop the order records',
        'app/Services/Storefront/SaudiBackfill.php' => 'the rows of before the storefronts are the default shop\'s',
        'app/Services/Storefront/ShippingRuleDrafts.php' => 'a shipping rule is drafted for a shop',
        'app/Services/Storefront/StorefrontAdminBoard.php' => 'one card for each shop',
        'app/Services/Storefront/StorefrontCatalog.php' => 'a catalogue, a cart and a cached list are a shop\'s',
        'app/Services/Storefront/StorefrontCatalogueReadiness.php' => 'counts what one shop has to sell',
        'app/Services/Storefront/StorefrontCategoryShippingCosts.php' => 'the cost of a category is a shop\'s price',
        'app/Services/Storefront/StorefrontChoice.php' => 'a visitor chooses a shop',
        'app/Services/Storefront/StorefrontContext.php' => 'a cached answer is one shop\'s',
        'app/Services/Storefront/StorefrontCurrency.php' => 'prices, the minimum order and the free delivery are a shop\'s',
        'app/Services/Storefront/MultiCountryMode.php' => 'asks whether the shop\'s own shop would go on selling before a second country is allowed',
        'app/Services/Storefront/StorefrontDefault.php' => 'chooses the shop the bare address serves',
        'app/Services/Storefront/StorefrontLaunchChecks.php' => 'counts what is missing from one shop before it opens',
        'app/Services/Storefront/StorefrontLegalAcceptanceRecorder.php' => 'a customer accepted the terms of the shop they bought from',
        'app/Services/Storefront/MarketSupportTelephone.php' => 'an operator writes the telephone of a shop',
        'app/Services/Storefront/StorefrontLegalPages.php' => 'the pages are the shop\'s own texts',
        'app/Services/Storefront/StorefrontLegalPublisher.php' => 'a legal text is published by a shop',
        'app/Services/Storefront/StorefrontLegalReview.php' => 'a legal text is reviewed for a shop',
        'app/Services/Storefront/StorefrontLegalReviewPack.php' => 'a lawyer is handed the texts of a shop',
        'app/Services/Storefront/StorefrontLifecycle.php' => 'a shop is opened, paused and closed by itself',
        'app/Services/Storefront/StorefrontListing.php' => 'the apps are given the list of shops to choose from',
        'app/Services/Storefront/StorefrontMarketingStop.php' => 'a shop that is closed stops writing to its customers',
        'app/Services/Storefront/StorefrontMarketRows.php' => 'the one rule for rows that belong to a shop',
        'app/Services/Storefront/StorefrontPathPrefix.php' => 'the path names a shop',
        'app/Services/Storefront/StorefrontPaymentMethods.php' => 'a shop may switch off a way to pay that its country leaves on',
        'app/Services/Storefront/StorefrontQueues.php' => 'the work waiting is a shop\'s',
        'app/Services/Storefront/StorefrontResolver.php' => 'decides which shop a request is for',
        'app/Services/Storefront/StorefrontSellingGate.php' => 'a shop may sell or may not',
        'app/Services/Storefront/StorefrontShippingMethods.php' => 'a way to ship is offered by a shop',
        'app/Services/Storefront/StorefrontStopRedirect.php' => 'a visitor is sent on from a shop that is closed',
        'app/Services/Storefront/StorefrontUrl.php' => 'an address is a shop\'s',
        'app/Services/Storefront/StorefrontVisibility.php' => 'what the shops share, such as a category or a brand, is shown or hidden in each',
        'app/Services/TestWorld/WhoOwnsEveryRow.php' => 'counts the rows of each shop of the test world',
        'app/Services/TestWorld/WorldReconciliation.php' => 'compares the shop of an order with the shops of its goods',
        'app/Services/Theme/LocalisedSettings.php' => 'the languages a visitor may choose are the ones the shop presents',
        'app/Services/Theme/SectionDataResolver.php' => 'a section leaves out what another shop sells',
        'app/Services/Theme/SectionVisibility.php' => 'a section of a shared theme is shown in the shops it names',
        'app/Services/Theme/StorefrontBrand.php' => 'a brand is a shop\'s',
        'app/Services/Theme/StorefrontThemeResolver.php' => 'a theme dresses one shop',
        'app/Services/Theme/StorefrontThemeRenderer.php' => 'a picture may have a version of its own for each shop',
        'app/Services/Theme/Studio/ThemeParts.php' => 'what an employee kept in one shop is offered to those who work with that shop',
        'app/Services/Theme/ThemeCopyToMarket.php' => 'a theme is copied to another shop',
        'app/Services/Theme/ThemeDelivery.php' => 'the app is sent the picture of the shop it is in, where the picture has one for it',
        'app/Services/Theme/ThemeScheduleClock.php' => 'a section is scheduled by the clock of the shop it hangs in, which its entry names',
        'app/Services/Theme/ThemeStorefrontSelection.php' => 'the editor has one shop\'s theme open',
        'app/Services/Vendor/MarketsOfTheShops.php' => 'the shops the products of a vendor are sold in, the one with the most of them first',
        'app/Services/Wallet/MarketsOfAHandMadeCredit.php' => 'a country is offered while its own shop serves visitors',
        'app/Services/Wallet/Reconciliation/MarketAccountReconciler.php' => 'finds the rows that name no shop, and those that name one the platform does not have',
        'app/Services/Wallet/WalletRowMoney.php' => 'a movement records the shop it was made in, and the rule it is handed to asks for the country',
        'app/Traits/OrderEditManager.php' => 'what is still owed is paid under the settings of the shop the order was placed in',
        'app/Utils/CartManager.php' => 'a line is put in the cart of the shop it was chosen in',
        'app/Utils/currency.php' => 'a price is shown in the money of the shop the product is sold in',
        'app/Utils/CustomerManager.php' => 'a support ticket is kept with the shop it is written in',
        'app/Utils/OrderManager.php' => 'an order is found by, and shipped the way of, the shop it was placed in',
        'app/Utils/ProductManager.php' => 'products are filtered by the shop that sells them',
        'database/seeders/GccStagingSeeder.php' => 'invents a catalogue for each shop of a rehearsal',
        'database/seeders/TestWorld/Ledgers.php' => 'an invented movement is made in the shop of its order',
        'database/seeders/TestWorld/MarketGoods.php' => 'an invented product is sold in one shop',
        'database/seeders/TestWorld/MarketGround.php' => 'the ways to ship and the tax of the test world are a shop\'s',
        'database/seeders/TestWorld/MarketPromotions.php' => 'an invented coupon, campaign or letter is one shop\'s',
        'database/seeders/TestWorld/MarketSales.php' => 'an invented order is placed in one shop, and what follows it stays there',
        'database/seeders/TestWorld/TestWorldBuilder.php' => 'asks whether a shop of the test world has goods already',
        'resources/themes/default/layouts/front-end/partials/_header.blade.php' => 'names the shop a visitor is in',
        'resources/views/admin-views/coupon/add-new.blade.php' => 'a coupon is shown with the shop it is used in',
        'resources/views/admin-views/coupon/partials/_storefront-country.blade.php' => 'the field that chooses the shop of a coupon',
        'resources/views/admin-views/customer/subscriber-list.blade.php' => 'a subscriber subscribed to one shop\'s letter',
        'resources/views/admin-views/fulfillment/partials/_storefront-country-field.blade.php' => 'the field that says whose catalogue a connection looks in',
        'resources/views/admin-views/marketplace/partials/_deed.blade.php' => 'the trail names the shop a change was made for',
        'resources/views/admin-views/support-ticket/partials/_open.blade.php' => 'the shop a question was asked in',
        'resources/views/admin-views/notification-accounts/index.blade.php' => 'a shop sends from its own account',
        'resources/views/admin-views/order/_fulfillments-card.blade.php' => 'an employee works on the shipments of the shop an order was placed in',
        'resources/views/admin-views/order/partials/_glance.blade.php' => 'an order is shown with the shop it was placed in',
        'resources/views/admin-views/order/partials/details/_stage.blade.php' => 'an order is shown with the shop it was placed in',
        'resources/views/admin-views/order/pay-later-promises.blade.php' => 'a payment is shown with the shop it was started in',
        'resources/views/admin-views/partials/_fulfillment-provider.blade.php' => 'an employee chooses the provider of a product of a shop they work with',
        'resources/views/admin-views/partials/_market-of-a-settings-row.blade.php' => 'the field that chooses the market of a settings row',
        'resources/views/admin-views/partials/_product-filters-sections.blade.php' => 'products are filtered by the shop that sells them',
        'resources/views/admin-views/pos/order/order-details.blade.php' => 'a counter sale is shown with the shop it was made in',
        'resources/views/admin-views/pos/partials/_search-product.blade.php' => 'a code that two shops use is told apart by the shop its product is sold in',
        'resources/views/admin-views/pos/partials/_single-product.blade.php' => 'a product on the shelf wears the flag of the shop it is sold in',
        'resources/views/admin-views/product/partials/_bulk-import-country.blade.php' => 'the field that chooses whose catalogue a file is imported into',
        'resources/views/admin-views/product/making/_known-values.blade.php' => 'an option value is offered in a shop\'s catalogue',
        'resources/views/admin-views/product/making/_sizes-and-colours.blade.php' => 'the recorded values offered are those of the shop the product is sold in',
        'resources/views/admin-views/product/partials/_glance.blade.php' => 'a product is shown with the shop that sells it',
        'resources/views/admin-views/product/partials/_storefront-country.blade.php' => 'the field that chooses the shop of a new product',
        'resources/views/admin-views/product/partials/file/_thing.blade.php' => 'the file of a product names the shop that sells it',
        'resources/views/admin-views/product/partials/list/_paper.blade.php' => 'a product that waits is shown with the shop that wants to sell it',
        'resources/views/admin-views/product/partials/list/_row.blade.php' => 'a product is listed with the shop that sells it',
        'resources/views/admin-views/product/partials/offcanvas/_filter-offcanvas.blade.php' => 'products are filtered by the shop that sells them',
        'resources/views/admin-views/refund/details.blade.php' => 'a refund is shown with the shop its order was placed in',
        'resources/views/admin-views/sales-channels/partials/_account-fields.blade.php' => 'the field that chooses the shop an account sells for',
        'resources/views/admin-views/shipping-method/partials/_new.blade.php' => 'the field that chooses the added shop of a new method',
        'resources/views/admin-views/shipping-method/partials/_ways.blade.php' => 'the shop each method of the list is offered by, and the order the shops stand in',
        'resources/views/admin-views/shipping-method/update-view.blade.php' => 'a cost is shown in the money of the shop that offers the method',
        'resources/views/admin-views/support-ticket/partials/_open.blade.php' => 'a ticket and the last orders beside it are shown with the shop they were written and placed in',
        'resources/views/admin-views/theme/partials/_storefront-field.blade.php' => 'the field that chooses the shop of a theme',
        'resources/views/file-exports/product-list.blade.php' => 'says which shop each exported product is sold in',
        'resources/views/file-exports/wallet-bonus-report.blade.php' => 'says which shop the top-up of each exported bonus was made in',
        'resources/views/partials/till/_bill.blade.php' => 'the wallet is offered under the settings of the shop whose goods are on the counter',
        'resources/views/partials/till/_found.blade.php' => 'a code that two shops use is told apart by the shop its product is sold in',
        'resources/views/partials/till/_ledge.blade.php' => 'a product on the shelf wears the flag of the shop it is sold in',
        'resources/views/system-partials/_ad-events.blade.php' => 'an advertising account belongs to a shop',
        'resources/views/vendor-views/product/making/_sizes-and-colours.blade.php' => 'an option value is offered in a shop\'s catalogue',
        'app/Http/Controllers/Admin/Accounting/BankLineController.php' => 'the row names the shop it belongs to',
        'app/Http/Controllers/Admin/Fulfillment/WhoShips/AccountController.php' => 'the order, the parcel and the basket are of one shop',
        'app/Http/Controllers/Admin/Fulfillment/WhoShips/CompaniesController.php' => 'the order, the parcel and the basket are of one shop',
        'app/Http/Controllers/Admin/Odoo/ConnectionController.php' => 'a stream carries the money of one shop',
        'app/Http/Controllers/Admin/Odoo/Documents/DocumentChoiceController.php' => 'the paper is written for the shop of the record',
        'app/Http/Controllers/Admin/Wholesale/WholesaleRequestController.php' => 'a group of buyers and its prices are of one shop',
        'app/Http/Controllers/RestAPI/v3/seller/WholesalePriceController.php' => 'a group of buyers and its prices are of one shop',
        'app/Http/Requests/Admin/Odoo/Purchases/AgreementRequest.php' => 'a stream carries the money of one shop',
        'app/Http/Requests/Admin/Settlements/SourceRequest.php' => 'the row names the shop it belongs to',
        'app/Http/Requests/Admin/Wholesale/WholesaleGroupRequest.php' => 'a group of buyers and its prices are of one shop',
        'app/Models/CarrierAccount.php' => 'the row names the shop it belongs to',
        'app/Models/ChannelBankAccount.php' => 'the row names the shop it belongs to',
        'app/Models/ChannelStatementSource.php' => 'the row names the shop it belongs to',
        'app/Models/Odoo/OdooScopeRow.php' => 'a stream carries the money of one shop',
        'app/Models/Odoo/TradePriceRule.php' => 'a stream carries the money of one shop',
        'app/Models/ProductCard.php' => 'the row names the shop it belongs to',
        'app/Models/Scopes/StaffCountryStatementScope.php' => 'the row names the shop it belongs to',
        'app/Models/WholesaleGroup.php' => 'a group of buyers and its prices are of one shop',
        'app/Models/WholesaleRequest.php' => 'a group of buyers and its prices are of one shop',
        'app/Repositories/AddFundBonusCategoriesRepository.php' => 'the row names the shop it belongs to',
        'app/Repositories/BuyingRepository.php' => 'the row names the shop it belongs to',
        'app/Repositories/WholesaleRepository.php' => 'a group of buyers and its prices are of one shop',
        'app/Services/Coupon/CouponsByTheirDays.php' => 'the row names the shop it belongs to',
        'app/Services/DirectSupply/DirectOrders.php' => 'the sale a supplier sends is of one shop',
        'app/Services/DirectSupply/SupplyAgreements.php' => 'the sale a supplier sends is of one shop',
        'app/Services/DirectSupply/Support/WhoseSale.php' => 'the sale a supplier sends is of one shop',
        'app/Services/Fulfillment/Centre/HistoryOfAnAccount.php' => 'the order, the parcel and the basket are of one shop',
        'app/Services/Fulfillment/Centre/MarketOfAnAccount.php' => 'the order, the parcel and the basket are of one shop',
        'app/Services/Fulfillment/Decision/Accounts/CarrierAccountBook.php' => 'the order, the parcel and the basket are of one shop',
        'app/Services/Fulfillment/Decision/Parcels/GoodsLine.php' => 'the order, the parcel and the basket are of one shop',
        'app/Services/Fulfillment/OwnGoods/ParcelsOfOwnGoods.php' => 'the order, the parcel and the basket are of one shop',
        'app/Services/Fulfillment/Providers/Oto/OtoCheckout.php' => 'the order, the parcel and the basket are of one shop',
        'app/Services/Fulfillment/Report/ReportByCompany.php' => 'the order, the parcel and the basket are of one shop',
        'app/Services/Fulfillment/Support/ProviderConfig.php' => 'the order, the parcel and the basket are of one shop',
        'app/Services/Geography/Matching/PlacesCentre.php' => 'the shop is offered with its name',
        'app/Services/Markets/CustomerEmailRule.php' => 'the currency, the day and the post of a shop are its own',
        'app/Services/Markets/DayOfTheMarket.php' => 'the currency, the day and the post of a shop are its own',
        'app/Services/Markets/NewMarketAmounts.php' => 'the currency, the day and the post of a shop are its own',
        'app/Services/Markets/UnitsOfTheCurrency.php' => 'the currency, the day and the post of a shop are its own',
        'app/Services/Odoo/Channels/Bank/BankBook.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Channels/Odoo/DocumentsOfASettlement.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Channels/Odoo/SettlementRowsToMatch.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Channels/Odoo/StatementTies.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Channels/Statements/SourcesOfStatements.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Channels/Statements/StatementBook.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Documents/DayOfAMarket.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/Desk/CopyOfAnInvoice.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/Entries/EntriesOfTheShop.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/Invoicing/PaidOrderReader.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/Matching/OrdersToMatch.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/Payments/TellsTopUps.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/Odoo/Documents/Recording/AsksAgain.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/Recording/RecordsDues.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/Recording/RecordsMoney.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/State/DocumentBook.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Documents/Tills/TicketsOfADay.php' => 'the paper is written for the shop of the record',
        'app/Services/Odoo/Engine/Centre.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Engine/Outbox.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Engine/ScopeSettings.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Engine/TellingRun.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Engine/ToldAlready.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Matching/ItemBook.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Matching/MatchingScopes.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Matching/ProfitBridge.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Purchases/TaxesOfABill.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/StockAndOrders/Orders/SalesOfTheShop.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/StockAndOrders/Panel/ShelfPages.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Taxes/Sources/OrderTaxes.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Taxes/TaxWords.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Taxes/Who/TaxShops.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Trade/Catalogue/BringsInProducts.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Trade/Catalogue/FindsOurProduct.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Trade/Catalogue/HearsVariants.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Trade/Catalogue/TellsCatalogue.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Trade/Prices/HearsPriceRules.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Trade/RecordsTradeEvents.php' => 'a stream carries the money of one shop',
        'app/Services/Odoo/Trade/TradeSweep.php' => 'a stream carries the money of one shop',
        'app/Services/Payments/Doors/Shown/PageOfAPayment.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/Payments/Engine/Routing/OldWay.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/Payments/Engine/Sellers/WhoSells.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/Payments/Panel/BasketOfAPreview.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/Payments/Panel/MarketsOfTheShop.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/Payments/Settlements/DifferencesFound.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/Payments/Settlements/Panel/ChoicesOfSettlements.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/Payments/Settlements/Panel/SettlementsInSight.php' => 'a payment, its rule and its account at a provider are those of one shop',
        'app/Services/ProductCards/CardsOfASeller.php' => 'a card and its offers are of one shop',
        'app/Services/ProductCards/EqualBarcodes.php' => 'a card and its offers are of one shop',
        'app/Services/ProductCards/JoiningOfOffers.php' => 'a card and its offers are of one shop',
        'app/Services/ProductCards/PlacesOfOffers.php' => 'a card and its offers are of one shop',
        'app/Services/Wholesale/WholesaleDoor.php' => 'a group of buyers and its prices are of one shop',
        'app/Services/Wholesale/WholesaleGroups.php' => 'a group of buyers and its prices are of one shop',
        'app/Services/Wholesale/WholesaleOfASeller.php' => 'a group of buyers and its prices are of one shop',
        'app/Services/Wholesale/WholesalePriceList.php' => 'a group of buyers and its prices are of one shop',
        'app/Services/Wholesale/WholesalePrices.php' => 'a group of buyers and its prices are of one shop',
        'app/Services/Wholesale/WholesaleSheet.php' => 'a group of buyers and its prices are of one shop',
        'resources/views/admin-views/fulfillment/who-ships/account.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/fulfillment/who-ships/index.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/odoo/channels/bank.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/odoo/channels/index.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/odoo/engine/centre.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/odoo/engine/connection.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/odoo/purchases/agreements.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/product-cards/partials/_card.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/product-cards/partials/_product.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/product/partials/file/_odoo.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/wholesale/_group-form.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/wholesale/group.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/wholesale/index.blade.php' => 'the row names the shop it belongs to',
        'resources/views/admin-views/wholesale/requests.blade.php' => 'the row names the shop it belongs to',
        'resources/views/partials/wholesale/_prices.blade.php' => 'the row names the shop it belongs to',
        'resources/views/vendor-views/wholesale/index.blade.php' => 'the row names the shop it belongs to',
        'app/Services/Odoo/Channels/Bank/TransfersOfCarriers.php' => 'the bank account and the transfer are of one shop',
        'app/Services/Refund/MoneyGivenAnotherWay.php' => 'the audit line of a corrected refund names the shop the order was placed in',
        'app/Services/Fulfillment/Centre/PageOfWhatWasBookedThere.php' => 'an order of another shop than the one of the account is not found',
    ];

    /** @var array<string, array<string, list<array{line: int, method: string, what: string}>>>|null read once for the class: it is every file that names a storefront */
    private static ?array $readings = null;

    public function test_every_reader_is_listed_with_the_one_it_means(): void
    {
        $unlisted = [];

        foreach (self::readings() as $path => $asked) {
            foreach ($this->meaningsMissingFor(path: $path, asked: $asked) as $meaning) {
                $unlisted[] = "{$path} reads the {$meaning} (" . self::spelled(readings: $asked[$meaning]) . ')';
            }
        }

        $this->assertSame(
            [],
            $unlisted,
            'These readers of the storefront key are not in the list of what they read. The storefront is the shop, the country is where it stands: decide'
            . " which one each means, ask for that one, and list the file with the reason:\n" . implode("\n", $unlisted),
        );
    }

    public function test_every_entry_still_answers_for_a_reader(): void
    {
        $stale = [];

        foreach ([StorefrontKeyReaderScanner::COUNTRY => self::COUNTRY, StorefrontKeyReaderScanner::STOREFRONT => self::STOREFRONT] as $meaning => $listed) {
            foreach ($listed as $path => $why) {
                $asked = self::readings()[$path] ?? [];
                if (!isset($asked[$meaning]) && !isset($asked[StorefrontKeyReaderScanner::STORED])) {
                    $stale[] = "{$path} is listed for the {$meaning} (\"{$why}\") and does not read it";
                }
                if (trim($why) === '') {
                    $stale[] = "{$path} is listed without a reason";
                }
            }
        }

        $this->assertSame([], $stale, implode("\n", $stale));
    }

    public function test_every_reading_of_the_stored_key_is_counted_with_the_one_it_is_taken_for(): void
    {
        $differs = [];
        $counted = require base_path(self::STORED_READINGS);

        foreach (array_keys($counted + self::storedReadings()) as $path) {
            $read = self::storedReadings()[$path] ?? [];
            $expected = [];
            foreach ($counted[$path] ?? [] as $byMethod) {
                foreach ($byMethod as $method => $times) {
                    $expected[$method] = ($expected[$method] ?? 0) + $times;
                }
            }

            foreach (array_keys($read + $expected) as $method) {
                $found = $read[$method] ?? [];
                if (count($found) !== ($expected[$method] ?? 0)) {
                    $differs[] = sprintf('%s, %s: counted %d, read %d (%s)', $path, $method, $expected[$method] ?? 0, count($found), self::spelled(readings: $found));
                }
            }
        }

        $this->assertSame(
            [],
            $differs,
            'The stored key is read where ' . self::STORED_READINGS . ' does not count it, or no longer where it does. For each reading decide whether it is taken for the'
            . " shop or for the country it stands in -- a country is asked of StorefrontCountry::of() -- and write the figure under that word:\n" . implode("\n", $differs),
        );
    }

    /** A reading taken for the country in a file listed for the shop alone would say two things about one file. */
    public function test_a_stored_reading_is_taken_for_what_its_file_is_listed_for(): void
    {
        $contradicts = [];
        $lists = [StorefrontKeyReaderScanner::COUNTRY => self::COUNTRY, StorefrontKeyReaderScanner::STOREFRONT => self::STOREFRONT];

        foreach (require base_path(self::STORED_READINGS) as $path => $byMeaning) {
            foreach (array_keys($byMeaning) as $meaning) {
                if (!isset($lists[$meaning][$path])) {
                    $contradicts[] = "{$path} counts a reading for the {$meaning} and is not listed for it";
                }
            }
        }

        $this->assertSame([], $contradicts, implode("\n", $contradicts));
    }

    /** @return array<string, array{0: string, 1: list<string>}> code => what it asks for */
    public static function code(): array
    {
        $country = StorefrontKeyReaderScanner::COUNTRY;
        $storefront = StorefrontKeyReaderScanner::STOREFRONT;
        $stored = StorefrontKeyReaderScanner::STORED;
        $context = '\\App\\Services\\Storefront\\StorefrontContext';
        $resolver = '\\App\\Services\\Storefront\\StorefrontResolver';
        $imported = '<?php namespace App\Services\Any; use App\Services\Storefront\{StorefrontCatalog as Catalogue, StorefrontContext, StorefrontCountry, StorefrontCurrency, StorefrontResolver}; ';

        return [
            'the context, asked for the country' => ["<?php return {$context}::current()->country;", [$country]],
            'the context, asked for the shop' => ["<?php return {$context}::current()->storefront;", [$storefront]],
            'the catalogue under another name' => [$imported . 'return [Catalogue::country(), Catalogue::storefront()];', [$country, $storefront]],
            'the container' => [$imported . 'return app(StorefrontContext::class)->country;', [$country]],
            'the container by its own method' => [$imported . 'return app()->make(StorefrontContext::class)?->country;', [$country]],
            'a parameter' => [$imported . 'function f(?StorefrontContext $served) { return $served?->country; }', [$country]],
            'a promoted property' => [$imported . 'class A { public function __construct(private StorefrontContext $served) {} public function f() { return $this->served->country; } }', [$country]],
            'a variable at the end of a chain' => [
                $imported . '$a = StorefrontResolver::fromConfig(); $b = $a->contextForRequest($request); $c = $missing ?? $b; return $c->country;',
                [$country],
            ],
            'a method of the class' => [$imported . 'class A { private function served(): ?StorefrontContext { return null; } public function f() { return $this->served()?->country; } }', [$country]],
            'the lists of the resolver' => ["<?php return [{$resolver}::fromConfig()->configuredCountries(), {$resolver}::fromConfig()->countriesServed()];", [$country, $storefront]],
            'the money in force' => [$imported . 'class A { public function __construct(private StorefrontCurrency $money) {} public function f() { return $this->money->countryInForce(); } }', [$country]],
            'the rule itself' => [$imported . 'return StorefrontCountry::of($order->storefront_country);', [$country, $stored]],
            'a column in a query' => ["<?php return DB::table('orders')->where('orders.storefront_country', 'KW');", [$stored]],
            'a column under the name another class gives it' => ['<?php return $row[\App\Services\Storefront\StorefrontMarketRows::COLUMN];', [$stored]],
            'a column under the name its own class gives it' => ['<?php namespace App\Services\Storefront; class StorefrontMarketRows { public function f($row) { return $row[self::COLUMN]; } }', [$stored]],
            'an entry of the configuration' => ['<?php return config("gcc.storefronts.countries.{$code}.currency");', [$stored]],
            'the country of an address, of a customer and of a company' => [
                $imported . 'function f(Address $address, StorefrontContext $served) { return [$address->country, $this->customer->country, $served->currency]; }',
                [],
            ],
            'the default storefront, which is its country\'s own shop' => ["<?php return {$resolver}::fromConfig()->defaultCountry();", []],
        ];
    }

    /** @param list<string> $meanings */
    #[DataProvider('code')]
    public function test_a_reader_is_recognised_by_what_it_asks_however_it_gets_there(string $code, array $meanings): void
    {
        $this->assertEqualsCanonicalizing($meanings, array_keys(StorefrontKeyReaderScanner::readingsIn(code: $code)));
    }

    public function test_each_reading_is_placed_in_its_method(): void
    {
        $code = '<?php class A { private const COLUMN = "storefront_country"; public function f($order) { return $order->storefront_country; }'
            . ' public function g($order) { return array_map(fn ($line) => $line->storefront_country ?? $order->storefront_country, []); } }';

        $this->assertSame(
            [StorefrontKeyReaderScanner::OUTSIDE, 'f', 'g', 'g'],
            array_column(StorefrontKeyReaderScanner::readingsIn(code: $code)[StorefrontKeyReaderScanner::STORED], 'method'),
        );
    }

    public function test_a_view_is_read_as_the_code_it_is_compiled_to(): void
    {
        $view = "{{-- the storefront_country of nothing --}}\n@use('App\Services\Storefront\StorefrontContext')\n<p>{{ app(StorefrontContext::class)->country }}</p>\n";

        $this->assertSame([StorefrontKeyReaderScanner::COUNTRY], array_keys(StorefrontKeyReaderScanner::readingsIn(code: $view, isAView: true)));
    }

    /** What lets the census leave `defaultCountry()` out: its answer is the key of a shop and the code of its country at once, whatever is configured. */
    public function test_the_default_storefront_is_never_a_second_shop(): void
    {
        $shops = [
            'SA' => ['path' => 'sa', 'currency' => 'SAR', 'active' => true],
            'XA' => ['path' => 'sa-outlet', 'currency' => 'SAR', 'active' => true, 'country' => 'SA'],
        ];
        $this->assertSame('SA', (new StorefrontResolver(enabled: true, defaultCountry: 'SA', countries: $shops))->defaultCountry());

        $this->expectException(InvalidArgumentException::class);
        new StorefrontResolver(enabled: true, defaultCountry: 'XA', countries: $shops);
    }

    /** @return array<string, array<string, list<array{line: int, method: string, what: string}>>> */
    private static function readings(): array
    {
        return self::$readings ??= StorefrontKeyReaderScanner::readings();
    }

    /** @return array<string, array<string, list<array{line: int, method: string, what: string}>>> file => method => its readings of the stored key */
    private static function storedReadings(): array
    {
        return array_filter(array_map(
            static fn (array $asked): array => collect($asked[StorefrontKeyReaderScanner::STORED] ?? [])->groupBy('method')->toArray(),
            self::readings(),
        ));
    }

    /** @param list<array{line: int, method: string, what: string}> $readings */
    private static function spelled(array $readings): string
    {
        return implode(' | ', array_map(static fn (array $reading): string => "{$reading['line']}: {$reading['what']}", $readings));
    }

    /**
     * The lists this file should be on and is not. What it reads under a name of its own decides which list; the stored key has none, so either list
     * answers for it.
     *
     * @param array<string, list<array{line: int, method: string, what: string}>> $asked
     * @return list<string>
     */
    private function meaningsMissingFor(string $path, array $asked): array
    {
        $listed = [StorefrontKeyReaderScanner::COUNTRY => isset(self::COUNTRY[$path]), StorefrontKeyReaderScanner::STOREFRONT => isset(self::STOREFRONT[$path])];
        $missing = array_filter(array_keys($listed), static fn (string $meaning): bool => isset($asked[$meaning]) && !$listed[$meaning]);

        return isset($asked[StorefrontKeyReaderScanner::STORED]) && !in_array(true, $listed, true)
            ? [...$missing, StorefrontKeyReaderScanner::STORED]
            : array_values($missing);
    }
}
