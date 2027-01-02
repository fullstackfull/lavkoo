<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use Generator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The company a row names is always the company of the country the row belongs to (GCC-14, g:255; decision 37).
 *
 * The country scope of an employee IS their company scope, and that stands on two facts. The first is a key: one country holds one company
 * (`legal_entities.country` is unique), which `ACountryScopeIsACompanyScopeTest` pins and which sends g:255 back to MISSING the day it goes.
 * The second is this one: **no code writes a row whose company is another country's.** A sale made by one company under the storefront of
 * another would be a row that the country scope shows to the employees of the wrong company, and no key of the database can refuse it.
 *
 * So every place that writes the company of a row is listed here with the code its company comes from: the register, asked by country, or the
 * record of a row that got its own company that way. A new writer turns this red until somebody has read where its company comes from. What a
 * person or a console types is not a source; a form that offers the company hands the number to a service that compares it with the register.
 *
 * A pattern can only know the spellings somebody thought of. So the writers it finds are one half, and the other half is a list of files: every
 * file that names the column in its code, by its name or by a constant that holds it, is a writer above or is read here and said to write none.
 * In those files, too, the column is never named in a way that writes it without an expression to read.
 */
class ACompanyIsWrittenFromItsCountryTest extends TestCase
{
    private const DIRECTORIES = ['app', 'Modules', 'routes'];

    /** The columns that hold the id of a selling company. */
    private const COLUMNS = ['legal_entity_id', 'payment_legal_entity_id'];

    /** The figures of the platform app name a company in their answers; a file there that writes nothing cannot write one. */
    private const ANSWERS_ONLY = 'app/Services/PlatformAdmin/';

    private const CHECKS_A_CHANNEL_ACCOUNT = 'app/Services/SalesChannels/Support/ChannelAccountEntity.php';

    private const LEDGER = 'app/Services/Marketplace/VendorLedger.php';

    /**
     * File, then the expression the company is set from, then the code it comes from: where it reads the register or the row it follows.
     * The code is looked for in the same file, or in the file that is named beside it.
     *
     * @var array<string, array<string, string|array{0: string, 1: string}>>
     */
    private const SOURCES = [
        // The register itself: the company of a country, for a new product and for the copy an order freezes.
        'app/Services/Storefront/LegalEntityRegistry.php' => ['(int) $entity->id' => '$entity = $this->forCountry($country);'],
        // An order: the storefront its lines were sold in, which `OrderStorefrontSnapshot` reads from the saved lines.
        'app/Services/Storefront/OrderLegalEntitySnapshot.php' => ['$entity->id' => '$this->registry->forCountry($country)'],
        'app/Services/Storefront/CompanyNumberSeries.php' => ['$this->entityIdOf($order)' => "data_get(\$order, 'legal_entity_id')"],
        // The wallet and the points: the market of the payment, or the storefront the request is served from.
        'app/Services/Storefront/LedgerAttribution.php' => [
            '$this->legalEntities->forCountry($country)?->id' => '$this->legalEntities->forCountry($country)',
            '$this->legalEntities->forCountry($storefront)?->id' => '$this->legalEntities->forCountry($storefront)',
        ],
        'app/Services/Storefront/StorefrontLegalAcceptanceRecorder.php' => ['(int) $entity->id' => '$this->companies->forCountry($storefrontCountry)'],
        // A refund: the company the payment was taken with, which is the one its account stands for.
        'app/Services/Storefront/RefundOrderMoney.php' => ['$wantsEntity ? $stamp->companyId : null' => '$this->paymentAccount->of(order: $order)'],
        'app/Services/AuditLogger.php' => ['$this->companyOf($market)' => '->forCountry($market)'],
        'app/Services/Marketing/MarketingConsentRecorder.php' => [
            '$legalEntityId ?? MarketingConsentScope::sellingCompanyId(country: $storefront ?? $market)' => [
                'app/Services/Marketing/MarketingConsentScope.php', '->forCountry($country)',
            ],
            '$legalEntityId' => '?int $legalEntityId = null',
            '$legalEntityId ?? $grant?->legal_entity_id' => '$grant = ',
        ],
        // A connection to a marketplace: the registered company of the market it sells in, and a number that names another one is refused.
        'app/Services/SalesChannels/ChannelAccountService.php' => [
            '$chosenByTheCaller ? $this->entity->chosenFor($account, $entityId) : $this->entity->keptFor($account, $entityId)' => [
                self::CHECKS_A_CHANNEL_ACCOUNT, '$this->registry->forCountry($country)',
            ],
        ],
        // An order that came from a marketplace: the company registered for the market of the connection it came through.
        'app/Services/SalesChannels/Dispatch/ChannelOrderMarket.php' => ['$this->companies->forCountry($market)?->id' => '$this->companies->forCountry($market)'],
        'app/Http/Controllers/Admin/SalesChannels/Support/AccountForm.php' => [
            "\$validated['legal_entity_id']" => [self::CHECKS_A_CHANNEL_ACCOUNT, '(int) $chosen !== (int) $registered->id'],
        ],
        // The books: a company is chosen for a connection and its country is written from it in the same statement; a posting follows its account.
        // A mapping and a reconciliation are filed under the company of the connection they were made with, or under none.
        'app/Services/Accounting/Odoo/OdooConnections.php' => [
            '(int) $entity->id' => "'storefront_country' => (string) \$entity->country",
            '$to ?? OdooSchema::NO_COMPANY' => '$named = $connection?->legal_entity_id',
        ],
        'app/Services/Accounting/Odoo/OdooSchema.php' => [
            '$legalEntityId ?? self::NO_COMPANY' => ['app/Services/Accounting/Odoo/OdooThreeWayReconciliation.php', '$legalEntityId = $connection->legal_entity_id;'],
        ],
        'app/Services/Accounting/Odoo/OdooOutbox.php' => ['(int) $entity->id' => '$this->attribution->ofCostEntry($entry)'],
        'app/Services/PlatformAdmin/PlatformStockReviews.php' => [
            '$company' => '(int) $product->{self::PRODUCT_COMPANY}',
            '$row->legal_entity_id === null ? null : (int) $row->legal_entity_id' => 'private function shaped(object $row): array',
        ],
        // The seller's money and the platform's: the stamp of the order it came from, and after that the entry it corrects or pays out.
        'app/Utils/OrderManager.php' => ['$legalEntityId' => 'OrderLegalEntitySnapshot::class)->companyOf(orderId: $orderId)'],
        self::LEDGER => [
            '$legalEntityId' => '?int $legalEntityId = null',
            '$company === null ? null : (int) $company' => '$company = $entry->getAttribute(LedgerChain::ENTITY_COLUMN);',
        ],
        'app/Services/Marketplace/LedgerChain.php' => ['$this->legalEntityId' => '?int $legalEntityId = null', '$legalEntityId' => '?int $legalEntityId = null'],
        'app/Services/Marketplace/PlatformWalletChain.php' => [
            '$this->legalEntityId' => 'public readonly ?int $legalEntityId',
            'self::columnOf(row: $order, column: self::ENTITY_COLUMN)' => 'public static function ofTheOrder(',
            '$legalEntityId === null ? null : (int) $legalEntityId' => 'int|string|null $legalEntityId',
        ],
        'app/Services/Marketplace/RefundReversalService.php' => ['$company' => '$this->companyOfTheEarning(earning: $earning)'],
        // The correction of an edited sale stands in the books of the sale it corrects.
        'app/Services/Marketplace/TheLedgerFollowsAnEdit.php' => [
            '$this->ledger->companyOfEntry($sale->id)' => [self::LEDGER, '->value(LedgerChain::ENTITY_COLUMN)'],
        ],
        // What a refund takes back of the platform's part of a discount stands in the books of the sale that paid it.
        'app/Services/DiscountShares/DiscountSharesOfARefund.php' => [
            '$this->ledger->companyOfEntry(entryId: $first->id)' => [self::LEDGER, '->value(LedgerChain::ENTITY_COLUMN)'],
        ],
        'app/Services/Marketplace/PayoutService.php' => [
            '$chain === null ? $this->ledger->companyOfSeller(sellerId: $sellerId, sellerIs: $sellerIs) : $chain->company()' => [self::LEDGER, '->pluck(LedgerChain::ENTITY_COLUMN)'],
            '$this->ledger->companyOfEntry(entryId: $reserve?->id)' => [self::LEDGER, '->value(LedgerChain::ENTITY_COLUMN)'],
            '$this->ledger->companyOfEntry(entryId: $locked->reserve_entry_id)' => [self::LEDGER, '->value(LedgerChain::ENTITY_COLUMN)'],
        ],
        'app/Services/Marketplace/SettlementEngine.php' => [
            '$this->companyOf(entry: $entries->first())' => '$entry->getAttribute(LedgerChain::ENTITY_COLUMN)',
            '$this->companyOf(entry: $ofOneSettlement->first())' => '$entry->getAttribute(LedgerChain::ENTITY_COLUMN)',
        ],
        'app/Http/Controllers/Admin/Vendor/VendorController.php' => ['$company' => '$ledger->companyOfSeller('],
        // The invoice of a settlement: the company the settlement names, or the only one there is. Its country goes with it in the same array.
        'app/Services/Marketplace/CommissionInvoices.php' => ['$company->id' => '$this->companies->byId($settlement->legal_entity_id)'],
        // What a person earns by an order: the stamp of the order. The books follow the line, an amount written by hand names no company, and a
        // statement can only be drawn of a company these books already hold an entry of.
        'app/Services/Profiles/Commission/CommissionLines.php' => [
            "\$order['company']" => ['app/Services/Profiles/Commission/CommissionBase.php', '$this->companies->companyOf(orderId: $orderId)'],
        ],
        'app/Services/Profiles/Commission/CommissionLedger.php' => [
            '$companyId' => ['app/Services/Profiles/Commission/CommissionLines.php', 'companyId: $line->legal_entity_id'],
        ],
        'app/Services/Profiles/Commission/CommissionStatements.php' => ['$companyId' => '$last = $this->ledger->last($profile->id, $companyId, $currency);'],
        // Written nowhere: the pair is what the entries of one person, company and currency are found with.
        'app/Models/Profile/ProfileLedgerEntry.php' => ['$companyId' => 'function scopeOfTheChain('],
        // A payment account: the company registered for its country, whoever writes it. One that only switches an account off leaves it as it is filed.
        'app/Services/Payments/GatewayAccountWriter.php' => ['$filedUnder' => '$own = $this->companies->forCountry($country)?->id;'],
        'app/Models/Odoo/OdooScopeRow.php' => [
            '$this->legal_entity_id' => 'legalEntityId: $this->legal_entity_id,',
        ],
        'app/Services/Payments/Engine/Move/MovesAGateway.php' => [
            '$plan->owner ?: null' => '$plan = static fn (string $from, mixed ...$more): MovePlan => new MovePlan(...[\'gateway\' => $gateway, \'market\' => $mar',
        ],
        'app/Services/Payments/Engine/Accounts/MerchantAccounts.php' => [
            '$companyId ?: null' => '?int $companyId',
        ],
        'app/Services/Fulfillment/Decision/Trying/SamplesOfParcels.php' => [
            'self::NO_COMPANY' => '\'seller\' => [\'market\' => $home, \'legal_entity_id\' => self::NO_COMPANY, \'branch\' => \'-\', \'channel\' => \'web\', \'seller_id\' => 0, \'supplier\' => \'-\', \'infl',
        ],
        'app/Services/Fulfillment/Decision/Trying/DraftOfAnOrder.php' => [
            '$number($seller, \'legal_entity_id\')' => '$number = static fn (array $of, string $key): ?int => is_numeric($of[$key] ?? null) ? (int) $of[$key] : null',
        ],
        'app/Services/Fulfillment/Decision/Parcels/ParcelsOfGoods.php' => [
            '$companies->count() === 1 ? $companies->first() : null' => '$companies = $lines->map->legalEntityId()->unique()',
        ],
        'app/Services/Accounting/Odoo/OdooDraftBuilder.php' => [
            '$legalEntityId' => '$legalEntityId = null): OdooDraftResult',
        ],
        'app/Services/Odoo/Documents/Tills/TillDays.php' => [
            '$scope->legalEntityId' => 'OdooScope $scope',
        ],
        'app/Services/Odoo/Documents/Tills/RecordsTillDays.php' => [
            '$closed->company' => 'as $closed',
        ],
        'app/Services/Odoo/Documents/Tills/TellsTillDays.php' => [
            '$event->legalEntityId' => 'ShopEvent $event',
        ],
        'app/Services/Odoo/Documents/Invoicing/TellsInvoices.php' => [
            '$event->legalEntityId' => 'ShopEvent $event',
        ],
        'app/Services/Odoo/Documents/Invoicing/PaidOrderReader.php' => [
            '$order->legal_entity_id === null ? null : (int) $order->legal_entity_id' => '$order = DB::table(\'orders\')->where(\'id\', $orderId)->first()',
        ],
        'app/Services/Odoo/Documents/Corrections/TellsCreditNotes.php' => [
            '$event->legalEntityId' => 'ShopEvent $event',
        ],
        'app/Services/Odoo/Documents/State/DocumentBook.php' => [
            '$scope->legalEntityId' => 'OdooScope $scope',
        ],
        'app/Services/Odoo/Documents/Dues/DuesOfTheShop.php' => [
            '$legalEntityId' => '$legalEntityId = $paper->legal_entity_id === null ? null : (int) $paper->legal_entity_id',
            '$entry->legal_entity_id' => '$entry = VendorLedgerEntry::query()->whereKey($entryId)->where([\'entry_type\' => VendorLedgerEntry::TYPE_PAYOUT, \'status',
        ],
        'app/Services/Odoo/Documents/Dues/TellsDues.php' => [
            '$event->legalEntityId' => 'ShopEvent $event',
            '$due->legalEntityId' => '$due = $this->dues->due(of: $event->of)',
        ],
        'app/Services/Odoo/Documents/Dues/TellsPayouts.php' => [
            '$whose[1]' => '$whose = $this->dues->partnerAndCompany(of: $of)',
        ],
        'app/Services/Odoo/Documents/Recording/RecordsMoney.php' => [
            '$this->companies->companyOf(orderId: $order->id)' => '$this->companies->companyOf(orderId: $order->id)',
        ],
        'app/Services/Odoo/Documents/Recording/AsksAgain.php' => [
            '$document->legal_entity_id' => 'OdooDocument $document',
        ],
        'app/Services/Odoo/Documents/Recording/RecordsDues.php' => [
            '$paper->legal_entity_id' => 'object $paper',
            '$settlement->legal_entity_id' => 'object $settlement',
            '$statement->legal_entity_id' => 'object $statement',
            '$entry->legal_entity_id' => 'object $entry',
            '$topUp->legal_entity_id' => 'object $topUp',
            '$company' => '$company = ((int) $legalEntityId) ?: null',
        ],
        'app/Services/Odoo/Documents/Entries/RecordsEntries.php' => [
            '$entry->legalEntityId' => '$entry = $this->entries->of(of: $of = new LocalRef(type: $type, id: (string) $row->id))',
        ],
        'app/Services/Odoo/Documents/Entries/EntriesOfTheShop.php' => [
            '((int) ($row->legal_entity_id ?? 0)) ?: null' => '$row = DB::table(\'delivery_man_transactions\')->join(\'delivery_men\', \'delivery_men.id\', \'=\', \'delivery_man_transaction',
        ],
        'app/Services/Odoo/Expenses/ExpenseTaxes.php' => [
            '$scope->legalEntityId' => 'OdooScope $scope',
            '(int) $scope->legalEntityId' => 'OdooScope $scope',
        ],
        'app/Services/Odoo/StockAndOrders/Fulfilment/DeliveriesFromOdoo.php' => [
            '$sale->legalEntityId' => '$sale = $this->sales->read($of)',
        ],
        'app/Services/Odoo/StockAndOrders/Orders/SalesOfTheShop.php' => [
            '$this->companies->companyOf(orderId: $orderId)' => '$this->companies->companyOf(orderId: $orderId)',
            '$mapping->account?->legal_entity_id === null ? null : (int) $mapping->account->legal_entity_id' => '$mapping = ExternalOrderMapping::query()->with([\'lines\', \'account\'])->find($mappingId)',
        ],
        'app/Services/Odoo/StockAndOrders/Orders/RecordsSales.php' => [
            '$sale->legalEntityId' => '$sale = $this->sales->read($nameOf())',
        ],
        'app/Services/Odoo/StockAndOrders/Matching/OrdersToMatch.php' => [
            '$sale->legalEntityId' => '$sale = $this->sales->read($local)',
        ],
        'app/Services/Odoo/StockAndOrders/Returns/RecordsReturns.php' => [
            '$sale->legalEntityId' => '$sale = $this->sales->read($of)',
        ],
        'app/Services/Odoo/Channels/Statements/SourcesOfStatements.php' => [
            '$company' => '$company = $this->holderOf(id: $told[\'legal_entity_id\'] ?? null, kind: $template->kind) ?? $account?->legal_entity_id ??',
        ],
        'app/Services/Odoo/Channels/Statements/StatementBook.php' => [
            '$locked->source->legal_entity_id' => '$locked = ChannelStatementSource::query()->whereKey($source->id)->lockForUpdate()->firstOrFail()',
        ],
        'app/Services/Odoo/Channels/Bank/BankBook.php' => [
            '$country === \'\' ? null : $this->companies->forCountry($country)?->id' => '$country = (string) ($told[\'storefront_country\'] ?? \'\')',
        ],
        'app/Services/Odoo/Taxes/TaxDecider.php' => [
            '$question->legalEntityId' => 'TaxQuestion $question',
        ],
        'app/Services/Odoo/Taxes/SendingRehearsal.php' => [
            '$entity->id' => 'LegalEntity $entity',
        ],
        'app/Services/Odoo/Taxes/Sources/ChannelOrderTaxes.php' => [
            '(int) $entityId' => '$entityId = SalesChannelAccount::query()->whereKey($sale->account_id)->value(\'legal_entity_id\')',
        ],
        'app/Services/Odoo/Taxes/Sources/RefundTaxes.php' => [
            '$entityId' => '$entityId = (int) $order->legal_entity_id',
        ],
        'app/Services/Odoo/Taxes/Sources/OrderTaxes.php' => [
            '$entityId' => '$entityId = (int) $order->legal_entity_id',
            '(int) $order->legal_entity_id' => 'Order $order',
        ],
        'app/Services/Odoo/Taxes/TaxFile.php' => [
            '$entity->id' => 'LegalEntity $entity',
            '$rule->legal_entity_id' => 'OdooTaxRule $rule',
            '$legalEntityId' => 'int $legalEntityId',
        ],
        'app/Services/Odoo/Taxes/Ties/OdooTaxBook.php' => [
            '$rule->legal_entity_id' => '$rule = OdooTaxRule::query()->find($tie->rule_id)',
        ],
        'app/Services/Odoo/Taxes/Ties/KindsWithoutALine.php' => [
            '$rule->legal_entity_id' => 'OdooTaxRule $rule',
        ],
        'app/Services/Odoo/Taxes/Ties/TaxesOfADocument.php' => [
            '$scope->legalEntityId' => 'OdooScope $scope',
        ],
        'app/Services/Odoo/Taxes/TaxDecisionBook.php' => [
            '(int) $question->legalEntityId' => 'TaxQuestion $question',
            '(int) $legalEntityId' => 'int $legalEntityId',
        ],
        'app/Services/Odoo/Taxes/TaxProposals.php' => [
            'OdooTaxRule::REGISTER' => '[\'legal_entity_id\' => OdooTaxRule::REGISTER, \'country\' => $proposal[\'country\'], \'code\' => $proposal[\'code\'], \'version\' => 1],',
        ],
        'app/Services/Odoo/Taxes/TaxDesk.php' => [
            '$legalEntityId' => 'int $legalEntityId',
        ],
        'app/Services/Odoo/Taxes/TaxCorrector.php' => [
            '$legalEntityId' => 'int $legalEntityId',
        ],
        'app/Services/Odoo/Purchases/TaxesOfABill.php' => [
            '(int) $bill->legal_entity_id' => 'SupplierBill $bill',
            '$bill->legal_entity_id' => 'SupplierBill $bill',
        ],
        'app/Services/Odoo/Matching/ItemBook.php' => [
            '$scope->legalEntityId' => 'OdooScope $scope',
        ],
        'app/Services/Odoo/Trade/RecordsTradeEvents.php' => [
            '$scope->legalEntityId' => 'as $scope',
        ],
        'app/Services/Odoo/Engine/ScopeSettings.php' => [
            '$legalEntityId' => '?int $legalEntityId',
        ],
        'app/Services/Odoo/Engine/TellingRun.php' => [
            '$event->legal_entity_id' => '$event = $this->due()->whereKeyNot($seen)->orderBy(\'id\')->first()',
        ],
        'app/Services/Odoo/Engine/Outbox.php' => [
            '$event->legalEntityId' => 'ShopEvent $event',
        ],
        'app/Services/DirectSupply/SupplierAccounts.php' => [
            '$companyId' => '?int $companyId',
        ],
        'app/Services/DirectSupply/SupplyAgreements.php' => [
            'self::ANY_COMPANY' => 'private const NARROWS = [\'provider_code\' => \'\', \'sales_channel\' => \'\', \'account_id\' => 0, \'storefront_country\' => \'\', \'legal_entity_id\' => self::ANY_C',
            '(int) ($data[\'legal_entity_id\'] ?? 0)' => 'array $data',
            '(int) $whose[\'company\']' => '$whose = $this->whose->of(sale: $sale)',
        ],
        'app/Services/DirectSupply/Support/ShopNews.php' => [
            '$company' => '?int $company',
        ],
        'app/Services/DirectSupply/SupplierBills.php' => [
            '((int) ($data[\'legal_entity_id\'] ?? 0)) ?: $corrected?->legal_entity_id' => 'array $data',
            '$order->legal_entity_id' => 'DirectOrder $order',
        ],
        'app/Services/DirectSupply/ClosedBooks.php' => [
            '(int) $companyId' => '?int $companyId',
            '$companyId' => '?int $companyId',
        ],
        'app/Services/DirectSupply/DirectOrders.php' => [
            '$whose[\'company\']' => '$whose = $this->whose->of(sale: $sale)',
        ],
        'app/Http/Controllers/Admin/Accounting/OdooTaxWhoController.php' => [
            '$said[\'books_company\'] ?? null' => '$said = $request->validate([',
        ],
        'app/Http/Controllers/Admin/Accounting/OdooTaxReportController.php' => [
            '$entity->id' => '$entity = TaxFile::isReady() ? $this->companies->toShow($request->input(TaxCompanies::COMPANY)) : null',
        ],
        'app/Http/Controllers/Admin/Accounting/OdooTaxRuleController.php' => [
            '$rule->legal_entity_id' => '$rule = $this->rule($rule)',
        ],
        'app/Http/Controllers/Admin/Accounting/OdooTaxFileController.php' => [
            '$entity->id' => '$entity = TaxFile::isReady() ? $this->companies->toShow($request->input(TaxCompanies::COMPANY)) : null',
        ],
        'app/Http/Controllers/Admin/Odoo/ConnectionController.php' => [
            '[$companies === [] ? \'nullable\' : \'required\', \'integer\', Rule::in($companies)]' => '$companies = array_map(static fn (LegalEntity $entity): int => (int) $entity->id, $this->centre->companies())',
            'isset($asked[\'legal_entity_id\']) ? (int) $asked[\'legal_entity_id\'] : null' => '$asked = $this->asked($request, keyIs: \'required\')',
        ],
        'app/Http/Controllers/Admin/Odoo/StreamController.php' => [
            '(int) $asked[\'legal_entity_id\']' => '$asked = $request->validate([\'is_open\' => [\'required\', \'boolean\'], \'reason\' => [\'required\', \'string\', \'max:190\']])',
        ],
    ];

    private const MODEL = 'the model of a row that names its company: what it is filled with, how it is cast, whose it is';

    private const ANSWER = 'names the company in an answer or a figure of the platform app';

    /** The files that name the column and write it nowhere, each with what it does with it instead. */
    private const READS_ONLY = [
        'app/Services/TestWorld/WhoOwnsEveryRow.php' => 'counts the rows of each company, to show that none changed its owner',
        'app/Services/TestWorld/WorldReconciliation.php' => 'compares the company of an order with the one of its market',
        'app/Services/Storefront/SellingCompanyWriter.php' => 'asks whether the company has sold since the day its invoice numbers would begin',
        'app/Http/Controllers/Admin/Accounting/OdooMappingController.php' => 'files a mapping under the company of its connection, through OdooSchema',
        'app/Http/Middleware/ScopeGatewaySettingsToStaffCountries.php' => 'asks which country the company of an account belongs to',
        'app/Models/Scopes/StaffCountryCompanyRowScope.php' => 'narrows the rows to the companies of an employee',
        'app/Services/Accounting/Odoo/OdooAccountMap.php' => 'finds the mapping of a company',
        'app/Services/Accounting/Odoo/OdooBooksOfTheRequest.php' => 'shows the books of one company, and names the company of a row',
        'app/Services/Accounting/Odoo/OdooThreeWayReconciliation.php' => 'compares the figures of one company, and files the result through OdooSchema',
        'app/Models/Scopes/StaffCountryPayoutScope.php' => 'narrows the payouts to the companies of an employee',
        'app/Services/Staff/StaffCountryScope.php' => 'finds the country of the company a payout is drawn from',
        'app/Services/Marketplace/AccountInTheGrant.php' => 'keeps the lines of the companies of the countries somebody holds',
        'app/Services/Marketplace/BankFileOfSettlements.php' => 'finds the country of the company a settlement is paid by, to know which account of the shop takes the money',
        'app/Services/Profiles/Commission/CommissionFigures.php' => 'adds up what each person earned of each company apart',
        'app/Services/Marketplace/LedgerChainFindings.php' => 'counts the entries that name no company',
        'app/Services/Marketplace/ReconciliationService.php' => 'adds up the entries of each company apart',
        'app/Services/SalesChannels/Attention/AttentionRegistry.php' => 'names the column a list of postings shows the company from',
        'app/Services/Staff/StaffCompanyScope.php' => 'finds the country of the company of a connection',
        'app/Services/Staff/StaffIntegrationRoutes.php' => 'finds the country of the company of a row a screen opens',
        'app/Services/Storefront/InvoiceNumberAllocator.php' => 'finds the company an order was sold by, for the day its numbers begin and the shape they have',
        'app/Models/OdooAccountMapping.php' => self::MODEL,
        'app/Models/OdooReconciliation.php' => self::MODEL,
        'app/Http/Controllers/Admin/Accounting/OdooConnectionController.php' => 'asks for the number in its form and hands it to OdooConnections, which finds the company',
        'app/Http/Controllers/Admin/SalesChannels/ChannelAccountController.php' => 'shows the company of an account on its form',
        'app/Models/AdminWallet.php' => self::MODEL,
        'app/Models/AuditLog.php' => self::MODEL,
        'app/Models/CustomerMarketingConsent.php' => self::MODEL,
        'app/Models/InventoryLocation.php' => self::MODEL,
        'app/Models/LoyaltyPointTransaction.php' => self::MODEL,
        'app/Models/OdooPosting.php' => self::MODEL,
        'app/Models/PaymentGatewayAccount.php' => self::MODEL,
        'app/Models/Product.php' => self::MODEL,
        'app/Models/RefundTransaction.php' => self::MODEL,
        'app/Models/SalesChannelAccount.php' => self::MODEL,
        'app/Models/VendorLedgerEntry.php' => self::MODEL,
        'app/Models/VendorPayoutRequest.php' => self::MODEL,
        'app/Models/VendorSettlement.php' => self::MODEL,
        'app/Models/WalletTransaction.php' => self::MODEL,
        'app/Models/Profile/ProfileCommissionLine.php' => self::MODEL,
        'app/Models/Profile/ProfileStatement.php' => self::MODEL,
        'app/Services/Accounting/Odoo/OdooEntryAttribution.php' => 'reads the company of a channel account, for the outbox to write',
        'app/Services/Accounting/Odoo/OdooPostingRun.php' => 'compares the company of an entry with the one of the connection before it is posted',
        'app/Services/Catalog/ProductCopyToCountry.php' => 'takes the company of the product off its copy, which gets the one of its own country',
        'app/Services/Marketplace/SettlementTotals.php' => 'groups the settlements by their company',
        'app/Services/Payments/AccountOfTheSellingCompany.php' => 'compares the company of an account with the one that sells',
        'app/Services/Payments/GatewayAccountDirectory.php' => 'finds the company of an account in the register',
        'app/Services/Payments/PaymentAccountBinding.php' => 'finds the company of an account in the register',
        'app/Services/Payments/PaymentBelongsToOrder.php' => 'counts the companies the orders of one payment name',
        'app/Services/PlatformAdmin/PlatformMarketConfiguration.php' => self::ANSWER,
        'app/Services/PlatformAdmin/PlatformFiguresService.php' => self::ANSWER,
        'app/Services/PlatformAdmin/PlatformMarketDirectory.php' => self::ANSWER,
        'app/Services/PlatformAdmin/PlatformMarketFigures.php' => self::ANSWER,
        'app/Services/PlatformAdmin/PlatformOrderExport.php' => self::ANSWER,
        'app/Services/PlatformAdmin/PlatformOverviewService.php' => self::ANSWER,
        'app/Services/PlatformAdmin/PlatformReportService.php' => self::ANSWER,
        'app/Services/PlatformAdmin/PlatformSettlementFigures.php' => self::ANSWER,
        'app/Services/SalesChannels/Inventory/InventoryLocationMarket.php' => 'gives the column of the locations its name',
        'app/Services/Storefront/StorefrontCatalog.php' => 'gives the column of the products its name and asks whether the table has it',
        'app/Models/DirectSupplyClosedBook.php' => self::MODEL,
        'app/Models/OdooTaxRegistration.php' => self::MODEL,
        'app/Models/OdooTaxRule.php' => self::MODEL,
        'app/Models/OdooTaxGoodsClass.php' => self::MODEL,
        'app/Models/CarrierAccount.php' => self::MODEL,
        'app/Models/DirectOrder.php' => self::MODEL,
        'app/Models/SupplierMoney.php' => self::MODEL,
        'app/Models/OdooDocument.php' => self::MODEL,
        'app/Models/OdooTaxSellingCompany.php' => self::MODEL,
        'app/Models/OdooTaxDecision.php' => self::MODEL,
        'app/Models/SupplierBill.php' => self::MODEL,
        'app/Models/ChannelBankAccount.php' => self::MODEL,
        'app/Models/Odoo/OdooEvent.php' => self::MODEL,
        'app/Models/OdooTaxKindWithoutALine.php' => self::MODEL,
        'app/Models/OdooTaxSendingSetting.php' => self::MODEL,
        'app/Models/ChannelStatementSource.php' => self::MODEL,
        'app/Models/SupplyAgreement.php' => self::MODEL,
        'app/Models/OdooTaxTie.php' => self::MODEL,
        'app/Services/Payments/Panel/Engine/AccountsOfTheEngine.php' => 'reads the company frozen with the payment or of its merchant account',
        'app/Services/Payments/Engine/Sellers/WhoSells.php' => 'reads the company frozen with the payment or of its merchant account',
        'app/Services/Payments/Engine/Routing/FitsAnAccount.php' => 'reads the company frozen with the payment or of its merchant account',
        'app/Services/Payments/Settlements/OdooOfAPayment.php' => 'reads the company frozen with the payment or of its merchant account',
        'app/Services/Payments/Settlements/Odoo/PaymentsToMatch.php' => 'reads the company frozen with the payment or of its merchant account',
        'app/Services/Fulfillment/Centre/HistoryOfAnAccount.php' => 'reads the company of the order, to choose who ships it',
        'app/Services/Fulfillment/Providers/Oto/OtoCheckout.php' => 'reads the company of the order, to choose who ships it',
        'app/Services/Fulfillment/Decision/Rules/ConditionsOfARule.php' => 'reads the company of the order, to choose who ships it',
        'app/Services/Fulfillment/Decision/Data/SellerAsked.php' => 'reads the company of the order, to choose who ships it',
        'app/Services/Fulfillment/Decision/Parcels/GoodsLine.php' => 'reads the company of the order, to choose who ships it',
        'app/Services/Odoo/Documents/Tills/TicketsOfADay.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Documents/Payments/TellsTopUps.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Documents/Choices/CostOfGoods.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Documents/Orders/OrdersOfAScope.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Documents/Data/PaidOrder.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Documents/Data/Due.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Documents/Dues/PartnerOfADue.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Documents/Entries/ShopEntry.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Documents/Entries/TellsEntries.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/StockAndOrders/Orders/SaleOfTheShop.php' => 'reads the company of the sale',
        'app/Services/Odoo/Channels/Odoo/SettlementRowsToMatch.php' => 'reads the company of the source or of the account at the bank',
        'app/Services/Odoo/Channels/Odoo/StatementTies.php' => 'reads the company of the source or of the account at the bank',
        'app/Services/Odoo/Channels/Odoo/BankLinesFromOdoo.php' => 'reads the company of the source or of the account at the bank',
        'app/Services/Odoo/Channels/Odoo/DocumentsOfASettlement.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Services/Odoo/Channels/Odoo/SettlementsToOdoo.php' => 'reads the company of the source or of the account at the bank',
        'app/Services/Odoo/Taxes/TaxReport.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/Sources/GoodsClasses.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/Sources/TaxDays.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/TaxSwitches.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/Matching/TaxesToMatch.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/TaxRuleWatch.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/Who/WhoOwesTheTax.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/TaxRuleBook.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/Data/TaxQuestion.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Taxes/TaxPolicies.php' => 'reads the company of the question, the rule or the file',
        'app/Services/Odoo/Purchases/SupplierBillsToMatch.php' => 'reads the company of the bill or of the request',
        'app/Services/Odoo/Purchases/BillsInOdoo.php' => 'reads the company of the bill or of the request',
        'app/Services/Odoo/Purchases/WriteTheBillInOdoo.php' => 'reads the company of the bill or of the request',
        'app/Services/Odoo/Matching/MatchingScopes.php' => 'compares the company of a line with the one of the stream',
        'app/Services/Odoo/Trade/Questions/TradeBoard.php' => 'reads the company of the stream',
        'app/Services/Odoo/Data/OdooScope.php' => 'reads the company of the row and writes none',
        'app/Services/Odoo/Data/ShopEvent.php' => 'reads the company of the row and writes none',
        'app/Services/Odoo/Engine/Centre.php' => 'reads the company of the stream, which a person chose',
        'app/Services/Odoo/Engine/ToldAlready.php' => 'reads the company of the stream, which a person chose',
        'app/Services/Odoo/Engine/ScopeBook.php' => 'reads the company of the stream, which a person chose',
        'app/Services/DirectSupply/DirectBillPosting.php' => 'reads the company of the sale, the bill or the agreement',
        'app/Services/DirectSupply/Support/WhoseSale.php' => 'reads the company of the sale, the bill or the agreement',
        'app/Http/Controllers/Admin/Fulfillment/WhoShips/AccountController.php' => 'reads the company of the order, to choose who ships it',
        'app/Http/Controllers/Admin/Accounting/BankLineController.php' => 'shows the company, or asks whether the employee may see it',
        'app/Http/Controllers/Admin/Accounting/OdooTaxSourcesController.php' => 'shows the company, or asks whether the employee may see it',
        'app/Http/Controllers/Admin/Accounting/SettlementController.php' => 'shows the company, or asks whether the employee may see it',
        'app/Http/Controllers/Admin/Odoo/Documents/DocumentChoiceController.php' => 'hands the company of the record on to the paper in Odoo',
        'app/Http/Controllers/Admin/Odoo/Purchases/SupplierAccountController.php' => 'reads the company of the bill or of the request',
        'app/Http/Controllers/Admin/Odoo/Purchases/BillController.php' => 'reads the company of the bill or of the request',
        'app/Http/Controllers/Admin/Odoo/Purchases/SwitchController.php' => 'reads the company of the bill or of the request',
        'app/Http/Requests/Admin/Odoo/Purchases/SupplierBillRequest.php' => 'reads the company of the bill or of the request',
        'app/Http/Requests/Admin/Odoo/Purchases/AgreementRequest.php' => 'reads the company of the bill or of the request',
        'app/Repositories/DirectSupply/DirectSupplyRepository.php' => 'reads the company of the sale, the bill or the agreement',
        'app/Console/Commands/OdooTaxesDecideCommand.php' => 'reads the company of the row and writes none',
        'app/Services/Odoo/Channels/Odoo/CarrierTransfersToMatch.php' => 'asks for the transfers of carriers in the company of the scope',
        'app/Services/Odoo/Channels/Bank/TransfersOfCarriers.php' => 'compares the company of a bank account with the one of the market of a transfer',
    ];

    /** The lists of columns that are copied from the order to the money it caused, with the country and the company in one list. */
    private const COPIED_WITH_THE_COUNTRY = ['app/Services/Payments/Engine/Move/MovesAGateway.php', 'app/Services/Storefront/LedgerAttribution.php', 'app/Services/Storefront/RefundOrderMoney.php'];

    public function test_every_place_that_writes_a_company_says_where_it_takes_it_from(): void
    {
        $unknown = [];
        foreach ($this->writes() as $file => $expressions) {
            $known = array_keys(self::SOURCES[$file] ?? []);
            $left = array_diff($expressions, $known);
            $unknown = [...$unknown, ...array_map(static fn (string $expression): string => $file . ' takes it from ' . $expression, array_values($left))];
        }

        $this->assertSame([], $unknown, 'These places write the company of a row and nobody has said where the company comes from. It has to be the one the register '
            . 'holds for the country of the row (LegalEntityRegistry::forCountry), or the company of a row that got it that way; then list it in SOURCES.');
    }

    public function test_every_listed_source_is_still_what_the_code_does(): void
    {
        $writes = $this->writes();
        $gone = [];

        foreach (self::SOURCES as $file => $sources) {
            foreach ($sources as $expression => $origin) {
                [$where, $code] = is_array($origin) ? $origin : [$file, $origin];

                if (!in_array($expression, $writes[$file] ?? [], true)) {
                    $gone[] = $file . ' no longer takes a company from ' . $expression;
                }
                if (!str_contains($this->codeOf(file: $where), $code)) {
                    $gone[] = $where . ' no longer holds ' . $code . ', which is where ' . $file . ' gets its company';
                }
            }
        }

        $this->assertSame([], $gone, 'The list of sources has to say what the code does.');
    }

    public function test_the_columns_copied_from_an_order_name_its_company_together_with_its_country(): void
    {
        $lists = [];
        foreach ($this->filesNaming(needles: self::COLUMNS) as $file => $code) {
            if (str_starts_with($file, 'app/Models/') || $this->onlyAnswers(file: $file, code: $code)) {
                continue;
            }

            preg_match_all('/const \w+ ?= ?\[([^\]]*)\]/', $code, $constants);
            foreach ($constants[1] as $columns) {
                if (preg_match("/(?:^|, ?)'legal_entity_id'(?:,|$)/", $columns) === 1) {
                    $lists[$file][] = str_contains($columns, "'storefront_country'");
                }
            }
        }

        $this->assertEqualsCanonicalizing(
            self::COPIED_WITH_THE_COUNTRY,
            array_keys($lists),
            'a new list of columns copies the company of a row: it has to follow the row that names its country',
        );
        $this->assertNotContains(false, array_merge(...array_values($lists)), 'a company is copied without the country it belongs to');
    }

    /** Whichever way a new writer spells it, the file it is written in is one that somebody has read. */
    public function test_every_file_that_names_the_company_of_a_row_is_a_listed_writer_or_is_known_to_write_none(): void
    {
        $files = array_keys($this->filesNaming(needles: $this->namesOfTheColumn()));
        $writers = array_unique([...array_keys(self::SOURCES), ...self::COPIED_WITH_THE_COUNTRY]);

        $this->assertSame([], array_values(array_diff($files, $writers, array_keys(self::READS_ONLY))), 'These files name the column that holds the company of a row and '
            . 'nobody has said what they do with it. A file that writes it belongs in SOURCES, with where the company comes from; one that only reads it in READS_ONLY.');
        $this->assertSame([], array_values(array_diff(array_keys(self::READS_ONLY), $files)), 'these files no longer name the company of a row: take them off READS_ONLY');
        $this->assertSame([], array_values(array_intersect(array_keys(self::READS_ONLY), $writers)), 'a file writes the company of a row or it does not');
    }

    /**
     * A list of names, a statement of the database and a name kept in a variable all write the column with nothing beside it that says where the
     * number comes from. No file does it, whether it is a listed one or not, so {@see writes()} misses nothing in a file it has read.
     */
    public function test_no_file_writes_the_company_without_an_expression_that_says_where_it_comes_from(): void
    {
        $named = $this->constantsThatNameTheColumn();
        $hidden = [];

        foreach ($this->filesNaming(needles: $this->namesOfTheColumn()) as $file => $code) {
            $column = $this->patternOfTheColumn(named: $named, file: $file);
            $spellings = [
                'a list of variables' => "/\\bcompact\\([^)]*{$column}/",
                // What a saved row held before the change, kept for the audit trail, is read from the row and not from a request.
                'a list of posted fields' => "/(?<!\\\$before = \\\$account)(?:->|\\bArr::)only\\([^)]*{$column}/",
                'a statement of the database' => '/["\'](?:UPDATE|INSERT INTO|REPLACE INTO)\s[^;]*(?:' . implode('|', self::COLUMNS) . ')/i',
                'a name kept in a variable' => "/\\\$\\w+ ?= ?{$column} ?;/",
            ];

            foreach ($spellings as $spelling => $pattern) {
                if (preg_match($pattern, $code) === 1) {
                    $hidden[] = $file . ': ' . $spelling;
                }
            }
        }

        $this->assertSame([], $hidden, 'Write the company of a row by its name, from an expression that says where it comes from.');
    }

    /**
     * Every expression the company of a row is set from, by file: a key of an array, an assignment to the attribute, the setter of a model or of
     * an array, and the named argument the money services hand it on by. What sets none (`null`), and what says something about the column (a cast, a rule, a label), names no company.
     *
     * @return array<string, list<string>>
     */
    private function writes(): array
    {
        $named = $this->constantsThatNameTheColumn();
        $writes = [];

        foreach ($this->filesNaming(needles: $this->namesOfTheColumn()) as $file => $code) {
            if ($this->onlyAnswers(file: $file, code: $code)) {
                continue;
            }

            $column = $this->patternOfTheColumn(named: $named, file: $file);
            $pattern = "/(?:{$column} ?=> ?|\\blegalEntityId: ?|->(?:" . implode('|', self::COLUMNS) . ') ?(?:\?\?)?=(?![=>]) ?'
                . "|(?:->\\{|\\[){$column}[}\\]] ?(?:\\?\\?)?=(?![=>]) ?|\\bsetAttribute\\((?:key: ?)?{$column}, ?(?:value: ?)?|\\bdata_set\\([^,;]+, ?{$column}, ?)/";

            preg_match_all($pattern, $code, $sites, PREG_OFFSET_CAPTURE);
            foreach ($sites[0] as [$text, $offset]) {
                $expression = $this->expressionAt(code: $code, offset: $offset + strlen($text));
                if (!$this->namesNoCompany(expression: $expression)) {
                    $writes[$file][] = $expression;
                }
            }
        }

        $this->assertNotSame([], $writes, 'the scan has to find the writers it guards');

        return array_map(static fn (array $expressions): array => array_values(array_unique($expressions)), $writes);
    }

    /**
     * The column as one file can spell it, for a pattern: quoted, or a constant that holds it.
     *
     * @param array{elsewhere: list<string>, inside: array<string, list<string>>} $named
     */
    private function patternOfTheColumn(array $named, string $file): string
    {
        $constants = array_map(static fn (string $constant): string => preg_quote($constant, '/'), [...$named['elsewhere'], ...($named['inside'][$file] ?? [])]);

        return "(?:['\"](?:" . implode('|', self::COLUMNS) . ")['\"]|\\b(?:" . implode('|', $constants) . '))';
    }

    /** @return list<string> everything a file can say that means the column: its name, a constant that holds it, and the argument it is handed on by */
    private function namesOfTheColumn(): array
    {
        return [...self::COLUMNS, 'legalEntityId', ...$this->constantsThatNameTheColumn()['elsewhere']];
    }

    /** @return array{elsewhere: list<string>, inside: array<string, list<string>>} `Class::NAME` wherever it is used, and `self::NAME` in the file that declares it */
    private function constantsThatNameTheColumn(): array
    {
        $named = ['elsewhere' => [], 'inside' => []];

        foreach ($this->filesNaming(needles: self::COLUMNS) as $file => $code) {
            preg_match_all("/const (?:\\w+ )?(\\w+) ?= ?['\"](?:" . implode('|', self::COLUMNS) . ")['\"]/", $code, $constants);
            $named['inside'][$file] = [];
            foreach ($constants[1] as $constant) {
                $named['elsewhere'][] = basename($file, '.php') . '::' . $constant;
                array_push($named['inside'][$file], 'self::' . $constant, 'static::' . $constant);
            }
        }

        return $named;
    }

    /** The expression that begins here, up to the comma, the semicolon or the bracket that ends it. */
    private function expressionAt(string $code, int $offset): string
    {
        $depth = 0;
        for ($at = $offset; $at < strlen($code); $at++) {
            $character = $code[$at];
            if ($depth === 0 && in_array($character, [',', ';', ')', ']', '}'], true)) {
                break;
            }
            $depth += match ($character) {
                '(', '[', '{' => 1,
                ')', ']', '}' => -1,
                default => 0,
            };
        }

        return trim(substr($code, $offset, $at - $offset));
    }

    private function namesNoCompany(string $expression): bool
    {
        return $expression === 'null' || preg_match("/^(?:'[^']*'$|\\[ ?'|translate\\()/", $expression) === 1;
    }

    private function onlyAnswers(string $file, string $code): bool
    {
        return str_starts_with($file, self::ANSWERS_ONLY)
            && preg_match('/(?:->|::)(?:insert|insertGetId|insertOrIgnore|create|forceCreate|updateOrCreate|firstOrCreate|update|updateOrInsert|upsert|save|saveQuietly|forceFill|fill|setAttribute|setRawAttributes|statement|unprepared)\(/', $code) !== 1;
    }

    /** @return array<string, string> the code of every file that holds one of these, without its comments, by its path from the root */
    private function filesNaming(array $needles): array
    {
        static $sources = null;
        $sources ??= $this->readTheSources();

        return array_filter($sources, static function (string $code) use ($needles): bool {
            foreach ($needles as $needle) {
                if (str_contains($code, $needle)) {
                    return true;
                }
            }

            return false;
        });
    }

    /** @return array<string, string> the files that say anything about a company at all, by its column, its argument or a constant that holds the column */
    private function readTheSources(): array
    {
        $names = ['legal_entity_id', 'legalEntityId'];
        foreach ($this->sourceFilesMatching(names: $names) as $path => $source) {
            preg_match_all("/const\s+(?:\w+\s+)?(\w+)\s*=\s*['\"](?:" . implode('|', self::COLUMNS) . ")['\"]/", $source, $constants);
            array_push($names, ...array_map(static fn (string $constant): string => basename($path, '.php') . '::' . $constant, $constants[1]));
        }

        $sources = [];
        foreach ($this->sourceFilesMatching(names: $names) as $path => $source) {
            $sources[$path] = $this->codeOf(file: $path);
        }

        return $sources;
    }

    /**
     * @param list<string> $names
     * @return Generator<string, string> the source of every file that says one of these, by its path from the root
     */
    private function sourceFilesMatching(array $names): Generator
    {
        $pattern = '/' . implode('|', array_map(static fn (string $name): string => preg_quote($name, '/'), $names)) . '/';

        foreach (self::DIRECTORIES as $directory) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root() . '/' . $directory, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $source = $file->getExtension() === 'php' ? (string) file_get_contents($file->getPathname()) : '';
                if (preg_match($pattern, $source) === 1) {
                    yield str_replace($this->root() . '/', '', $file->getPathname()) => $source;
                }
            }
        }
    }

    /** The code of a file on one line and without its comments. */
    private function codeOf(string $file): string
    {
        return (string) preg_replace('/\s+/', ' ', php_strip_whitespace($this->root() . '/' . $file));
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
