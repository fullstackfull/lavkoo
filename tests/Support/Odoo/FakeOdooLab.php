<?php

namespace Tests\Support\Odoo;

/** The world of `scripts/odoo-lab/seed.py` in the simulator: the same invented names, prices and rates. No rate stands for the tax of a country. */
final class FakeOdooLab
{
    /** Name => whether it is an application. */
    private const MODULES = [
        'account' => true, 'account_debit_note' => false, 'hr' => true, 'hr_expense' => true, 'purchase' => true, 'purchase_stock' => false, 'sale' => false, 'sale_management' => true, 'sale_purchase' => false, 'sale_stock' => false,
        'stock' => true, 'stock_account' => false, 'stock_dropshipping' => false,
    ];

    private const CLOSED_UNTIL = '2026-06-30';

    /** @var array<string, string> made once for each release and copied for each test */
    private static array $made = [];

    private FakeOdooRecords $db;

    private FakeOdooEnv $env;

    /** @var array<string, int> */
    private array $companies = [];

    /** @var array<string, int> */
    private array $warehouses = [];

    /** @var array<string, int> */
    private array $taxes = [];

    private function __construct(string $release)
    {
        $this->db = new FakeOdooRecords($release);
        $this->env = new FakeOdooEnv('__system__', 1, [1], [], true);
    }

    public static function server(string $release): FakeOdooServer
    {
        self::$made[$release] ??= serialize((new self($release))->build());
        [$records, $where] = unserialize(self::$made[$release]);

        return (new FakeOdooServer($release, $records))->knows($where);
    }

    /** @return array{0: FakeOdooRecords, 1: array<string, mixed>} */
    private function build(): array
    {
        $this->foundation();
        foreach (['north' => ['Lab North Trading', 'SA', 'SAR'], 'gulf' => ['Lab Gulf Three Decimals', 'KW', 'KWD'], 'east' => ['Lab East Hidden', 'AE', 'AED']] as $key => [$name, $country, $currency]) {
            $this->company($key, $name, $country, $currency);
        }
        $second = $this->in('north', 'stock.warehouse', ['name' => 'Lab North Second', 'code' => 'LN2']);
        $partners = [
            'customer' => $this->make('res.partner', ['name' => 'Lab customer', 'email' => 'customer@lab.invalid', 'ref' => 'LAB-CUSTOMER']),
            'supplier' => $this->make('res.partner', ['name' => 'Lab supplier that ships', 'email' => 'supplier@lab.invalid', 'ref' => 'LAB-SUPPLIER', 'supplier_rank' => 1]),
        ];
        $products = $this->goods($partners['supplier']);
        $people = [
            'shop' => $this->person('shop', 'Lab integration', ['north', 'gulf']),
            'catalogue' => $this->person('catalogue', 'Lab integration that may keep goods', ['north', 'gulf']),
            'reader' => $this->person('reader', 'Lab reader of one company', ['north']),
        ];
        $this->make('account.analytic.plan', ['name' => 'Project']);
        $plan = $this->make('account.analytic.plan', ['name' => 'Lab shops']);
        $shops = array_map(fn (string $name): int => $this->in('north', 'account.analytic.account', ['name' => $name, 'plan_id' => $plan]), ['Lab shop one', 'Lab shop two']);
        $this->db->set('res.company', $this->companies['north'], ['fiscalyear_lock_date' => self::CLOSED_UNTIL]);
        $employee = $this->in('north', 'hr.employee', ['name' => 'Lab employee', 'user_id' => $people['catalogue']['id']]);

        return [$this->db, [
            'users' => $people, 'companies' => $this->companies, 'warehouses' => [...$this->warehouses, 'north_second' => $second],
            'stock_locations' => array_map(fn (int $warehouse): int => $this->db->value('stock.warehouse', $warehouse, 'lot_stock_id'), $this->warehouses),
            'taxes' => $this->taxes, 'products' => $products, 'partners' => $partners, 'employee' => $employee, 'analytic' => $shops, 'closed_until' => self::CLOSED_UNTIL,
        ]];
    }

    /** @param array<string, mixed> $values */
    private function make(string $model, array $values): int
    {
        return $this->db->create($this->env, $model, $values);
    }

    /** @param array<string, mixed> $values */
    private function in(string $company, string $model, array $values): int
    {
        return $this->db->create($this->env->in($this->companies[$company]), $model, $values);
    }

    /** What every new database brings. */
    private function foundation(): void
    {
        foreach (['SAR' => 0.01, 'KWD' => 0.001, 'AED' => 0.01, 'USD' => 0.01, 'EUR' => 0.01] as $name => $rounding) {
            $this->make('res.currency', ['name' => $name, 'symbol' => $name, 'rounding' => $rounding]);
        }
        foreach (['US' => 'United States', 'SA' => 'Saudi Arabia', 'KW' => 'Kuwait', 'AE' => 'United Arab Emirates'] as $code => $name) {
            $this->make('res.country', ['name' => $name, 'code' => $code]);
        }
        $own = $this->make('res.partner', ['name' => 'My Company', 'is_company' => true]);
        $this->db->add('res.company', ['name' => 'My Company', 'partner_id' => $own, 'currency_id' => $this->named('res.currency', 'USD'), 'country_id' => 1, 'active' => true, 'tax_calculation_rounding_method' => 'round_per_line', 'anglo_saxon_accounting' => false]);
        $this->db->add('uom.uom', ['name' => 'Units', 'active' => true, ...($this->db->shape->major() < 19 ? ['factor' => 1.0, 'uom_type' => 'reference'] : ['relative_factor' => 1.0])]);
        foreach ($this->db->shape->major() >= 19 ? ['Goods', 'Expenses', 'Services'] : ['All', 'Saleable', 'Expenses'] as $number => $name) {
            $this->make('product.category', ['name' => $name] + ($this->db->shape->major() < 19 && $number > 0 ? ['parent_id' => 1] : []));
        }
        $above = $this->db->shape->major() < 19 ? ['location_id' => $this->db->add('stock.location', ['name' => 'Partners', 'usage' => 'view', 'active' => true, 'company_id' => false])] : [];
        foreach (['Vendors' => 'supplier', 'Customers' => 'customer'] as $name => $usage) {
            $this->db->add('stock.location', ['name' => $name, 'usage' => $usage, 'active' => true, 'company_id' => false, ...$above]);
        }
        foreach (self::MODULES as $name => $isApp) {
            $this->db->add('ir.module.module', ['name' => $name, 'state' => 'installed', 'application' => $isApp, 'latest_version' => "{$this->db->shape->release}.1.2"]);
        }
        $this->db->add('crm.team', ['name' => 'Sales', 'active' => true, 'company_id' => false]);
        $this->db->add('stock.route', ['name' => 'Dropship', 'active' => true, 'company_id' => false]);
        $this->db->add('res.users', ['login' => '__system__', 'name' => 'OdooBot', 'active' => false, 'partner_id' => $own, 'company_id' => 1, 'company_ids' => [1]]);
    }

    private function named(string $model, string $name): int
    {
        return $this->db->first($model, ['name' => $name]) ?? throw new FakeOdooDoesNotKnow("{$model} {$name}");
    }

    private function company(string $key, string $name, string $country, string $currency): void
    {
        $land = $this->db->first('res.country', ['code' => $country]);
        $partner = $this->make('res.partner', ['name' => $name, 'is_company' => true, 'country_id' => $land]);
        $money = $this->named('res.currency', $currency);
        $isLatest = $this->db->shape->major() >= 19;
        $company = $this->companies[$key] = $this->db->add('res.company', ['name' => $name, 'partner_id' => $partner, 'currency_id' => $money, 'country_id' => $land, 'active' => true, 'tax_calculation_rounding_method' => $isLatest ? 'round_globally' : 'round_per_line', 'anglo_saxon_accounting' => true]);
        $this->db->add('account.tax.group', ['name' => 'Tax', 'company_id' => $company]);
        $this->chart($key, $isLatest);
        foreach (['sale', 'purchase'] as $use) {
            foreach (['excluded', 'included'] as $kind) {
                $inside = $this->db->shape->has('account.tax', 'price_include_override') ? ['price_include_override' => "tax_{$kind}"] : ['price_include' => $kind === 'included'];
                $this->taxes["{$key}.{$use}.{$kind}"] = $this->in($key, 'account.tax', ['name' => "Lab invented 10% {$kind}", 'amount' => 10, 'amount_type' => 'percent', 'type_tax_use' => $use, ...$inside]);
            }
        }
        $code = match (true) {
            $this->db->shape->major() < 18 => substr($name, 0, 5),
            default => 'L' . strtoupper($key[0]),
        };
        $this->warehouses[$key] = $this->in($key, 'stock.warehouse', ['name' => $name, 'code' => $code]);
        $this->db->add('stock.picking.type', ['name' => 'Dropship', 'code' => 'dropship', 'sequence_code' => 'DS', 'active' => true, 'company_id' => $company, 'warehouse_id' => false, 'default_location_src_id' => $this->named('stock.location', 'Vendors'), 'default_location_dest_id' => $this->named('stock.location', 'Customers')]);
        $this->in($key, 'product.pricelist', ['name' => $this->db->shape->major() < 18 ? "Default {$currency} pricelist" : 'Default', 'currency_id' => $money, 'company_id' => $company]);
    }

    private function chart(string $key, bool $isLatest): void
    {
        $accounts = [
            '101401' => ['Bank', 'asset_cash', false], '101402' => ['Bank Suspense Account', 'asset_current', false], '101403' => ['Outstanding Receipts', 'asset_current', true], '101404' => ['Outstanding Payments', 'asset_current', true],
            '110100' => ['Stock Valuation', 'asset_current', false], '121000' => ['Account Receivable', 'asset_receivable', true], '131000' => ['Tax Paid', 'asset_current', false], '211000' => ['Account Payable', 'liability_payable', true], '251000' => ['Tax Received', 'liability_current', false],
            '301000' => ['Capital', 'equity', false], '400000' => ['Product Sales', 'income', false], '441000' => ['Foreign Exchange Gain', 'income', false], '450000' => ['Other Income', 'income_other', false], '500000' => ['Cost of Goods Sold', 'expense_direct_cost', false], '600000' => ['Expenses', 'expense', false],
            '612000' => ['Rent', 'expense', false], '620000' => ['Bank Fees', 'expense', false], '641000' => ['Foreign Exchange Loss', 'expense', false], '962000' => ['Sales Expenses', 'expense', false],
        ] + ($isLatest ? [] : ['101501' => ['Cash', 'asset_cash', false], '110200' => ['Stock Interim (Received)', 'asset_current', true], '110300' => ['Stock Interim (Delivered)', 'asset_current', true]]);
        $made = [];
        ksort($accounts);
        foreach ($accounts as $code => [$name, $type, $isMatched]) {
            $made[$code] = $this->in($key, 'account.account', ['code' => (string) $code, 'name' => $name, 'account_type' => $type, 'reconcile' => $isMatched]);
        }
        $journals = [
            'INV' => [$isLatest ? 'Sales' : 'Customer Invoices', 'sale', '400000'], 'BILL' => [$isLatest ? 'Purchases' : 'Vendor Bills', 'purchase', '600000'], 'MISC' => ['Miscellaneous Operations', 'general', null],
            'EXCH' => ['Exchange Difference', 'general', null], 'CABA' => ['Cash Basis Taxes', 'general', null], 'BNK1' => ['Bank', 'bank', '101401'], ...($isLatest ? [] : ['CSH1' => ['Cash', 'cash', '101501']]), 'STJ' => ['Inventory Valuation', 'general', null],
        ];
        foreach ($journals as $code => [$name, $type, $account]) {
            $this->in($key, 'account.journal', ['code' => $code, 'name' => $name, 'type' => $type, 'default_account_id' => $account === null ? false : $made[$account], 'suspense_account_id' => in_array($type, ['bank', 'cash'], true) ? $made['101402'] : false]);
        }
    }

    /** @return array<string, mixed> */
    private function goods(int $supplier): array
    {
        $kept = $this->db->shape->has('product.template', 'is_storable') ? ['is_storable' => true, 'type' => 'consu'] : ['detailed_type' => 'product'];
        $service = $this->db->shape->has('product.template', 'is_storable') ? ['type' => 'service'] : ['detailed_type' => 'service'];
        $taxes = fn (string ...$names): array => [[6, 0, array_map(fn (string $name): int => $this->taxes[$name], $names)]];
        $colour = $this->make('product.attribute', ['name' => 'Lab colour', 'value_ids' => [[0, 0, ['name' => 'Red']], [0, 0, ['name' => 'Blue']]]]);
        $lipstick = $this->in('north', 'product.template', [
            'name' => 'Lab lipstick', 'list_price' => 100, ...$kept, 'invoice_policy' => 'order', 'taxes_id' => $taxes('north.sale.excluded', 'gulf.sale.excluded'), 'supplier_taxes_id' => $taxes('north.purchase.excluded', 'gulf.purchase.excluded'),
            'attribute_line_ids' => [[0, 0, ['attribute_id' => $colour, 'value_ids' => [[6, 0, $this->db->ids('product.attribute.value', ['attribute_id' => $colour])]]]]],
        ]);
        $variants = $this->db->ids('product.product', ['product_tmpl_id' => $lipstick]);
        foreach ($variants as $number => $variant) {
            $this->db->write($this->env, 'product.product', [$variant], ['default_code' => 'LAB-LIP-' . ($number + 1), 'barcode' => '299000000000' . ($number + 1)]);
            foreach (['north' => 60, 'gulf' => 6.125] as $key => $cost) {
                $this->db->write($this->env->in($this->companies[$key]), 'product.product', [$variant], ['standard_price' => $cost]);
            }
        }
        $cream = $this->in('north', 'product.product', ['name' => 'Lab cream billed on delivery', 'default_code' => 'LAB-CREAM', 'list_price' => 50, 'standard_price' => 20, ...$kept, 'invoice_policy' => 'delivery', 'taxes_id' => $taxes('north.sale.included'), 'supplier_taxes_id' => $taxes('north.purchase.excluded')]);
        $shipping = $this->in('north', 'product.product', ['name' => 'Lab shipping fee', 'default_code' => 'LAB-SHIP', ...$service, 'list_price' => 5, 'invoice_policy' => 'order', 'taxes_id' => $taxes(), 'supplier_taxes_id' => $taxes()]);
        $dropship = $this->in('north', 'product.product', [
            'name' => 'Lab perfume sent by the supplier', 'default_code' => 'LAB-DROP', 'list_price' => 100, 'standard_price' => 60, ...$kept, 'invoice_policy' => 'order', 'taxes_id' => $taxes(), 'supplier_taxes_id' => $taxes(),
            'route_ids' => [[6, 0, [$this->named('stock.route', 'Dropship')]]], 'seller_ids' => [[0, 0, ['partner_id' => $supplier, 'price' => 60, 'company_id' => $this->companies['north']]]],
        ]);
        foreach (['north', 'gulf'] as $key) {
            foreach ([...$variants, $cream] as $product) {
                $this->db->add('stock.quant', ['product_id' => $product, 'location_id' => $this->db->value('stock.warehouse', $this->warehouses[$key], 'lot_stock_id'), 'quantity' => 10.0, 'reserved_quantity' => 0.0, 'in_date' => $this->db->stamp()]);
            }
        }
        $expense = $this->make('product.product', ['name' => 'Communication', 'default_code' => 'COMM', ...$service, 'can_be_expensed' => true, 'list_price' => 1, 'taxes_id' => $taxes(), 'supplier_taxes_id' => $taxes()]);

        return ['lipstick' => $lipstick, 'lipstick_variants' => $variants, 'cream' => $cream, 'shipping' => $shipping, 'dropship' => $dropship, 'expense' => $expense];
    }

    /** @param list<string> $companies @return array{id: int, login: string, key: string} */
    private function person(string $login, string $name, array $companies): array
    {
        $own = array_map(fn (string $key): int => $this->companies[$key], $companies);
        $partner = $this->make('res.partner', ['name' => $name, 'email' => "{$login}@lab.invalid"]);
        $user = $this->db->add('res.users', ['login' => $login, 'name' => $name, 'active' => true, 'partner_id' => $partner, 'company_id' => $own[0], 'company_ids' => $own]);

        return ['id' => $user, 'login' => $login, 'key' => "key-of-{$login}-in-the-simulator"];
    }
}
