# Writes what the simulator of the tests must look like: the fields of the models the shops touch and the rights of the lab's users, as this release has them.
# Run by `lab.sh shape <release>` inside `odoo-bin shell`, which gives `env`.
import inspect
import json
import os
import re

MODELS = '''res.company res.currency res.currency.rate res.country res.country.state res.lang res.users res.partner res.partner.category res.partner.bank uom.uom ir.attachment
product.category product.template product.product product.attribute product.attribute.value product.template.attribute.line product.template.attribute.value product.pricelist
product.pricelist.item product.supplierinfo product.tag product.image product.packaging product.barcode
stock.warehouse stock.location stock.route stock.rule stock.picking.type stock.picking stock.move stock.move.line stock.quant stock.lot stock.package stock.quant.package stock.scrap
stock.return.picking stock.return.picking.line stock.backorder.confirmation stock.valuation.layer stock.landed.cost stock.warehouse.orderpoint
sale.order sale.order.line sale.advance.payment.inv sale.order.cancel crm.team utm.source utm.medium utm.campaign
purchase.order purchase.order.line
account.account account.journal account.tax account.tax.group account.tax.repartition.line account.fiscal.position account.payment.term account.move account.move.line account.move.reversal
account.payment account.payment.register account.payment.method.line account.partial.reconcile account.full.reconcile account.bank.statement account.bank.statement.line account.incoterms
account.debit.note account.analytic.plan account.analytic.account account.analytic.line
hr.employee hr.expense hr.expense.sheet hr.expense.post.wizard ir.module.module'''.split()
NOISE = ('activity_', 'message_', 'rating_', 'website_message', 'has_message', 'my_activity', 'image_', 'avatar_', 'l10n_', 'peppol', 'is_peppol', 'signup', 'im_status', 'access_url', 'access_warning')

# Fields that hold a secret or a passport are no business of the shop's, and their names alone stop the leak guard. The list of time zones is only long.
LEFT_OUT = re.compile('pass(?!ed)|secret|token|api_?key|credential|^tz$')

fields, rights = {}, {}
for model in MODELS:
    if model not in env:
        continue
    fields[model] = {}
    for name, field in sorted(env[model]._fields.items()):
        if name.startswith(NOISE) and name not in ('image_1920',):
            continue
        if LEFT_OUT.search(name) or 'token' in str(field.related):
            continue
        kind = field.type
        if field.type in ('many2one', 'one2many', 'many2many'):
            kind += ':' + field.comodel_name
        if field.type == 'one2many':
            kind += ':' + (field.inverse_name or '')
        if field.type == 'selection':
            try:
                kind += ':' + '|'.join(str(value) for value, _ in field._description_selection(env))
            except Exception:
                kind += ':'
        # `*` is worked out by Odoo, `!` is asked for, `@` differs from company to company.
        kind += '*' if field.compute and not field.related else ''
        kind += '~' + '.'.join(field.related.split('.') if isinstance(field.related, str) else field.related) if field.related else ''
        kind += '!' if field.required else ''
        kind += '@' if field.company_dependent else ''
        fields[model][name] = kind
for login in ('shop', 'catalogue', 'reader'):
    user = env['res.users'].search([('login', '=', login)])
    rights[login] = {}
    for model in fields:
        records = env[model].with_user(user)
        may = ''.join(letter for letter, operation in (('c', 'create'), ('r', 'read'), ('w', 'write'), ('d', 'unlink'))
                      if (records.has_access(operation) if hasattr(records, 'has_access') else records.check_access_rights(operation, raise_exception=False)))
        rights[login][model] = may



def methods_of(model):
    """What may be called from outside, with the names of its arguments; `=` in front of those that take no ids."""
    known = {}
    for name in dir(type(env[model])):
        method = None if name.startswith('_') else getattr(type(env[model]), name, None)
        if not inspect.isfunction(method) or getattr(method, '_api_private', False):
            continue
        without_ids = getattr(method, '_api_model', False) or getattr(method, '_api', None) in ('model', 'model_create') or name == 'browse'
        known[name] = ('=' if without_ids else '') + ','.join(list(inspect.signature(method).parameters)[1:])
    return known


methods = {model: methods_of(model) for model in fields}
everywhere = {name: written for name, written in methods['uom.uom'].items() if all(methods[model].get(name) == written for model in fields)}
methods = {'*': everywhere, **{model: {name: written for name, written in known.items() if name not in everywhere} for model, known in methods.items()}}
names = {model: env['ir.model']._get(model).name for model in fields}
orders = {model: env[model]._order for model in fields}


def written(part):
    return '{\n' + ',\n'.join(f'{json.dumps(name)}: {json.dumps(value, separators=(",", ":"), ensure_ascii=False)}' for name, value in part.items()) + '\n}'


with open(os.environ['ODOO_LAB_SHAPE'], 'w') as file:
    file.write('{"fields": ' + written(fields) + ', "rights": ' + written(rights) + ', "methods": ' + written(methods) + ', "names": ' + written(names) + ', "orders": ' + written(orders) + '}\n')
print('written')
