<?php

namespace App\Services\Odoo\Documents\Choices;

use App\Enums\Odoo\InvoiceIssuer;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\Entries\Accounts;
use App\Services\Odoo\Documents\Payments\WaysOfTheShop;

/** What has to be set yet before each kind of document can go out, by what was chosen so far. It is said before anything is switched on, and it holds back nothing itself. */
class WhatIsMissing
{
    public const INVOICES = 'invoices';

    public const PAYMENTS = 'payments';

    public const COMMISSIONS = 'commissions';

    public const CREATORS = 'creators';

    public const SELLERS = 'sellers';

    public const PAYOUTS = 'payouts';

    public const ENTRIES = 'entries';

    private const OF_AN_AGENT = ['agent_product', 'seller_share_product', 'seller_share_journal'];

    private const OF_OUR_SALE = ['seller_goods_product', 'seller_goods_journal', 'seller_goods_tax'];

    public function __construct(private readonly ChoicesOfAScope $choices, private readonly WaysOfTheShop $ways)
    {
    }

    /** @return array<string, list<string>> by kind, the fields of the page that are still empty; a journal of a way is `journal.<way>` */
    public function of(OdooScope $scope): array
    {
        $settings = $this->choices->of(scope: $scope);
        $isEmpty = static fn (string $field): bool => blank($settings[self::settingOf(field: $field)] ?? $settings[self::settingOf(field: $field) . '.0'] ?? null);
        $journalsOf = static fn (array $ways): array => array_map(static fn (string $way): string => "journal.{$way}", $ways);

        return array_map(static fn (array $fields): array => array_values(array_filter(array_unique($fields), $isEmpty)), [
            self::INVOICES => $this->forInvoices(issuer: $settings[self::settingOf(field: 'issuer')] ?? null),
            self::PAYMENTS => $journalsOf($this->ways->inUse(scope: $scope)),
            self::COMMISSIONS => ['commission_journal', 'commission_product', 'commission_tax'],
            self::CREATORS => ['creator_journal', 'creator_product', 'creator_tax'],
            self::SELLERS => $this->forSellers(scope: $scope, forAll: $settings[self::settingOf(field: DocumentChoices::SELLER_SALES)] ?? null),
            self::PAYOUTS => $journalsOf([WaysOfTheShop::SELLER_PAYOUT, WaysOfTheShop::CREATOR_PAYOUT]),
            self::ENTRIES => $this->forEntries(settings: $settings),
        ]);
    }

    /** @return list<string> */
    private function forInvoices(?string $issuer): array
    {
        return $issuer === InvoiceIssuer::Outside->value ? [] : ['issuer', 'sale_journal', 'shipping_product', 'guest_partner'];
    }

    /** @return list<string> */
    private function forSellers(OdooScope $scope, ?string $forAll): array
    {
        $rules = [$forAll, ...array_values($this->choices->sellersOfTheirOwn(scope: $scope))];

        return [
            DocumentChoices::SELLER_SALES,
            ...(in_array(DocumentChoices::AGENT, $rules, true) ? self::OF_AN_AGENT : []),
            ...(in_array(DocumentChoices::PRINCIPAL, $rules, true) ? self::OF_OUR_SALE : []),
        ];
    }

    /**
     * @param array<string, mixed> $settings
     * @return list<string>
     */
    private function forEntries(array $settings): array
    {
        $chose = static fn (string $question): ?string => $settings[self::settingOf(field: $question)] ?? null;
        $accounts = [
            Accounts::CASH_BOX, Accounts::RIDER_CASH, Accounts::WALLETS,
            ...($chose(DocumentChoices::RIDERS) === DocumentChoices::SERVICE ? [Accounts::RIDER_COST, Accounts::OWED_TO_RIDERS, Accounts::RIDER_BANK] : []),
            ...($chose(DocumentChoices::GIFTS) === DocumentChoices::MARKETING ? [Accounts::MARKETING_COST] : []),
            ...($chose(DocumentChoices::GIFTS) === DocumentChoices::DISCOUNT || $chose(DocumentChoices::POINTS) !== null ? [Accounts::DISCOUNTS_GIVEN] : []),
            ...($chose(DocumentChoices::POINTS) === DocumentChoices::WHEN_EARNED ? [Accounts::POINTS_OWED] : []),
        ];

        return [
            DocumentChoices::POINTS, DocumentChoices::GIFTS, DocumentChoices::RIDERS, DocumentChoices::ENTRY_JOURNAL,
            ...array_map(static fn (string $account): string => "account_{$account}", $accounts),
        ];
    }

    private static function settingOf(string $field): string
    {
        return match (true) {
            isset(DocumentChoices::DOMAIN_OF[$field]) => DocumentChoices::DOMAIN_OF[$field]->value . ".{$field}",
            isset(NumbersOfTheBooks::ALL[$field]) => NumbersOfTheBooks::settingOf(field: $field),
            str_starts_with($field, 'account_') => OdooDomain::Payments->value . '.' . DocumentChoices::ACCOUNT . '.' . substr($field, strlen('account_')),
            str_starts_with($field, 'journal.') => OdooDomain::Payments->value . ".{$field}",
            str_ends_with($field, '_tax') => NumbersOfTheBooks::taxesOf(paper: substr($field, 0, -strlen('_tax'))),
            default => OdooDomain::Invoicing->value . ".{$field}",
        };
    }
}
