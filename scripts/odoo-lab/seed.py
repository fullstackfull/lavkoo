# Invented companies, goods and people for the lab. Run by lab.sh inside `odoo-bin shell`, which gives `env`.
# Every name, rate and price here is made up: no rate stands for the tax of a country.
import json
import os

release = env['ir.module.module'].sudo().search([('name', '=', 'base')]).latest_version
major = int(release.split('.')[0])
env = env(context=dict(env.context, tracking_disable=True, lang='en_US'))
ref = env.ref


def fields_of(model, values):
    """Only the fields this release has: three releases are filled by one script."""
    known = env[model]._fields
    return {name: value for name, value in values.items() if name in known}


for code in ('SAR', 'KWD', 'AED', 'USD'):
    env['res.currency'].with_context(active_test=False).search([('name', '=', code)]).active = True

companies = {}
for key, name, country, currency in (
        ('north', 'Lab North Trading', 'base.sa', 'SAR'),
        ('gulf', 'Lab Gulf Three Decimals', 'base.kw', 'KWD'),
        ('east', 'Lab East Hidden', 'base.ae', 'AED')):
    companies[key] = env['res.company'].create({
        'name': name, 'country_id': ref(country).id,
        'currency_id': env['res.currency'].search([('name', '=', currency)]).id,
    })
env.user.write({'company_ids': [(4, company.id) for company in companies.values()]})
env['res.lang']._activate_lang('ar_001')

for company in companies.values():
    currency = company.currency_id
    env['account.chart.template'].with_company(company).try_loading('generic_coa', company=company, install_demo=False)
    # The general chart brings the dollar with it, whatever the company counted in before.
    company.currency_id = currency

taxes = {}
for key, company in companies.items():
    env_of = env(context=dict(env.context, allowed_company_ids=[company.id]))
    env_of['account.tax'].search([('company_id', '=', company.id)]).write({'active': False})
    for use in ('sale', 'purchase'):
        for name, included in (('excluded', False), ('included', True)):
            values = {
                'name': f'Lab invented 10% {name}', 'amount': 10, 'amount_type': 'percent', 'type_tax_use': use,
                'company_id': company.id, 'country_id': company.account_fiscal_country_id.id,
            }
            if 'price_include_override' in env['account.tax']._fields:
                values['price_include_override'] = 'tax_included' if included else 'tax_excluded'
            else:
                values['price_include'] = included
            taxes[f'{key}.{use}.{name}'] = env_of['account.tax'].create(values).id
    company.account_sale_tax_id = taxes[f'{key}.sale.excluded']
    company.account_purchase_tax_id = taxes[f'{key}.purchase.excluded']

# 17.0 makes a warehouse with every company; from 18.0 on it does so only while Odoo runs its own tests, and somebody has to make one.
warehouses = {
    key: env['stock.warehouse'].search([('company_id', '=', company.id)], limit=1)
    or env['stock.warehouse'].create({'name': company.name, 'code': f'L{key[0].upper()}', 'company_id': company.id})
    for key, company in companies.items()
}
second = env['stock.warehouse'].create({'name': 'Lab North Second', 'code': 'LN2', 'company_id': companies['north'].id})

colour = env['product.attribute'].create({'name': 'Lab colour', 'value_ids': [(0, 0, {'name': 'Red'}), (0, 0, {'name': 'Blue'})]})
kept = {'is_storable': True, 'type': 'consu'} if 'is_storable' in env['product.template']._fields else {'detailed_type': 'product'}
north = env(context=dict(env.context, allowed_company_ids=[companies['north'].id]))
lipstick = north['product.template'].create({
    'name': 'Lab lipstick', 'list_price': 100, **kept, 'invoice_policy': 'order',
    'taxes_id': [(6, 0, [taxes['north.sale.excluded'], taxes['gulf.sale.excluded']])],
    'supplier_taxes_id': [(6, 0, [taxes['north.purchase.excluded'], taxes['gulf.purchase.excluded']])],
    'attribute_line_ids': [(0, 0, {'attribute_id': colour.id, 'value_ids': [(6, 0, colour.value_ids.ids)]})],
})
for number, variant in enumerate(lipstick.product_variant_ids, start=1):
    variant.write({'default_code': f'LAB-LIP-{number}', 'barcode': f'299000000000{number}'})
    for key, cost in (('north', 60), ('gulf', 6.125)):
        variant.with_company(companies[key]).standard_price = cost
delivered = north['product.product'].create({
    'name': 'Lab cream billed on delivery', 'default_code': 'LAB-CREAM', 'list_price': 50, 'standard_price': 20, **kept, 'invoice_policy': 'delivery',
    'taxes_id': [(6, 0, [taxes['north.sale.included']])], 'supplier_taxes_id': [(6, 0, [taxes['north.purchase.excluded']])],
})
service = north['product.product'].create({
    'name': 'Lab shipping fee', 'default_code': 'LAB-SHIP', 'type': 'service', 'list_price': 5, 'invoice_policy': 'order',
    'taxes_id': [(6, 0, [])], 'supplier_taxes_id': [(6, 0, [])],
})

partners = env['res.partner']
customer = partners.create({'name': 'Lab customer', 'email': 'customer@lab.invalid', 'ref': 'LAB-CUSTOMER'})
supplier = partners.create({'name': 'Lab supplier that ships', 'email': 'supplier@lab.invalid', 'ref': 'LAB-SUPPLIER', 'supplier_rank': 1})

dropship = ref('stock_dropshipping.route_drop_shipping')
direct = north['product.product'].create({
    'name': 'Lab perfume sent by the supplier', 'default_code': 'LAB-DROP', 'list_price': 100, 'standard_price': 60, **kept, 'invoice_policy': 'order',
    'taxes_id': [(6, 0, [])], 'supplier_taxes_id': [(6, 0, [])],
    'route_ids': [(6, 0, [dropship.id])],
    'seller_ids': [(0, 0, {'partner_id': supplier.id, 'price': 60, 'company_id': companies['north'].id})],
})

for key in ('north', 'gulf'):
    env_of = env(context=dict(env.context, allowed_company_ids=[companies[key].id]))
    for product in list(lipstick.product_variant_ids) + [delivered]:
        env_of['stock.quant'].with_context(inventory_mode=True).create({
            'product_id': product.id, 'location_id': warehouses[key].lot_stock_id.id, 'inventory_quantity': 10,
        }).action_apply_inventory()

expense = env['product.product'].search([('can_be_expensed', '=', True)], limit=1) or env['product.product'].create({
    'name': 'Lab expense', 'type': 'service', 'can_be_expensed': True, 'default_code': 'LAB-EXP'})


def groups(*names):
    return [(6, 0, [ref(name).id for name in names if env.ref(name, raise_if_not_found=False)])]


group_field = 'group_ids' if 'group_ids' in env['res.users']._fields else 'groups_id'
people = {}
for login, name, own, seen, rights in (
        ('shop', 'Lab integration', 'north', ('north', 'gulf'), (
            'base.group_user', 'base.group_partner_manager', 'sales_team.group_sale_salesman_all_leads', 'stock.group_stock_user',
            'purchase.group_purchase_user', 'account.group_account_invoice')),
        ('catalogue', 'Lab integration that may keep goods', 'north', ('north', 'gulf'), (
            'base.group_user', 'base.group_partner_manager', 'sales_team.group_sale_manager', 'stock.group_stock_manager',
            'purchase.group_purchase_manager', 'account.group_account_manager', 'account.group_account_user', 'product.group_product_manager', 'hr_expense.group_hr_expense_manager', 'analytic.group_analytic_accounting')),
        ('reader', 'Lab reader of one company', 'north', ('north',), ('base.group_user', 'stock.group_stock_user'))):
    user = env['res.users'].with_context(no_reset_password=True).create({
        'name': name, 'login': login, 'email': f'{login}@lab.invalid', 'company_id': companies[own].id,
        'company_ids': [(6, 0, [companies[key].id for key in seen])], group_field: groups(*rights),
    })
    arguments = ['rpc', f'lab {login}'] + ([None] if major >= 18 else [])
    maker = env['res.users.apikeys'].with_user(user)
    people[login] = {'id': user.id, 'login': login, 'key': (maker.sudo() if major >= 18 else maker)._generate(*arguments)}

plan = env['account.analytic.plan'].create({'name': 'Lab shops'})
shops = [env['account.analytic.account'].create({'name': name, 'plan_id': plan.id, 'company_id': companies['north'].id}).id for name in ('Lab shop one', 'Lab shop two')]
# The books of the first company are closed up to here, so that a document of an earlier day can be tried.
companies['north'].fiscalyear_lock_date = '2026-06-30'

employee = env['hr.employee'].create({'name': 'Lab employee', 'company_id': companies['north'].id, 'user_id': people['catalogue']['id']})

env.cr.commit()
known = {
    'users': people,
    'companies': {key: company.id for key, company in companies.items()},
    'warehouses': {**{key: warehouse.id for key, warehouse in warehouses.items()}, 'north_second': second.id},
    'stock_locations': {key: warehouse.lot_stock_id.id for key, warehouse in warehouses.items()},
    'taxes': taxes,
    'products': {'lipstick': lipstick.id, 'lipstick_variants': lipstick.product_variant_ids.ids, 'cream': delivered.id, 'shipping': service.id, 'dropship': direct.id, 'expense': expense.id},
    'partners': {'customer': customer.id, 'supplier': supplier.id},
    'employee': employee.id,
    'analytic': shops,
    'closed_until': '2026-06-30',
}
with open(os.environ['ODOO_LAB_KEYS'], 'w') as file:
    json.dump(known, file, indent=2)
print('written')
