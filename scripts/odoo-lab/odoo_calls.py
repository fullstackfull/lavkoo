# The two ways into Odoo from outside, with nothing but the standard library: JSON-2 (19.0 on) and XML-RPC.
import json
import urllib.error
import urllib.request
import xmlrpc.client

_direct = urllib.request.build_opener(urllib.request.ProxyHandler({}))


class Refused(Exception):
    """Odoo answered, and the answer was no. `said` is the answer as it came."""

    def __init__(self, status, said):
        super().__init__(f'{status}: {str(said)[:300]}')
        self.status, self.said = status, said


def http(url, body, headers, method='POST'):
    request = urllib.request.Request(url, data=body, headers=headers, method=method)
    try:
        with _direct.open(request, timeout=60) as answer:
            return answer.status, dict(answer.headers), answer.read().decode()
    except urllib.error.HTTPError as failure:
        return failure.code, dict(failure.headers), failure.read().decode()


class Json2:
    name = 'json2'

    def __init__(self, base, database, user):
        self.base, self.database, self.user = base, database, user

    def raw(self, model, method, body, headers=None):
        sent = {'Authorization': f"bearer {self.user['key']}", 'Content-Type': 'application/json', 'X-Odoo-Database': self.database, **(headers or {})}
        return http(f'{self.base}/json/2/{model}/{method}', json.dumps(body).encode(), {k: v for k, v in sent.items() if v is not None})

    def call(self, model, method, ids=None, context=None, **named):
        body = dict(named)
        if ids is not None:
            body['ids'] = ids
        if context is not None:
            body['context'] = context
        status, _, text = self.raw(model, method, body)
        said = json.loads(text) if text else None
        if status != 200:
            raise Refused(status, said)
        return said


class XmlRpc:
    name = 'xmlrpc'

    def __init__(self, base, database, user):
        self.base, self.database, self.user = base, database, user

    def raw(self, model, method, args, kwargs):
        body = xmlrpc.client.dumps((self.database, self.user['id'], self.user['key'], model, method, args, kwargs), 'execute_kw', allow_none=True)
        return http(f'{self.base}/xmlrpc/2/object', body.encode(), {'Content-Type': 'text/xml'})

    def call(self, model, method, ids=None, context=None, **named):
        positional = [] if ids is None else [ids]
        if context is not None:
            named['context'] = context
        status, _, text = self.raw(model, method, positional, named)
        return self.read(status, text)

    @staticmethod
    def read(status, text):
        if status != 200:
            raise Refused(status, text)
        try:
            return xmlrpc.client.loads(text, use_builtin_types=False)[0][0]
        except xmlrpc.client.Fault as fault:
            raise Refused(fault.faultCode, fault.faultString) from fault
