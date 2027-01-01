<?php

namespace App\Services\Odoo\Documents\Choices;

use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\OdooAnswer;
use Illuminate\Support\Facades\Cache;

/** The accounts, journals, services, taxes and contacts for guests of a company in Odoo by name, for a person to choose from. They are read when that person asks, and no page waits for them. */
class NamesOfTheBooks
{
    public const ACCOUNTS = 'accounts';

    public const ENTRY_JOURNALS = 'entry_journals';

    public const BILL_JOURNALS = 'bill_journals';

    public const SERVICES = 'services';

    public const TAXES = 'taxes';

    public const SALE_JOURNALS = 'sale_journals';

    /** Those a payment may be written in. */
    public const MONEY_JOURNALS = 'money_journals';

    public const SALE_TAXES = 'sale_taxes';

    public const GUESTS = 'guests';

    private const ALL = [self::ACCOUNTS, self::ENTRY_JOURNALS, self::BILL_JOURNALS, self::SERVICES, self::TAXES, self::SALE_JOURNALS, self::MONEY_JOURNALS, self::SALE_TAXES, self::GUESTS];

    private const KEPT_FOR_DAYS = 30;

    /** A company has thousands of contacts. Only those that were asked for by name are read, and no more than this. */
    private const MOST_GUESTS = 50;

    public function __construct(private readonly ReadsOdoo $odoo)
    {
    }

    /** @param string|null $guest a part of the name of the contact guests are written to */
    public function read(OdooScope $scope, ?string $guest = null, ?int $guestChosen = null): void
    {
        $ofTheCompany = ['company_id', '=', $scope->companyId];
        // From 18.0 an account may be shared by several companies.
        $accounts = $this->odoo->has($scope, 'account.account', ['company_ids']) ? ['company_ids', 'in', [$scope->companyId]] : $ofTheCompany;
        Cache::put(self::key(scope: $scope), [
            self::ACCOUNTS => $this->names(scope: $scope, model: 'account.account', where: [$accounts], field: 'display_name'),
            self::ENTRY_JOURNALS => $this->names(scope: $scope, model: 'account.journal', where: [$ofTheCompany, ['type', '=', 'general']], field: 'name'),
            self::BILL_JOURNALS => $this->names(scope: $scope, model: 'account.journal', where: [$ofTheCompany, ['type', '=', 'purchase']], field: 'name'),
            self::SERVICES => $this->names(scope: $scope, model: 'product.product', where: [['type', '=', 'service'], ['company_id', 'in', [false, $scope->companyId]]], field: 'display_name'),
            self::TAXES => $this->names(scope: $scope, model: 'account.tax', where: [$ofTheCompany, ['type_tax_use', '=', 'purchase']], field: 'name'),
            self::SALE_JOURNALS => $this->names(scope: $scope, model: 'account.journal', where: [$ofTheCompany, ['type', '=', 'sale']], field: 'name'),
            self::MONEY_JOURNALS => $this->names(scope: $scope, model: 'account.journal', where: [$ofTheCompany, ['type', 'in', ['bank', 'cash', 'credit']]], field: 'name'),
            self::SALE_TAXES => $this->names(scope: $scope, model: 'account.tax', where: [$ofTheCompany, ['type_tax_use', '=', 'sale']], field: 'name'),
            self::GUESTS => $this->guests(scope: $scope, named: $guest, chosen: $guestChosen),
        ], now()->addDays(self::KEPT_FOR_DAYS));
    }

    /** @return array<string, array<int, string>> by list, then by number; empty until somebody asked */
    public function of(?OdooScope $scope): array
    {
        return (array) ($scope === null ? [] : Cache::get(self::key(scope: $scope))) + array_fill_keys(self::ALL, []);
    }

    /** @return array<int, string> */
    private function guests(OdooScope $scope, ?string $named, ?int $chosen): array
    {
        $ofTheCompany = ['company_id', 'in', [false, $scope->companyId]];

        return ($chosen === null ? [] : $this->names(scope: $scope, model: 'res.partner', where: [$ofTheCompany, ['id', '=', $chosen]], field: 'name'))
            + (blank($named) ? [] : $this->names(scope: $scope, model: 'res.partner', where: [$ofTheCompany, ['name', 'ilike', $named]], field: 'name', most: self::MOST_GUESTS));
    }

    /** @return array<int, string> */
    private function names(OdooScope $scope, string $model, array $where, string $field, ?int $most = null): array
    {
        $names = [];
        foreach ($this->odoo->all($scope, $model, $where, [$field]) as $record) {
            $names[$record->ref->id] = (string) OdooAnswer::text(record: $record, field: $field);
            if (count($names) === $most) {
                break;
            }
        }

        return $names;
    }

    private static function key(OdooScope $scope): string
    {
        return "odoo_books_names_{$scope->id}";
    }
}
