# Asks a running lab what this release does, over the interfaces a shop has, and prints question and answer.
# Run by `lab.sh prove <release>` after `lab.sh reset <release>`. Nothing here is read from documentation: every line was answered by the server.
import json
import sys
import threading
import time

from odoo_calls import Json2, Refused, XmlRpc, http

keys = json.load(open(sys.argv[1]))
base, database, release = sys.argv[2:5]
major = int(release.split('.')[0])
only = set(sys.argv[5:])
Way = Json2 if major >= 19 else XmlRpc
shop = Way(base, database, keys['users']['shop'])
chief = Way(base, database, keys['users']['catalogue'])
reader = Way(base, database, keys['users']['reader'])
NORTH, GULF, EAST = (keys['companies'][name] for name in ('north', 'gulf', 'east'))
in_north, in_gulf = {'allowed_company_ids': [NORTH]}, {'allowed_company_ids': [GULF]}
RED, BLUE = keys['products']['lipstick_variants']
CUSTOMER, SUPPLIER = keys['partners']['customer'], keys['partners']['supplier']
answers = []
# Where the lab stands on this machine is nobody's business in the page.
source_of_the_lab = sys.argv[1].split('/state/')[0]


def short(value):
    if isinstance(value, Refused):
        said = value.said
        words = said.get('message', '') if isinstance(said, dict) else str(said).strip().split('\n')[-1] if 'Traceback' in str(said) else str(said)
        kind = f" {said['name']}" if isinstance(said, dict) and 'name' in said else ''
        return f'REFUSED {value.status}{kind}: ' + ' '.join(words.split())[:260]
    return json.dumps(value, ensure_ascii=False, default=str)


def tell(topic, question, ask):
    try:
        value = ask() if callable(ask) else ask
    except Refused as refused:
        value = refused
    answers.append((topic, question, value if isinstance(value, str) and value[:3].isdigit() else short(value)))
    return value


def create_many(way, model, rows, context=None):
    # JSON-2 names the argument; XML-RPC of 17.0 and 18.0 takes it by its place, which is where `call` puts the ids.
    if way.name == 'json2':
        return way.call(model, 'create', context=context, vals_list=rows)
    return way.call(model, 'create', ids=rows, context=context)


def create(way, model, values, context=None):
    return create_many(way, model, [values], context)[0]


def change(way, model, ids, values, context=None):
    # The name of the argument differs from model to model before 19.0 (`sale.order.line` calls it `values`), so XML-RPC gives it by its place.
    if way.name == 'json2':
        return way.call(model, 'write', ids=ids, context=context, vals=values)
    status, _, text = way.raw(model, 'write', [ids, values], {'context': context or {}})
    return way.read(status, text)


def look(way, model, where, fields, context=None, **more):
    return way.call(model, 'search_read', context=context, domain=where, fields=fields, **more)


def one(way, model, number, fields, context=None):
    return look(way, model, [['id', '=', number]], fields, {**(context or {}), 'active_test': False})[0]


def has(way, model, field):
    return field in way.call(model, 'fields_get', attributes=['type'])


def plain_order(way, lines, context=None, **more):
    return create(way, 'sale.order', {'partner_id': CUSTOMER, 'order_line': [[0, 0, line] for line in lines], **more}, context)


def invoice_values(company=NORTH, amount=100, tax='north.sale.excluded', quantity=2, reference='LAB-INV', kind='out_invoice', partner=CUSTOMER):
    return {'move_type': kind, 'partner_id': partner, 'company_id': company, 'ref': reference, 'invoice_date': '2026-12-30',
            'invoice_line_ids': [[0, 0, {'name': 'Lab line', 'quantity': quantity, 'price_unit': amount, 'tax_ids': [[6, 0, [keys['taxes'][tax]]]]}]]}


MOVE = ['name', 'state', 'ref', 'amount_untaxed', 'amount_tax', 'amount_total', 'amount_residual', 'payment_state', 'currency_id']


def failures():
    topic = 'What a refused call leaves behind'
    tell(topic, 'Two contacts in one `create`, the second with a country that is not there: the answer', lambda: create_many(shop, 'res.partner', [{'name': 'Half one', 'ref': 'LAB-HALF'}, {'name': 'Half two', 'ref': 'LAB-HALF', 'country_id': 999999}]))
    tell(topic, '… and how many of the two are there', lambda: shop.call('res.partner', 'search_count', domain=[['ref', '=', 'LAB-HALF']]))
    order = plain_order(shop, [{'product_id': RED, 'product_uom_qty': 1}], in_north, client_order_ref='LAB-TWO-CALLS')
    tell(topic, 'An order made by one call, then a second call refused: is the order still there', lambda: (_refused(lambda: change(shop, 'sale.order', [order], {'partner_id': 999999})), shop.call('sale.order', 'search_count', domain=[['client_order_ref', '=', 'LAB-TWO-CALLS']]))[1])
    tell(topic, 'A field that is not in the model, in `create`', lambda: create(shop, 'res.partner', {'name': 'x', 'no_such_field': 1}))
    tell(topic, 'A field that is not in the model, in a read', lambda: look(shop, 'res.partner', [], ['no_such_field'], limit=1))
    tell(topic, 'Reading an id that does not exist, through `read`', lambda: shop.call('res.partner', 'read', ids=[999999], fields=['name']))
    tell(topic, 'Writing to an id that does not exist', lambda: change(shop, 'res.partner', [999999], {'name': 'x'}))
    if major < 19:
        tell(topic, 'A method that gives nothing back (`button_draft`): the answer', lambda: shop.call('account.move', 'button_draft', ids=[_cancelled_draft()]))
        tell(topic, '… and what became of the invoice: the fault came after the work was kept', lambda: look(shop, 'account.move', [['ref', '=', 'LAB-NOTHING-BACK']], ['state']))
    tell(topic, 'The client goes away before the answer: the contact is there afterwards', _lost_answer)


def _cancelled_draft():
    bill = create(shop, 'account.move', invoice_values(reference='LAB-NOTHING-BACK'), in_north)
    shop.call('account.move', 'action_post', ids=[bill])
    return bill


def _refused(ask):
    try:
        ask()
    except Refused:
        return True
    return False


def _lost_answer():
    import http.client
    import socket
    import xmlrpc.client as wire
    host, port = base.replace('http://', '').split(':')
    values = [{'name': 'Lost answer', 'ref': 'LAB-LOST'}]
    if major >= 19:
        path, body, kind = '/json/2/res.partner/create', json.dumps({'vals_list': values}).encode(), 'application/json'
    else:
        path, kind = '/xmlrpc/2/object', 'text/xml'
        body = wire.dumps((database, shop.user['id'], shop.user['key'], 'res.partner', 'create', [values], {}), 'execute_kw').encode()
    connection = http.client.HTTPConnection(host, int(port))
    connection.request('POST', path, body, {'Content-Type': kind, 'Authorization': f"bearer {shop.user['key']}", 'X-Odoo-Database': database})
    connection.sock.shutdown(socket.SHUT_RDWR)
    connection.close()
    time.sleep(2)
    return shop.call('res.partner', 'search_count', domain=[['ref', '=', 'LAB-LOST']])


def invoices():
    topic = 'Invoices, credit notes and payments'
    bill = tell(topic, 'A draft invoice made by hand, 2 × 100 with an invented tax of 10%: its id', lambda: create(shop, 'account.move', invoice_values(), in_north))
    tell(topic, '… as a draft', lambda: one(shop, 'account.move', bill, MOVE))
    tell(topic, '`action_post` answers', lambda: shop.call('account.move', 'action_post', ids=[bill], context=in_north))
    tell(topic, '… after it', lambda: one(shop, 'account.move', bill, MOVE))
    tell(topic, '`action_post` a second time', lambda: shop.call('account.move', 'action_post', ids=[bill], context=in_north))
    tell(topic, 'Writing `state` = posted on a draft, without `action_post`', lambda: _write_state())
    tell(topic, 'Changing the amount of a posted invoice', lambda: change(shop, 'account.move', [bill], {'invoice_line_ids': [[1, one(shop, 'account.move', bill, ['invoice_line_ids'])['invoice_line_ids'][0], {'price_unit': 90}]]}))
    tell(topic, 'Changing `ref` of a posted invoice', lambda: (change(shop, 'account.move', [bill], {'ref': 'LAB-INV-CHANGED'}), one(shop, 'account.move', bill, ['ref'])['ref']))
    tell(topic, 'Deleting a posted invoice', lambda: shop.call('account.move', 'unlink', ids=[bill]))
    tell(topic, 'The integration user (Billing) resets it to draft', lambda: (shop.call('account.move', 'button_draft', ids=[bill]), one(shop, 'account.move', bill, ['state', 'name'])))
    tell(topic, '… and posts it again: does it keep its number', lambda: (shop.call('account.move', 'action_post', ids=[bill]), one(shop, 'account.move', bill, ['state', 'name'])))

    tell(topic, 'Payment of 70 through `account.payment.register`: the wizard', lambda: _pay(bill, 70, 'LAB-PAY-1'))
    tell(topic, '… the invoice then', lambda: one(shop, 'account.move', bill, MOVE))
    paid = tell(topic, '… the payment then', lambda: look(shop, 'account.payment', [['memo' if has(shop, 'account.payment', 'memo') else 'ref', '=', 'LAB-PAY-1']], ['name', 'state', 'amount', 'is_reconciled', 'is_matched', 'move_id', 'payment_type', 'partner_type']))
    tell(topic, 'The rest, 150', lambda: _pay(bill, 150, 'LAB-PAY-2'))
    tell(topic, '… the invoice then', lambda: one(shop, 'account.move', bill, MOVE))
    tell(topic, 'A third payment of 10 on an invoice with nothing open', lambda: _pay(bill, 10, 'LAB-PAY-3'))
    tell(topic, 'The same payment memo registered twice: how many payments have it', lambda: _same_memo_twice())
    tell(topic, 'Fields of `account.payment` that hold a reference of ours', lambda: sorted(name for name in shop.call('account.payment', 'fields_get', attributes=['type']) if name in ('ref', 'memo', 'payment_reference', 'name')))

    returned = tell(topic, 'A credit note for half, through `account.move.reversal`', lambda: _reverse(bill))
    tell(topic, '… what it made', lambda: look(shop, 'account.move', [['reversed_entry_id', '=', bill]], [*MOVE, 'move_type', 'reversed_entry_id', 'invoice_origin']))
    second = create(shop, 'account.move', invoice_values(reference='LAB-INV-CN'), in_north)
    shop.call('account.move', 'action_post', ids=[second])
    note = tell(topic, 'A credit note made by hand with `reversed_entry_id`, 1 of the 2 pieces, posted', lambda: _note_by_hand(second))
    tell(topic, '… the note', lambda: one(shop, 'account.move', note, [*MOVE, 'move_type', 'reversed_entry_id']))
    tell(topic, '… the invoice: is it settled against the note by itself', lambda: one(shop, 'account.move', second, MOVE))
    tell(topic, '… after `js_assign_outstanding_line` with the open line of the note', lambda: _assign(second, note))
    tell(topic, '… the same, but the note names the invoice only in `invoice_origin`', lambda: _note_without_tie())

    included = create(shop, 'account.move', invoice_values(amount=110, quantity=1, tax='north.sale.included', reference='LAB-INCL'), in_north)
    tell(topic, 'One piece at 110 with the 10% included', lambda: one(shop, 'account.move', included, MOVE))
    three = create(shop, 'account.move', invoice_values(company=GULF, amount=1.235, quantity=3, tax='gulf.sale.excluded', reference='LAB-KWD'), in_gulf)
    tell(topic, 'Three pieces at 1.235 in a currency of three decimals, 10% on top', lambda: one(shop, 'account.move', three, MOVE))
    tell(topic, '… the price as the line kept it (`Product Price` decides its decimals)', lambda: look(shop, 'account.move.line', [['move_id', '=', three], ['display_type', '=', 'product']], ['price_unit', 'price_subtotal', 'price_total']))
    locked = create(shop, 'account.move', {**invoice_values(kind='in_invoice', partner=SUPPLIER, reference='LAB-BILL-1', tax='north.purchase.excluded', quantity=1, amount=60)}, in_north)
    tell(topic, 'A supplier bill posted', lambda: (shop.call('account.move', 'action_post', ids=[locked]), one(shop, 'account.move', locked, MOVE)))
    again = create(shop, 'account.move', {**invoice_values(kind='in_invoice', partner=SUPPLIER, reference='LAB-BILL-1', tax='north.purchase.excluded', quantity=1, amount=60)}, in_north)
    tell(topic, 'A second supplier bill with the same reference of the supplier: made as a draft (yes), posted', lambda: shop.call('account.move', 'action_post', ids=[again]))
    typed = invoice_values(reference='LAB-TEXT', company=GULF, tax='gulf.sale.excluded')
    typed['invoice_line_ids'][0][2].update({'price_unit': '1.235', 'quantity': '3'})
    tell(topic, 'Amounts sent as text (`"1.235"`): taken as the same figures', lambda: one(shop, 'account.move', create(shop, 'account.move', typed, in_gulf), ['amount_untaxed', 'amount_tax', 'amount_total']))
    tell(topic, f"A supplier bill of 15 June when the books are closed until {keys['closed_until']}: posted, its two dates", _in_a_closed_period)
    tell(topic, 'One bill of 120 shared 75% and 25% through `analytic_distribution` (user with the books): the analytic lines', _shared)
    tell(topic, 'A line of a bank statement (`account.bank.statement.line`) by the billing user', lambda: _bank_line(shop))
    tell(topic, '… by the user with the books: what it makes', lambda: _bank_line(chief))
    tell(topic, '… set against a payment that is waiting, with `reconcile`', _bank_line_meets_payment)
    dinars = {row['name']: row['id'] for row in look(shop, 'res.currency', [['name', 'in', ['SAR', 'KWD']]], ['name'])}
    for words, more in (
        ('with no foreign currency', {}), ('of 58.125 KWD', {'foreign_currency_id': dinars['KWD'], 'amount_currency': 58.125}),
        ('with the currency of the bank itself as the foreign one', {'foreign_currency_id': dinars['SAR'], 'amount_currency': 720}), ('with a foreign amount and no currency', {'amount_currency': 5}),
    ):
        tell(topic, f'A bank line of 720 SAR {words}, made by the user with the books and read by the billing user', lambda: _bank_line_in(more))
    empty = {**invoice_values(kind='in_invoice', partner=SUPPLIER, reference='LAB-BILL-2', tax='north.purchase.excluded')}
    empty.pop('invoice_date')
    nodate = create(shop, 'account.move', empty, in_north)
    tell(topic, 'A supplier bill without `invoice_date`, posted', lambda: shop.call('account.move', 'action_post', ids=[nodate]))


def _in_a_closed_period():
    values = {**invoice_values(kind='in_invoice', partner=SUPPLIER, reference='LAB-LATE', tax='north.purchase.excluded'), 'invoice_date': '2026-06-15'}
    late = create(shop, 'account.move', values, in_north)
    shop.call('account.move', 'action_post', ids=[late])
    return one(shop, 'account.move', late, ['state', 'invoice_date', 'date'])


def _shared():
    values = invoice_values(kind='in_invoice', partner=SUPPLIER, reference='LAB-SHARED', tax='north.purchase.excluded', quantity=1, amount=120)
    values['invoice_line_ids'][0][2].update({'tax_ids': [[6, 0, []]], 'analytic_distribution': {str(keys['analytic'][0]): 75, str(keys['analytic'][1]): 25}})
    bill = create(chief, 'account.move', values, in_north)
    chief.call('account.move', 'action_post', ids=[bill])
    return look(chief, 'account.analytic.line', [['move_line_id.move_id', '=', bill]], ['account_id', 'x_plan2_id', 'amount', 'name'], order='id')


def _bank_line(way, amount=720, words='LAB-BANK-1'):
    journal = look(way, 'account.journal', [['type', '=', 'bank'], ['company_id', '=', NORTH]], ['name'], in_north, limit=1)[0]['id']
    line = create(way, 'account.bank.statement.line', {'journal_id': journal, 'date': '2026-12-30', 'amount': amount, 'payment_ref': words}, in_north)
    row = one(way, 'account.bank.statement.line', line, ['move_id', 'is_reconciled', 'amount_residual'])
    return {'line': line, 'is_reconciled': row['is_reconciled'], 'amount_residual': row['amount_residual'], 'entry': one(way, 'account.move', row['move_id'][0], ['name', 'state', 'amount_total']), 'its lines': _lines_of(row['move_id'][0])}


def _bank_line_in(more):
    journal = look(shop, 'account.journal', [['type', '=', 'bank'], ['company_id', '=', NORTH]], ['name'], in_north, limit=1)[0]['id']
    line = create(chief, 'account.bank.statement.line', {'journal_id': journal, 'date': '2026-12-30', 'amount': 720, 'payment_ref': 'LAB-BANK-3', **more}, in_north)
    row = one(shop, 'account.bank.statement.line', line, ['amount', 'currency_id', 'foreign_currency_id', 'amount_currency', 'amount_residual', 'state'])
    return {name: value for name, value in row.items() if name != 'id'}


def _bank_line_meets_payment():
    bill = create(chief, 'account.move', invoice_values(reference='LAB-BANKED', quantity=1), in_north)
    chief.call('account.move', 'action_post', ids=[bill])
    _pay(bill, 110, 'LAB-BANKED-PAY')
    field = 'memo' if has(chief, 'account.payment', 'memo') else 'ref'
    payment = look(chief, 'account.payment', [[field, '=', 'LAB-BANKED-PAY']], ['move_id'])[0]
    waiting = look(chief, 'account.move.line', [['move_id', '=', payment['move_id'][0]], ['debit', '>', 0]], ['account_id'])[0]
    line = _bank_line(chief, 110, 'LAB-BANK-2')['line']
    entry = one(chief, 'account.bank.statement.line', line, ['move_id'])['move_id'][0]
    open_side = look(chief, 'account.move.line', [['move_id', '=', entry], ['credit', '>', 0]], ['account_id'])[0]
    chief.call('account.move', 'button_draft', ids=[entry]) if major >= 19 else _despite_nothing(lambda: chief.call('account.move', 'button_draft', ids=[entry]))
    change(chief, 'account.move.line', [open_side['id']], {'account_id': waiting['account_id'][0]})
    chief.call('account.move', 'action_post', ids=[entry])
    _despite_nothing(lambda: chief.call('account.move.line', 'reconcile', ids=[open_side['id'], waiting['id']]))
    return {'open side was on': open_side['account_id'][1], 'payment waited on': waiting['account_id'][1], 'line': one(chief, 'account.bank.statement.line', line, ['is_reconciled', 'amount_residual']),
            'payment': one(chief, 'account.payment', payment['id'], ['state', 'is_matched']), 'invoice': one(chief, 'account.move', bill, ['payment_state'])}


def _despite_nothing(ask):
    try:
        return ask()
    except Refused as refused:
        if 'cannot marshal None' not in str(refused.said):
            raise
        return None


def _write_state():
    draft = create(shop, 'account.move', invoice_values(reference='LAB-STATE'), in_north)
    change(shop, 'account.move', [draft], {'state': 'posted'})
    return one(shop, 'account.move', draft, ['state', 'name'])


def _pay(bill, amount, memo):
    context = {**in_north, 'active_model': 'account.move', 'active_ids': [bill]}
    wizard = create(shop, 'account.payment.register', {'amount': amount, 'payment_date': '2026-12-30', 'communication': memo}, context)
    return shop.call('account.payment.register', 'action_create_payments', ids=[wizard], context=context)


def _same_memo_twice():
    field = 'memo' if has(shop, 'account.payment', 'memo') else 'ref'
    for _ in range(2):
        bill = create(shop, 'account.move', invoice_values(reference='LAB-TWICE'), in_north)
        shop.call('account.move', 'action_post', ids=[bill])
        _pay(bill, 5, 'LAB-SAME-MEMO')
    return shop.call('account.payment', 'search_count', domain=[[field, '=', 'LAB-SAME-MEMO']])


def _reverse(bill):
    context = {**in_north, 'active_model': 'account.move', 'active_ids': [bill]}
    journal = one(shop, 'account.move', bill, ['journal_id'])['journal_id'][0]
    wizard = create(shop, 'account.move.reversal', {'reason': 'LAB-REV-1', 'date': '2026-12-30', 'journal_id': journal}, context)
    return shop.call('account.move.reversal', 'refund_moves' if major >= 17 else 'reverse_moves', ids=[wizard], context=context)


def _note_by_hand(bill):
    note = create(shop, 'account.move', {**invoice_values(kind='out_refund', quantity=1, reference='LAB-CN'), 'reversed_entry_id': bill}, in_north)
    shop.call('account.move', 'action_post', ids=[note])
    return note


def _assign(bill, note):
    line = look(shop, 'account.move.line', [['move_id', '=', note], ['account_id.account_type', '=', 'asset_receivable']], ['amount_residual', 'reconciled'])[0]
    if not line['reconciled']:
        shop.call('account.move', 'js_assign_outstanding_line', ids=[bill], line_id=line['id'])
    return [one(shop, 'account.move', number, ['amount_residual', 'payment_state']) for number in (bill, note)]


def _note_without_tie():
    bill = create(shop, 'account.move', invoice_values(reference='LAB-UNTIED'), in_north)
    shop.call('account.move', 'action_post', ids=[bill])
    note = create(shop, 'account.move', {**invoice_values(kind='out_refund', quantity=1, reference='LAB-UNTIED-CN'), 'invoice_origin': 'LAB-UNTIED'}, in_north)
    shop.call('account.move', 'action_post', ids=[note])
    return [one(shop, 'account.move', number, ['amount_residual', 'payment_state']) for number in (bill, note)]


ORDER = ['name', 'state', 'amount_untaxed', 'amount_tax', 'amount_total', 'invoice_status', 'invoice_ids', 'picking_ids', 'delivery_status']
LINE = ['product_id', 'product_uom_qty', 'qty_delivered', 'qty_invoiced', 'qty_to_invoice']


def quantities(product=RED, company=NORTH):
    place = keys['stock_locations']['north' if company == NORTH else 'gulf']
    where = {'allowed_company_ids': [company], 'location': place}
    kept = look(shop, 'stock.quant', [['product_id', '=', product], ['location_id', '=', place]], ['quantity', 'reserved_quantity'], {'allowed_company_ids': [company]})
    seen = look(shop, 'product.product', [['id', '=', product]], ['qty_available', 'free_qty', 'virtual_available', 'outgoing_qty'], where)[0]
    return {'quant': [(row['quantity'], row['reserved_quantity']) for row in kept], **{name: seen[name] for name in ('qty_available', 'free_qty', 'virtual_available')}}


def orders():
    topic = 'Orders, deliveries and what is made by itself'
    tell(topic, 'Ten pieces on the shelf, before anything', quantities)
    order = plain_order(shop, [{'product_id': RED, 'product_uom_qty': 5, 'price_unit': 100}, {'product_id': keys['products']['shipping'], 'product_uom_qty': 1}], in_north, client_order_ref='LAB-SO-1')
    tell(topic, 'An order of 5 pieces and a shipping fee, as a quotation', lambda: one(shop, 'sale.order', order, ORDER))
    tell(topic, '… stock while it is a quotation', quantities)
    tell(topic, '`action_confirm` answers', lambda: shop.call('sale.order', 'action_confirm', ids=[order], context=in_north))
    tell(topic, '… the order then: a delivery was made, an invoice was not', lambda: one(shop, 'sale.order', order, ORDER))
    tell(topic, '… stock then: reserved at once', quantities)
    tell(topic, '`action_confirm` a second time', lambda: shop.call('sale.order', 'action_confirm', ids=[order], context=in_north))
    picking = one(shop, 'sale.order', order, ['picking_ids'])['picking_ids'][0]
    tell(topic, 'The delivery', lambda: one(shop, 'stock.picking', picking, ['name', 'state', 'origin', 'partner_id', 'move_ids']))
    moves = look(shop, 'stock.move', [['picking_id', '=', picking]], ['product_uom_qty', 'quantity', 'state', 'picked'])
    tell(topic, '… its movement', moves)
    tell(topic, 'Three of the five taken in hand, then `button_validate`', lambda: (change(shop, 'stock.move', [moves[0]['id']], {'quantity': 3, 'picked': True}), shop.call('stock.picking', 'button_validate', ids=[picking], context=in_north))[1])
    tell(topic, '… state of the delivery while the question about the rest is open', lambda: one(shop, 'stock.picking', picking, ['state'])['state'])
    tell(topic, 'The same with the context `skip_backorder`: the rest becomes a second delivery', lambda: shop.call('stock.picking', 'button_validate', ids=[picking], context={**in_north, 'skip_backorder': True}))
    tell(topic, '… the deliveries', lambda: look(shop, 'stock.picking', [['sale_id', '=', order]], ['name', 'state', 'backorder_id'], order='id'))
    tell(topic, '… stock', quantities)
    tell(topic, '… the lines', lambda: look(shop, 'sale.order.line', [['order_id', '=', order]], LINE))
    tell(topic, '… the order', lambda: one(shop, 'sale.order', order, ORDER))
    tell(topic, '`button_validate` on a delivery that is done', lambda: (shop.call('stock.picking', 'button_validate', ids=[picking], context={**in_north, 'skip_backorder': True}), quantities()['qty_available']))
    rest = look(shop, 'stock.picking', [['sale_id', '=', order], ['state', '!=', 'done']], ['id'])[0]['id']
    tell(topic, 'The rest is cancelled with `action_cancel` on the second delivery; stock then', lambda: (shop.call('stock.picking', 'action_cancel', ids=[rest]), quantities())[1])
    tell(topic, 'Cancelling the order after a part was delivered, with `action_cancel`', lambda: (_only_model(shop.call('sale.order', 'action_cancel', ids=[order], context=in_north)), one(shop, 'sale.order', order, ['state'])))
    tell(topic, '… with the context `disable_cancel_warning`', lambda: (shop.call('sale.order', 'action_cancel', ids=[order], context={**in_north, 'disable_cancel_warning': True}), one(shop, 'sale.order', order, ['state'])))
    tell(topic, 'Is there a journal entry for the goods that left (user with the books)', entries_of_value)

    billed = plain_order(shop, [{'product_id': RED, 'product_uom_qty': 2, 'price_unit': 100}, {'product_id': keys['products']['cream'], 'product_uom_qty': 2, 'price_unit': 55}], in_north, client_order_ref='LAB-SO-2')
    shop.call('sale.order', 'action_confirm', ids=[billed], context=in_north)
    tell(topic, 'The invoice of an order, over the wizard `sale.advance.payment.inv`: 2 billed on order, 2 billed on delivery that have not left', lambda: _invoice_order(billed))
    made = one(shop, 'sale.order', billed, ORDER)
    tell(topic, '… the order', made)
    tell(topic, '… its invoice: a draft, with the name of the order in `invoice_origin`', lambda: look(shop, 'account.move', [['id', 'in', made['invoice_ids']]], [*MOVE, 'invoice_origin']))
    tell(topic, 'The wizard a second time, with nothing left to invoice', lambda: _invoice_order(billed))
    tell(topic, 'An invoice made by hand whose lines name the order lines in `sale_line_ids`: does the order count it', lambda: _invoice_tied_by_hand())
    tell(topic, 'Changing the quantity of a confirmed line to 4: does the delivery follow', lambda: _change_confirmed(billed))
    tell(topic, 'Deleting a confirmed order', lambda: shop.call('sale.order', 'unlink', ids=[billed]))
    tell(topic, 'Cancelling an order of which nothing left', lambda: _cancel_whole())
    tell(topic, 'Two orders at the same moment, each for all that is left of one product', _both_want_the_last)
    tell(topic, 'Selling 15 more than there is: confirmed all the same, and the delivery', lambda: _oversell())

    tell(topic, 'A return through `stock.return.picking`, one piece of the three', lambda: _return(picking))
    tell(topic, '… the line of the order then', lambda: look(shop, 'sale.order.line', [['order_id', '=', order], ['product_id', '=', RED]], LINE))
    tell(topic, '… did it make a credit note', lambda: shop.call('account.move', 'search_count', domain=[['move_type', '=', 'out_refund'], ['invoice_origin', 'ilike', one(shop, 'sale.order', order, ['name'])['name']]]))


def _only_model(answer):
    return f"a window of {answer.get('res_model')}, and nothing done" if isinstance(answer, dict) else answer


def _invoice_order(order):
    context = {**in_north, 'active_model': 'sale.order', 'active_ids': [order], 'active_id': order}
    wizard = create(shop, 'sale.advance.payment.inv', {'advance_payment_method': 'delivered', 'sale_order_ids': [[6, 0, [order]]]}, context)
    answer = shop.call('sale.advance.payment.inv', 'create_invoices', ids=[wizard], context=context)
    return {name: answer.get(name) for name in ('res_model', 'res_id', 'type')} if isinstance(answer, dict) else answer


def _invoice_tied_by_hand():
    order = plain_order(shop, [{'product_id': RED, 'product_uom_qty': 2, 'price_unit': 100}], in_north, client_order_ref='LAB-SO-TIED')
    shop.call('sale.order', 'action_confirm', ids=[order], context=in_north)
    line = look(shop, 'sale.order.line', [['order_id', '=', order]], ['id'])[0]['id']
    values = invoice_values(reference='LAB-TIED')
    values['invoice_line_ids'][0][2].update({'product_id': RED, 'sale_line_ids': [[6, 0, [line]]]})
    create(shop, 'account.move', values, in_north)
    return one(shop, 'sale.order', order, ['invoice_status', 'invoice_ids']), look(shop, 'sale.order.line', [['id', '=', line]], LINE)


def _change_confirmed(order):
    line = look(shop, 'sale.order.line', [['order_id', '=', order], ['product_id', '=', RED]], ['id'])[0]['id']
    change(shop, 'sale.order.line', [line], {'product_uom_qty': 4})
    return look(shop, 'stock.move', [['sale_line_id', '=', line]], ['product_uom_qty', 'quantity', 'state'])


def _cancel_whole():
    before = quantities(BLUE)
    order = plain_order(shop, [{'product_id': BLUE, 'product_uom_qty': 1}], in_north)
    shop.call('sale.order', 'action_confirm', ids=[order], context=in_north)
    held = quantities(BLUE)
    answer = shop.call('sale.order', 'action_cancel', ids=[order], context={**in_north, 'disable_cancel_warning': True})
    return {'answer': answer, 'before': before, 'held': held, 'after': quantities(BLUE), 'order': one(shop, 'sale.order', order, ['state']), 'deliveries': look(shop, 'stock.picking', [['sale_id', '=', order]], ['state'])}


def _both_want_the_last():
    free = int(quantities(BLUE)['free_qty'])
    made = [plain_order(shop, [{'product_id': BLUE, 'product_uom_qty': free}], in_north) for _ in range(2)]
    said = {}

    def confirm(order):
        try:
            said[order] = Way(base, database, keys['users']['shop']).call('sale.order', 'action_confirm', ids=[order], context=in_north)
        except Refused as refused:
            said[order] = short(refused)
    threads = [threading.Thread(target=confirm, args=(order,)) for order in made]
    [thread.start() for thread in threads]
    [thread.join() for thread in threads]
    result = {'answers': list(said.values()), 'orders': [row['state'] for row in look(shop, 'sale.order', [['id', 'in', made]], ['state'])],
              'moves': [(row['state'], row['product_uom_qty'], row['quantity']) for row in look(shop, 'stock.move', [['picking_id.sale_id', 'in', made]], ['state', 'product_uom_qty', 'quantity'], order='id')], 'stock': quantities(BLUE)}
    shop.call('sale.order', 'action_cancel', ids=made, context={**in_north, 'disable_cancel_warning': True}) if major >= 19 else [shop.call('sale.order', 'action_cancel', ids=[order], context={**in_north, 'disable_cancel_warning': True}) for order in made]
    return result


def _oversell():
    order = plain_order(shop, [{'product_id': BLUE, 'product_uom_qty': 25}], in_north)
    shop.call('sale.order', 'action_confirm', ids=[order], context=in_north)
    result = {'order': one(shop, 'sale.order', order, ['state']), 'delivery': look(shop, 'stock.picking', [['sale_id', '=', order]], ['state']), 'move': look(shop, 'stock.move', [['picking_id.sale_id', '=', order]], ['state', 'product_uom_qty', 'quantity']), 'stock': quantities(BLUE)}
    shop.call('sale.order', 'action_cancel', ids=[order], context={**in_north, 'disable_cancel_warning': True})
    return result


def _return(picking):
    context = {**in_north, 'active_model': 'stock.picking', 'active_id': picking, 'active_ids': [picking]}
    wizard = create(shop, 'stock.return.picking', {'picking_id': picking}, context)
    lines = look(shop, 'stock.return.picking.line', [['wizard_id', '=', wizard]], ['quantity', 'product_id'])
    if not lines:
        return 'the wizard has no lines'
    change(shop, 'stock.return.picking.line', [lines[0]['id']], {'quantity': 1})
    method = 'action_create_returns' if major >= 18 else 'create_returns'
    answer = shop.call('stock.return.picking', method, ids=[wizard], context=context)
    back = answer.get('res_id')
    before = one(shop, 'stock.picking', back, ['name', 'state', 'origin', 'return_id'] if has(shop, 'stock.picking', 'return_id') else ['name', 'state', 'origin'])
    for move in look(shop, 'stock.move', [['picking_id', '=', back]], ['id']):
        change(shop, 'stock.move', [move['id']], {'quantity': 1, 'picked': True})
    shop.call('stock.picking', 'button_validate', ids=[back], context=in_north)
    return {'method': method, 'lines offered': lines, 'return': before, 'after': one(shop, 'stock.picking', back, ['state'])['state'], 'stock': quantities()}


def dropship():
    topic = 'Goods sent straight from the supplier, and purchases'
    order = plain_order(shop, [{'product_id': keys['products']['dropship'], 'product_uom_qty': 1, 'price_unit': 100}], in_north, client_order_ref='LAB-DROP-1')
    shop.call('sale.order', 'action_confirm', ids=[order], context=in_north)
    name = one(shop, 'sale.order', order, ['name'])['name']
    tell(topic, 'Confirming the sale makes a purchase order by itself', lambda: look(shop, 'purchase.order', [['origin', 'ilike', name]], ['name', 'state', 'partner_id', 'origin', 'amount_total', 'partner_ref', 'dest_address_id', 'picking_type_id', 'invoice_ids']))
    bought = look(shop, 'purchase.order', [['origin', 'ilike', name]], ['id'])[0]['id']
    tell(topic, '… its line names the line of the sale', lambda: look(shop, 'purchase.order.line', [['order_id', '=', bought]], ['sale_line_id', 'product_qty', 'price_unit', 'qty_received', 'qty_invoiced']))
    second = plain_order(shop, [{'product_id': keys['products']['dropship'], 'product_uom_qty': 2, 'price_unit': 100}], in_north, client_order_ref='LAB-DROP-2')
    shop.call('sale.order', 'action_confirm', ids=[second], context=in_north)
    tell(topic, 'A second sale of the same product: its own purchase order, or joined to the open one', lambda: look(shop, 'purchase.order', [['partner_id', '=', SUPPLIER]], ['name', 'origin', 'state']))
    tell(topic, '`button_confirm` on the first', lambda: (shop.call('purchase.order', 'button_confirm', ids=[bought], context=in_north), one(shop, 'purchase.order', bought, ['state', 'picking_ids', 'invoice_status'])))
    pickings = one(shop, 'purchase.order', bought, ['picking_ids'])['picking_ids']
    tell(topic, '… its delivery goes from the supplier to the customer', lambda: look(shop, 'stock.picking', [['id', 'in', pickings]], ['name', 'state', 'location_id', 'location_dest_id', 'sale_id']))
    tell(topic, '… the sale shows it too', lambda: one(shop, 'sale.order', order, ['picking_ids'])['picking_ids'] == pickings)

    def receive():
        for move in look(shop, 'stock.move', [['picking_id', 'in', pickings]], ['product_uom_qty']):
            change(shop, 'stock.move', [move['id']], {'quantity': move['product_uom_qty'], 'picked': True})
        shop.call('stock.picking', 'button_validate', ids=pickings, context=in_north)
        return {'delivery': look(shop, 'stock.picking', [['id', 'in', pickings]], ['state']), 'on our shelves': quantities(keys['products']['dropship']),
                'sold line': look(shop, 'sale.order.line', [['order_id', '=', order]], LINE), 'bought line': look(shop, 'purchase.order.line', [['order_id', '=', bought]], ['qty_received', 'qty_invoiced'])}
    tell(topic, '… once it is done', receive)
    tell(topic, 'The supplier\'s bill through `action_create_invoice`', lambda: {name: value for name, value in (shop.call('purchase.order', 'action_create_invoice', ids=[bought], context=in_north) or {}).items() if name in ('res_model', 'res_id')})
    tell(topic, '… the bill', lambda: look(shop, 'account.move', [['move_type', '=', 'in_invoice'], ['invoice_origin', '!=', False]], [*MOVE, 'invoice_origin', 'invoice_date']))
    tell(topic, '`action_create_invoice` a second time', lambda: (shop.call('purchase.order', 'action_create_invoice', ids=[bought], context=in_north), look(shop, 'account.move', [['move_type', '=', 'in_invoice'], ['partner_id', '=', SUPPLIER], ['state', '=', 'draft']], ['invoice_origin', 'amount_total']))[1])
    tell(topic, 'Entries of value made by the goods sent straight (user with the books)', entries_of_value)
    tell(topic, 'Cancelling the second sale: does its purchase order, still a request, go with it', lambda: (shop.call('sale.order', 'action_cancel', ids=[second], context={**in_north, 'disable_cancel_warning': True}), one(shop, 'sale.order', second, ['state'])['state'], look(shop, 'purchase.order', [['origin', 'ilike', one(shop, 'sale.order', second, ['name'])['name']]], ['state'])))

    tell(topic, 'A purchase order for the shelf: confirmed, 2 of 4 received', _bought_for_the_shelf)


def _bought_for_the_shelf():
    order = create(shop, 'purchase.order', {'partner_id': SUPPLIER, 'partner_ref': 'LAB-PO-1', 'order_line': [[0, 0, {'product_id': RED, 'product_qty': 4, 'price_unit': 60}]]}, in_north)
    shop.call('purchase.order', 'button_confirm', ids=[order], context=in_north)
    before = quantities()
    picking = one(shop, 'purchase.order', order, ['picking_ids'])['picking_ids'][0]
    for move in look(shop, 'stock.move', [['picking_id', '=', picking]], ['id']):
        change(shop, 'stock.move', [move['id']], {'quantity': 2, 'picked': True})
    shop.call('stock.picking', 'button_validate', ids=[picking], context={**in_north, 'skip_backorder': True})
    return {'before': before, 'after': quantities(), 'line': look(shop, 'purchase.order.line', [['order_id', '=', order]], ['product_qty', 'qty_received', 'qty_invoiced']), 'order': one(shop, 'purchase.order', order, ['state', 'invoice_status', 'receipt_status'])}


def entries_of_value():
    return look(chief, 'account.move', [['move_type', '=', 'entry'], ['company_id', '=', NORTH], ['journal_id.type', 'not in', ['bank', 'cash']]], ['ref', 'state', 'amount_total', 'journal_id'], order='id')


def valuation():
    topic = 'What makes an entry of value by itself'
    tell(topic, 'Is there `stock.valuation.layer`', lambda: chief.call('stock.valuation.layer', 'search_count', domain=[]))
    tell(topic, 'How the category of the goods is valued', lambda: look(chief, 'product.category', [], [name for name in ('name', 'property_cost_method', 'property_valuation') if has(chief, 'product.category', name)], in_north))
    fields = chief.call('stock.move', 'fields_get', attributes=['type'])
    tell(topic, 'Fields of value on `stock.move`', sorted(name for name in fields if name in ('value', 'price_unit', 'is_valued', 'account_move_id', 'account_move_ids', 'stock_valuation_layer_ids', 'remaining_value', 'is_in', 'is_out', 'is_dropship')))
    tell(topic, 'Values `property_valuation` may have', lambda: chief.call('product.category', 'fields_get', allfields=['property_valuation'], attributes=['selection']))
    category = tell(topic, 'A category valued in real time, first in first out', lambda: create(chief, 'product.category', {'name': 'Lab real time', 'property_valuation': 'real_time', 'property_cost_method': 'fifo'}, in_north))
    kept = {'is_storable': True, 'type': 'consu'} if has(chief, 'product.product', 'is_storable') else {'detailed_type': 'product'}
    goods = create(chief, 'product.product', {'name': 'Lab valued', 'categ_id': category, 'standard_price': 60, 'list_price': 100, 'invoice_policy': 'order', **kept, 'taxes_id': [[6, 0, []]], 'supplier_taxes_id': [[6, 0, []]]}, in_north)

    def through(kind):
        if kind == 'in':
            order = create(chief, 'purchase.order', {'partner_id': SUPPLIER, 'order_line': [[0, 0, {'product_id': goods, 'product_qty': 2, 'price_unit': 60}]]}, in_north)
            chief.call('purchase.order', 'button_confirm', ids=[order], context=in_north)
            picking = one(chief, 'purchase.order', order, ['picking_ids'])['picking_ids'][0]
        else:
            order = plain_order(chief, [{'product_id': goods, 'product_uom_qty': 1, 'price_unit': 100}], in_north)
            chief.call('sale.order', 'action_confirm', ids=[order], context=in_north)
            picking = one(chief, 'sale.order', order, ['picking_ids'])['picking_ids'][0]
        for move in look(chief, 'stock.move', [['picking_id', '=', picking]], ['product_uom_qty']):
            change(chief, 'stock.move', [move['id']], {'quantity': move['product_uom_qty'], 'picked': True})
        chief.call('stock.picking', 'button_validate', ids=[picking], context=in_north)
        return order
    bought = tell(topic, 'Two bought and received', lambda: through('in'))
    tell(topic, '… entries then', entries_of_value)
    tell(topic, '… the supplier\'s bill posted, its lines', lambda: _bill_lines(bought))
    sold = tell(topic, 'One sold and delivered', lambda: through('out'))
    tell(topic, '… entries then', entries_of_value)
    tell(topic, '… the customer\'s invoice posted, its lines: is the cost of the goods in it', lambda: _invoice_lines(sold))
    tell(topic, 'Does the interval of inventory entries exist on the company', lambda: sorted(name for name in chief.call('res.company', 'fields_get', attributes=['type']) if 'valuation' in name or 'inventory_period' in name or 'cost_method' in name or 'anglo' in name))
    tell(topic, 'Anglo-saxon accounting of the companies', lambda: look(chief, 'res.company', [], ['name', 'anglo_saxon_accounting']))


def _lines_of(move):
    return [(row['account_id'][1], row['debit'], row['credit'], row['display_type']) for row in look(chief, 'account.move.line', [['move_id', '=', move]], ['account_id', 'debit', 'credit', 'display_type'], order='id')]


def _bill_lines(order):
    chief.call('purchase.order', 'action_create_invoice', ids=[order], context=in_north)
    bill = one(chief, 'purchase.order', order, ['invoice_ids'])['invoice_ids'][0]
    change(chief, 'account.move', [bill], {'invoice_date': '2026-12-30'})
    chief.call('account.move', 'action_post', ids=[bill], context=in_north)
    return _lines_of(bill)


def _invoice_lines(order):
    context = {**in_north, 'active_model': 'sale.order', 'active_ids': [order], 'active_id': order}
    wizard = create(chief, 'sale.advance.payment.inv', {'advance_payment_method': 'delivered', 'sale_order_ids': [[6, 0, [order]]]}, context)
    _despite_nothing(lambda: chief.call('sale.advance.payment.inv', 'create_invoices', ids=[wizard], context=context))
    invoice = one(chief, 'sale.order', order, ['invoice_ids'])['invoice_ids'][0]
    chief.call('account.move', 'action_post', ids=[invoice], context=in_north)
    return _lines_of(invoice)


def references():
    topic = 'References and what is unique'
    first = plain_order(shop, [{'product_id': RED, 'product_uom_qty': 1}], in_north, client_order_ref='LAB-SAME')
    tell(topic, 'Two orders with one `client_order_ref`: the second is made, and that many are found', lambda: (plain_order(shop, [{'product_id': RED, 'product_uom_qty': 1}], in_north, client_order_ref='LAB-SAME'), shop.call('sale.order', 'search_count', domain=[['client_order_ref', '=', 'LAB-SAME']])))
    tell(topic, 'Two customer invoices with one `ref`, both posted', lambda: _two_invoices())
    tell(topic, 'Two contacts with one `ref`', lambda: [create(shop, 'res.partner', {'name': 'Twin', 'ref': 'LAB-TWIN'}) for _ in range(2)] and shop.call('res.partner', 'search_count', domain=[['ref', '=', 'LAB-TWIN']]))
    tell(topic, 'Two products with one `default_code`', lambda: [create(chief, 'product.product', {'name': 'Twin', 'default_code': 'LAB-TWIN'}) for _ in range(2)] and 'both made')
    tell(topic, 'Two products with one `barcode`', lambda: [create(chief, 'product.product', {'name': 'Twin', 'barcode': '2990000009999'}) for _ in range(2)] and 'both made')
    tell(topic, 'An order named by us (`name`)', lambda: one(shop, 'sale.order', plain_order(shop, [], in_north, name='LAB-NAME'), ['name'])['name'])
    tell(topic, 'Two orders with one `name`', lambda: (plain_order(shop, [], in_north, name='LAB-NAME'), shop.call('sale.order', 'search_count', domain=[['name', '=', 'LAB-NAME']])))
    tell(topic, 'An external id (`ir.model.data`) made by the integration user', lambda: create(shop, 'ir.model.data', {'module': 'lab', 'name': 'order_1', 'model': 'sale.order', 'res_id': first}))
    tell(topic, 'A read of `ir.model.data` by the integration user', lambda: shop.call('ir.model.data', 'search_count', domain=[['module', '=', 'lab']]))
    tell(topic, '`load` with an external id, twice, by the integration user', lambda: [shop.call('res.partner', 'load', fields=['id', 'name'], data=[['lab.partner_1', f'Loaded {turn}']]) for turn in (1, 2)])
    tell(topic, '… how many contacts it made', lambda: shop.call('res.partner', 'search_count', domain=[['name', 'like', 'Loaded %']]))
    tell(topic, 'Two at once through `load` with one external id', _load_together)
    tell(topic, 'How long a reference may be: 300 letters in `client_order_ref`, `ref` of an invoice, `ref` of a contact', lambda: _long_reference())
    tell(topic, 'A search by reference finds `LAB-SAME` when asked for `lab-same`, and for ` LAB-SAME`', lambda: [shop.call('sale.order', 'search_count', domain=[['client_order_ref', '=', word]]) for word in ('lab-same', ' LAB-SAME')])


def _load_together():
    said = []

    def load(turn):
        try:
            said.append(Way(base, database, keys['users']['shop']).call('res.partner', 'load', fields=['id', 'name'], data=[['lab.partner_together', f'Together {turn}']]))
        except Refused as refused:
            said.append(short(refused))
    threads = [threading.Thread(target=load, args=(turn,)) for turn in range(6)]
    [thread.start() for thread in threads]
    [thread.join() for thread in threads]
    return {'made': shop.call('res.partner', 'search_count', domain=[['name', 'like', 'Together %']]), 'ids answered': sorted({str(answer.get('ids')) if isinstance(answer, dict) else answer for answer in said})}


def _two_invoices():
    made = [create(shop, 'account.move', invoice_values(reference='LAB-REF-TWICE'), in_north) for _ in range(2)]
    shop.call('account.move', 'action_post', ids=made)
    return look(shop, 'account.move', [['id', 'in', made]], ['name', 'state', 'ref'])


def _long_reference():
    long = 'L' * 300
    order = plain_order(shop, [], in_north, client_order_ref=long)
    bill = create(shop, 'account.move', invoice_values(reference=long), in_north)
    partner = create(shop, 'res.partner', {'name': 'Long', 'ref': long})
    return [len(one(shop, 'sale.order', order, ['client_order_ref'])['client_order_ref']), len(one(shop, 'account.move', bill, ['ref'])['ref']), len(one(shop, 'res.partner', partner, ['ref'])['ref'])]


def dates():
    topic = '`write_date`, and what does not move it'
    partner = create(shop, 'res.partner', {'name': 'Dates'})
    stamp = tell(topic, 'As it is answered: UTC, whole seconds', lambda: one(shop, 'res.partner', partner, ['write_date', 'create_date']))['write_date']
    tell(topic, 'The record found again by `write_date` = the answered value', lambda: shop.call('res.partner', 'search_count', domain=[['id', '=', partner], ['write_date', '=', stamp]]))
    tell(topic, '… by `>` the answered value: the parts of a second that were not shown count', lambda: shop.call('res.partner', 'search_count', domain=[['id', '=', partner], ['write_date', '>', stamp]]))
    tell(topic, '… by `<=` the answered value', lambda: shop.call('res.partner', 'search_count', domain=[['id', '=', partner], ['write_date', '<=', stamp]]))
    tell(topic, '… by `>=` the answered value', lambda: shop.call('res.partner', 'search_count', domain=[['id', '=', partner], ['write_date', '>=', stamp]]))
    many = create_many(shop, 'res.partner', [{'name': f'Same second {number}'} for number in range(5)])
    tell(topic, 'Five made by one call: how many different `write_date`', lambda: len({row['write_date'] for row in look(shop, 'res.partner', [['id', 'in', many]], ['write_date'])}))

    def moves_it(change, watched_model, watched):
        before = one(shop, watched_model, watched, ['write_date'], in_north)['write_date']
        time.sleep(1.1)
        change()
        return one(shop, watched_model, watched, ['write_date'], in_north)['write_date'] != before
    tell(topic, 'Writing the value a field already has moves it', lambda: moves_it(lambda: change(shop, 'res.partner', [partner], {'name': 'Dates'}), 'res.partner', partner))
    order = plain_order(shop, [{'product_id': RED, 'product_uom_qty': 1, 'price_unit': 10}], in_north)
    line = look(shop, 'sale.order.line', [['order_id', '=', order]], ['id'])[0]['id']
    tell(topic, 'A changed price on a line moves the order (its total changes)', lambda: moves_it(lambda: change(shop, 'sale.order.line', [line], {'price_unit': 11}), 'sale.order', order))
    tell(topic, 'A changed description on a line moves the order', lambda: moves_it(lambda: change(shop, 'sale.order.line', [line], {'name': 'Other words'}), 'sale.order', order))
    shop.call('sale.order', 'action_confirm', ids=[order], context=in_north)
    picking = one(shop, 'sale.order', order, ['picking_ids'])['picking_ids'][0]

    def deliver():
        for move in look(shop, 'stock.move', [['picking_id', '=', picking]], ['id']):
            change(shop, 'stock.move', [move['id']], {'quantity': 1, 'picked': True})
        shop.call('stock.picking', 'button_validate', ids=[picking], context=in_north)
    template = one(shop, 'product.product', RED, ['product_tmpl_id'])['product_tmpl_id'][0]
    before = one(shop, 'product.product', RED, ['write_date'])['write_date'], one(shop, 'product.template', template, ['write_date'])['write_date']
    tell(topic, 'A delivery that is done moves the order', lambda: moves_it(deliver, 'sale.order', order))
    tell(topic, '… moves the product or its template', lambda: (one(shop, 'product.product', RED, ['write_date'])['write_date'], one(shop, 'product.template', template, ['write_date'])['write_date']) != before)
    tell(topic, 'A new price on the template moves the variant', lambda: _moved_by_chief(lambda: change(chief, 'product.template', [template], {'list_price': 101}), RED))
    bill = create(shop, 'account.move', invoice_values(reference='LAB-DATES'), in_north)
    shop.call('account.move', 'action_post', ids=[bill])
    tell(topic, 'A payment moves the invoice', lambda: moves_it(lambda: _pay(bill, 10, 'LAB-DATES-PAY'), 'account.move', bill))
    quant = look(shop, 'stock.quant', [['product_id', '=', RED], ['location_id', '=', keys['stock_locations']['north']]], ['id'])[0]['id']
    tell(topic, 'A reservation moves the quant', lambda: moves_it(lambda: shop.call('sale.order', 'action_confirm', ids=[plain_order(shop, [{'product_id': RED, 'product_uom_qty': 1}], in_north)], context=in_north), 'stock.quant', quant))
    tell(topic, 'An order by `write_date, id` is taken: the first two', lambda: [row['id'] for row in look(shop, 'res.partner', [], ['id'], order='write_date asc, id asc', limit=2)])
    tell(topic, 'An archived contact is found only with `active_test` = false', lambda: (change(shop, 'res.partner', [partner], {'active': False}), shop.call('res.partner', 'search_count', domain=[['id', '=', partner]]), shop.call('res.partner', 'search_count', context={'active_test': False}, domain=[['id', '=', partner]]))[1:])


def _moved_by_chief(change, product):
    before = one(shop, 'product.product', product, ['write_date'])['write_date']
    time.sleep(1.1)
    change()
    return one(shop, 'product.product', product, ['write_date'])['write_date'] != before


def rights():
    topic = 'Rights and companies'
    ask = {'orders read': ('sale.order', 'read'), 'orders create': ('sale.order', 'create'), 'products create': ('product.template', 'create'), 'products write': ('product.template', 'write'),
           'contacts create': ('res.partner', 'create'), 'deliveries write': ('stock.picking', 'write'), 'purchases create': ('purchase.order', 'create'), 'invoices create': ('account.move', 'create'),
           'payments create': ('account.payment', 'create'), 'expenses create': ('hr.expense', 'create'), 'quants read': ('stock.quant', 'read'), 'prices write': ('product.pricelist', 'write')}
    method = 'has_access' if major >= 18 else 'check_access_rights'

    def may(way, model, operation):
        try:
            return way.call(model, 'has_access', ids=[], operation=operation) if major >= 18 else way.call(model, method, operation=operation, raise_exception=False)
        except Refused as refused:
            return short(refused)[:60]
    for name, way in (('shop', shop), ('catalogue', chief), ('reader', reader)):
        tell(topic, f'What `{method}` says for the user `{name}`', {what: may(way, *asked) for what, asked in ask.items()})
    tell(topic, 'The reader of one company reads orders', lambda: look(reader, 'sale.order', [], ['name'], limit=1))
    tell(topic, 'The reader reads the quants of the other company: nothing, and no complaint', lambda: look(reader, 'stock.quant', [['company_id', '=', GULF]], ['quantity']))
    tell(topic, 'The reader reads the other company by its id', lambda: reader.call('stock.warehouse', 'read', ids=[keys['warehouses']['gulf']], fields=['name']))
    tell(topic, 'The reader asks for a company that is not theirs in the context', lambda: look(reader, 'stock.quant', [], ['quantity'], {'allowed_company_ids': [GULF]}))
    tell(topic, 'Without a context the user of two companies sees the quants of', lambda: sorted({row['company_id'][1] for row in look(shop, 'stock.quant', [['company_id', '!=', False]], ['company_id'])}))
    tell(topic, '… and the orders (made in both) of', lambda: (plain_order(shop, [], in_north), create(shop, 'sale.order', {'partner_id': CUSTOMER, 'company_id': GULF}, in_gulf), sorted({row['company_id'][1] for row in look(shop, 'sale.order', [], ['company_id'])}))[2])
    tell(topic, '… with `allowed_company_ids` = the second only', lambda: sorted({row['company_id'][1] for row in look(shop, 'sale.order', [], ['company_id'], in_gulf)}))
    tell(topic, 'An order without `company_id` and without a context goes to', lambda: one(shop, 'sale.order', plain_order(shop, []), ['company_id'])['company_id'])
    tell(topic, 'An order for the second company with only the first in the context', lambda: one(shop, 'sale.order', create(shop, 'sale.order', {'partner_id': CUSTOMER, 'company_id': GULF}, in_north), ['company_id'])['company_id'])
    tell(topic, 'An invoice whose tax is of the other company', lambda: create(shop, 'account.move', invoice_values(company=GULF, tax='north.sale.excluded'), in_gulf))
    tell(topic, 'The third company, which the user is not in: how many companies are seen', lambda: [row['name'] for row in look(shop, 'res.company', [], ['name'])])
    tell(topic, 'Writing in the third company', lambda: create(shop, 'sale.order', {'partner_id': CUSTOMER, 'company_id': EAST}))
    tell(topic, 'The cost of a product (`standard_price`) read in the first company, in the second', lambda: [look(shop, 'product.product', [['id', '=', RED]], ['standard_price'], context)[0]['standard_price'] for context in (in_north, in_gulf)])
    tell(topic, 'Stock of a product read in the first company, in the second, in both', lambda: [look(shop, 'product.product', [['id', '=', RED]], ['qty_available'], context)[0]['qty_available'] for context in (in_north, in_gulf, {'allowed_company_ids': [NORTH, GULF]})])
    if major < 19:
        tell(topic, 'What a refusal for a missing right looks like', lambda: create(reader, 'res.partner', {'name': 'x'}))
    else:
        tell(topic, 'What a refusal for a missing right looks like', lambda: create(reader, 'res.partner', {'name': 'x'}))
        status, headers, text = shop.raw('res.partner', 'search_count', {'domain': []}, {'Authorization': 'bearer wrong'})
        tell(topic, 'A key that is wrong', f"{status} {json.loads(text)['message']}")


def expenses():
    topic = 'Expenses'
    product = keys['products']['expense']
    values = {'name': 'Lab taxi', 'employee_id': keys['employee'], 'product_id': product, 'date': '2026-12-30', 'payment_mode': 'own_account'}
    fields = chief.call('hr.expense', 'fields_get', attributes=['type', 'readonly'])
    amount = 'total_amount_currency' if 'total_amount_currency' in fields else 'total_amount'
    tell(topic, 'Is there a report (`hr.expense.sheet`) between the expense and the entry', lambda: chief.call('hr.expense.sheet', 'search_count', domain=[]))
    number = tell(topic, f'An expense of 120 paid by the employee (`{amount}`)', lambda: create(chief, 'hr.expense', {**values, amount: 120}, in_north))
    tell(topic, '… as it is made', lambda: one(chief, 'hr.expense', number, [name for name in ('state', 'total_amount', 'total_amount_currency', 'tax_amount', 'untaxed_amount', 'account_move_id', 'sheet_id', 'approval_state') if name in fields]))
    if 'sheet_id' in fields:
        def by_sheet():
            sheet = create(chief, 'hr.expense.sheet', {'name': 'Lab report', 'employee_id': keys['employee'], 'expense_line_ids': [[6, 0, [number]]]}, in_north)
            for method in ('action_submit_sheet', 'action_approve_expense_sheets', 'action_sheet_move_post' if major >= 18 else 'action_sheet_move_create'):
                _despite_nothing(lambda: chief.call('hr.expense.sheet', method, ids=[sheet], context=in_north))
            return one(chief, 'hr.expense.sheet', sheet, ['state', 'payment_state', 'account_move_ids', 'total_amount'])
        tell(topic, 'Report, submit, approve, post', by_sheet)
    else:
        def directly():
            for method in ('action_submit', 'action_approve'):
                chief.call('hr.expense', method, ids=[number], context=in_north)
            before = one(chief, 'hr.expense', number, ['state'])['state']
            return {'approved': before, 'post answers': _only_model(chief.call('hr.expense', 'action_post', ids=[number], context=in_north)), 'after': one(chief, 'hr.expense', number, ['state', 'account_move_id'])}
        tell(topic, 'Submit, approve, post: no report between', directly)

        def through_the_window():
            context = {**in_north, 'active_model': 'hr.expense', 'active_ids': [number]}
            wizard = create(chief, 'hr.expense.post.wizard', {}, context)
            chief.call('hr.expense.post.wizard', 'action_post_entry', ids=[wizard], context=context)
            return one(chief, 'hr.expense', number, ['state', 'account_move_id', 'payment_state' if 'payment_state' in fields else 'state'])
        tell(topic, '… the window `hr.expense.post.wizard` and its `action_post_entry`', through_the_window)
    tell(topic, 'The documents it made', lambda: look(chief, 'account.move', [['line_ids.expense_id', '=', number]], ['name', 'move_type', 'state', 'amount_total', 'payment_state', 'partner_id']))


def _done_in_silence(ask):
    """17.0 and 18.0 do some things and cannot say so over XML-RPC; what has become of it is asked afterwards."""
    try:
        ask()
    except Refused as refused:
        if 'cannot marshal None' not in str(refused.said):
            raise


def _invoice_that_only_names_it():
    order = plain_order(shop, [{'product_id': RED, 'product_uom_qty': 2, 'price_unit': 100}], in_north, client_order_ref='LAB-SO-UNTIED')
    shop.call('sale.order', 'action_confirm', ids=[order], context=in_north)
    values = {**invoice_values(reference='LAB-UNTIED'), 'invoice_origin': one(shop, 'sale.order', order, ['name'])['name']}
    values['invoice_line_ids'][0][2]['product_id'] = RED
    invoice = create(shop, 'account.move', values, in_north)
    _done_in_silence(lambda: shop.call('account.move', 'action_post', ids=[invoice], context=in_north))
    before = {**one(shop, 'sale.order', order, ['invoice_status', 'invoice_ids']), **one(shop, 'account.move', invoice, ['state'])}
    _done_in_silence(lambda: _invoice_order(order))
    after = one(shop, 'sale.order', order, ['invoice_status', 'invoice_ids'])
    return [before['state'], before['invoice_status'], len(before['invoice_ids'])], [after['invoice_status'], len(after['invoice_ids'])]


def the_journey():
    topic = 'What an order on its way through the shop asks besides'
    tell(topic, 'A confirmed order whose invoice names it in `invoice_origin` and not in `sale_line_ids`: the state of that invoice, the `invoice_status` of the order and how many invoices it knows; the same after somebody presses "Create invoice"', _invoice_that_only_names_it)
    tell(topic, 'The unit of a product and the unit of its weight', lambda: (look(shop, 'uom.uom', [['name', '=', 'Units']], ['factor', 'rounding'])[0], one(shop, 'product.product', RED, ['uom_id', 'weight_uom_name'])))
    north, gulf = keys['stock_locations']['north'], keys['stock_locations']['gulf']
    tell(topic, '`child_of` over places: itself, one beside it, and the pieces that lie there', lambda: [
        shop.call('stock.location', 'search_count', domain=[['id', '=', north], ['id', 'child_of', [north]]]), shop.call('stock.location', 'search_count', domain=[['id', '=', gulf], ['id', 'child_of', [north]]]),
        len(look(shop, 'stock.quant', [['location_id', 'child_of', north], ['product_id', '=', RED]], ['id']))])
    tell(topic, '`product_qty` of a movement beside `product_uom_qty`', lambda: {'the same' if move['product_qty'] == move['product_uom_qty'] else 'another' for move in look(shop, 'stock.move', [['product_id', '=', RED]], ['product_qty', 'product_uom_qty'])}.pop())


def wire():
    topic = 'The way in: what is sent and what comes back'
    where = [['ref', '=', 'LAB-CUSTOMER']]
    if major >= 19:
        def asked(model, method, body, headers=None):
            status, seen, text = shop.raw(model, method, body, headers)
            try:
                said = json.loads(text)
                said = {name: value for name, value in said.items() if name != 'debug'} if isinstance(said, dict) else said
            except ValueError:
                said = ' '.join(text.split())[:120]
            return f"{status} {seen.get('Content-Type', '').split(';')[0]} {json.dumps(said, ensure_ascii=False)[:330]}"
        for question, model, method, body, headers in (
                ('`search_read` `{"domain": …, "fields": ["name"], "limit": 1}`', 'res.partner', 'search_read', {'domain': where, 'fields': ['name'], 'limit': 1}, None),
                ('`search_count` `{"domain": …}`: a bare number', 'res.partner', 'search_count', {'domain': where}, None),
                ('`search_count` `{}`', 'res.partner', 'search_count', {}, None),
                ('`create` `{"vals_list": [{…}]}`: a bare list of ids', 'res.partner', 'create', {'vals_list': [{'name': 'Wire'}]}, None),
                ('`create` `{"vals_list": {…}}`: a list all the same', 'res.partner', 'create', {'vals_list': {'name': 'Wire'}}, None),
                ('`create` `{"vals": {…}}`', 'res.partner', 'create', {'vals': {'name': 'Wire'}}, None),
                ('`write` `{"ids": [n], "vals": {…}}`', 'res.partner', 'write', {'ids': [CUSTOMER], 'vals': {'phone': '1'}}, None),
                ('`read` without `ids`: nothing, and no complaint', 'res.partner', 'read', {'fields': ['name']}, None),
                ('`search_read` with `ids`', 'res.partner', 'search_read', {'ids': [CUSTOMER], 'domain': []}, None),
                ('A model that is not there', 'no.model', 'search_count', {'domain': []}, None),
                ('A method that is not there', 'res.partner', 'no_method', {}, None),
                ('A private method', 'res.partner', '_compute_display_name', {'ids': [CUSTOMER]}, None),
                ('A field that is not there, in the domain', 'res.partner', 'search_count', {'domain': [['no_field', '=', 1]]}, None),
                ('A key that is wrong', 'res.partner', 'search_count', {'domain': []}, {'Authorization': 'bearer wrong'}),
                ('No key', 'res.partner', 'search_count', {'domain': []}, {'Authorization': None}),
                ('`Bearer` with a capital', 'res.partner', 'search_count', {'domain': where}, {'Authorization': f"Bearer {shop.user['key']}"}),
                ('No `X-Odoo-Database`, one database on the server', 'res.partner', 'search_count', {'domain': where}, {'X-Odoo-Database': None}),
                ('`X-Odoo-Database` of a database that is not there', 'res.partner', 'search_count', {'domain': where}, {'X-Odoo-Database': 'no_such'}),
                ('Another `Content-Type`', 'res.partner', 'search_count', {'domain': where}, {'Content-Type': 'text/plain'})):
            tell(topic, question, asked(model, method, body, headers))
        tell(topic, '`GET /web/version`, no key', lambda: json.loads(http(f'{base}/web/version', None, {}, 'GET')[2]))
        tell(topic, '`res.users/context_get`: who the key is of', lambda: shop.call('res.users', 'context_get'))
    old = XmlRpc(base, database, shop.user)
    import xmlrpc.client as rpc

    def common(method, *arguments):
        return rpc.loads(http(f'{base}/xmlrpc/2/common', rpc.dumps(arguments, method, allow_none=True).encode(), {'Content-Type': 'text/xml'})[2])[0][0]
    tell(topic, 'XML-RPC `version()`', lambda: common('version'))
    tell(topic, 'XML-RPC `authenticate` with the key', lambda: 'the id of the user' if common('authenticate', database, 'shop', shop.user['key'], {}) == shop.user['id'] else 'something else')
    tell(topic, 'XML-RPC `authenticate` with a wrong key', lambda: common('authenticate', database, 'shop', 'wrong', {}))

    def fault(way, *arguments):
        status, _, text = way.raw(*arguments)
        try:
            return f'{status} {json.dumps(rpc.loads(text)[0][0], ensure_ascii=False)}'
        except rpc.Fault as said:
            return f'HTTP {status}, fault {said.faultCode}: ' + ' '.join(said.faultString.strip().split('\n')[-1].split())[:200]
    wrong = XmlRpc(base, database, {**shop.user, 'key': 'wrong'})
    for question, arguments in (
            ('XML-RPC `create` of `[{…}]`: one id', (old, 'res.partner', 'create', [{'name': 'Wire'}], {})),
            ('XML-RPC `create` of `[[{…}]]`: a list', (old, 'res.partner', 'create', [[{'name': 'Wire'}]], {})),
            ('XML-RPC, an empty field in a read', (old, 'res.partner', 'read', [[CUSTOMER], ['ref', 'country_id', 'child_ids', 'comment']], {})),
            ('XML-RPC, a model that is not there', (old, 'no.model', 'search', [[]], {})),
            ('XML-RPC, a method that is not there', (old, 'res.partner', 'no_method', [[]], {})),
            ('XML-RPC, a field that is not there', (old, 'res.partner', 'search', [[['no_field', '=', 1]]], {})),
            ('XML-RPC, a private method', (old, 'res.partner', '_compute_display_name', [[CUSTOMER]], {})),
            ('XML-RPC, a wrong key', (wrong, 'res.partner', 'search', [[]], {})),
            ('XML-RPC, a database that is not there', (XmlRpc(base, 'no_such', shop.user), 'res.partner', 'search', [[]], {}))):
        tell(topic, question, fault(*arguments))


parts = {'wire': wire, 'failures': failures, 'invoices': invoices, 'orders': orders, 'dropship': dropship, 'valuation': valuation, 'references': references, 'dates': dates, 'rights': rights, 'expenses': expenses, 'journey': the_journey}
for name, part in parts.items():
    if only and name not in only:
        continue
    try:
        part()
    except Exception as broken:  # A part that stops says where, and the others still answer.
        answers.append((name, 'STOPPED HERE', short(broken) if isinstance(broken, Refused) else f'{type(broken).__name__}: {str(broken)[:600]}'))

last = None
for topic, question, answer in answers:
    if topic != last:
        print(f'\n### {topic}\n\n| Asked | Answered |\n|---|---|')
        last = topic
    print('| ' + question.replace('|', '\\|') + ' | `' + ' '.join(answer.split()).replace('|', '\\|').replace('`', "'").replace(source_of_the_lab, '…') + '` |')
sys.exit(1 if any(question == 'STOPPED HERE' for _, question, _ in answers) else 0)
