#!/usr/bin/env python3
"""Everything outside the test world, on this machine.

The wall of the world (lib.sh) sends whatever the application asks of the internet here, and only here. Each letter and each request is written down as a file under
--folder, by kind (mail, push, sms, whatsapp, payment, shipping, other), with secrets taken out. What is known is answered in the shape its provider documents; the rest gets 503
and says so, because an invented "yes" would make a broken integration look finished.

  --mail    an SMTP server that delivers to files
  --open    plain HTTP, for an address typed into the panel and for a browser (http://127.0.0.1:8422/)
  --catch   where the wall sends every connection to the outside, TLS or not
  --names   a name server that answers 198.51.100.7 to everything

`GET http://127.0.0.1:8422/received?kind=mail&limit=20` lists what came in, newest first. `POST /behave {"kind": "push", "status": 500, "times": 3, "delay": 0}` makes the next answers of a
kind fail or wait; `status` 0 cuts the connection.
"""
import argparse
import base64
import datetime
import email
import email.policy
import hashlib
import html
import ipaddress
import json
import os
import re
import secrets
import socket
import socketserver
import ssl
import struct
import threading
import time
import urllib.parse
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

from cryptography import x509
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import ec
from cryptography.x509.oid import NameOID

ARGUMENTS = argparse.ArgumentParser()
ARGUMENTS.add_argument('--folder', type=Path, required=True)
for name in ('mail', 'open', 'catch', 'names'):
    ARGUMENTS.add_argument('--' + name, type=int, required=True)
SETTINGS = ARGUMENTS.parse_args()
SETTINGS.folder.mkdir(parents=True, exist_ok=True)
LOCK = threading.Lock()
BEHAVIOUR = {}
SECRET_NAMES = re.compile(r'(authorization|secret|password|api[-_]?key|token|server_key|assertion|signature)', re.I)

KINDS = [
    ('push', r'fcm\.googleapis\.com|oauth2\.googleapis\.com|identitytoolkit'),
    ('whatsapp', r'zender|whatsapp|/api/send/whatsapp|graph\.facebook\.com'),
    ('sms', r'nexmo|twilio|2factor|msg91|releans|hubtel|paradox|signalwire|019sms|smsglobal|sms\.|66\.45\.237\.70|/api/send/(sms|otp)'),
    ('payment', r'paytabs|paymob|myfatoorah|tabby|tamara|stripe|paypal|razorpay|paystack|flutterwave|sslcommerz|mercadopago|liqpay|senangpay|paytm|bkash|paymera|mtn'),
    ('shipping', r'logestechs|torod|m5azn|deliverysyria|aramex|smsa|naqel|/api/parcel'),
]


def kind_of(address):
    return next((kind for kind, pattern in KINDS if re.search(pattern, address, re.I)), 'other')


def without_secrets(value, name=''):
    if isinstance(value, dict):
        return {key: without_secrets(item, key) for key, item in value.items()}
    if isinstance(value, list):
        return [without_secrets(item, name) for item in value]
    # The device a push goes to is what a test wants to read; the keys that open a provider are not.
    if isinstance(value, str) and SECRET_NAMES.search(name) and not (name == 'token' and len(value) < 300):
        return 'sha256:' + hashlib.sha256(value.encode()).hexdigest()[:12]
    return value


def write_down(kind, content, ending):
    folder = SETTINGS.folder / kind
    folder.mkdir(exist_ok=True)
    name = f"{datetime.datetime.now():%Y%m%d-%H%M%S-%f}-{secrets.token_hex(2)}.{ending}"
    (folder / name).write_bytes(content if isinstance(content, bytes) else json.dumps(content, ensure_ascii=False, indent=1).encode())
    return name


# ------------------------------------------------------------------ certificates
AUTHORITY = SETTINGS.folder / 'authority.pem'
CERTIFICATES = {}


def new_name(text):
    return x509.Name([x509.NameAttribute(NameOID.COMMON_NAME, text[:64])])


def certificate(subject, issuer, key, signer, authority):
    now = datetime.datetime.now(datetime.timezone.utc)
    builder = x509.CertificateBuilder().subject_name(new_name(subject)).issuer_name(new_name(issuer)).public_key(key.public_key()).serial_number(x509.random_serial_number())
    builder = builder.not_valid_before(now - datetime.timedelta(days=1)).not_valid_after(now + datetime.timedelta(days=300))
    builder = builder.add_extension(x509.BasicConstraints(ca=authority, path_length=None), critical=True)
    if not authority:
        try:
            alternative = x509.IPAddress(ipaddress.ip_address(subject))
        except ValueError:
            alternative = x509.DNSName(subject)
        builder = builder.add_extension(x509.SubjectAlternativeName([alternative]), critical=False)
    return builder.sign(signer, hashes.SHA256())


AUTHORITY_KEY = ec.generate_private_key(ec.SECP256R1())
AUTHORITY.write_bytes(certificate('The outside of a test world', 'The outside of a test world', AUTHORITY_KEY, AUTHORITY_KEY, True).public_bytes(serialization.Encoding.PEM))
AUTHORITY.chmod(0o644)


def context_for(host):
    with LOCK:
        if host not in CERTIFICATES:
            key = ec.generate_private_key(ec.SECP256R1())
            pair = SETTINGS.folder / ('.' + hashlib.sha256(host.encode()).hexdigest()[:16] + '.pem')
            pair.write_bytes(key.private_bytes(serialization.Encoding.PEM, serialization.PrivateFormat.PKCS8, serialization.NoEncryption())
                             + certificate(host, 'The outside of a test world', key, AUTHORITY_KEY, False).public_bytes(serialization.Encoding.PEM))
            CERTIFICATES[host] = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
            CERTIFICATES[host].load_cert_chain(pair)
        return CERTIFICATES[host]


# ------------------------------------------------------------------ what the providers answer
SALES = SETTINGS.folder / 'payments'
SALES.mkdir(exist_ok=True)


def keep_sale(reference, sale):
    (SALES / f"mf-{re.sub('[^A-Za-z0-9]', '', reference)}.json").write_text(json.dumps(sale))


def sale_of(reference):
    kept = SALES / f"mf-{re.sub('[^A-Za-z0-9]', '', reference)}.json"
    return json.loads(kept.read_text()) if kept.is_file() else None


def myfatoorah(handler, method, path, body):
    if path.endswith('/payment-methods'):
        return 200, {'IsSuccess': True, 'Message': '', 'Data': {'PaymentMethods': [{'ApiName': 'VISA/MASTER', 'Name': 'VISA/MASTER', 'CurrencyIso': 'SAR', 'IsDirectPayment': 'No', 'IsEmbeddedSupported': 'No'}]}}
    if method == 'POST' and path.endswith('/v3/payments'):
        reference = 'MF' + secrets.token_hex(6)
        keep_sale(reference, {'asked': body, 'status': 'PENDING'})
        return 200, {'IsSuccess': True, 'Message': '', 'Data': {'InvoiceId': reference, 'PaymentId': reference, 'PaymentURL': f"https://{handler.headers.get('Host')}/pay/{reference}"}}
    if '/pay/' in path:
        reference = path.rsplit('/', 1)[-1]
        sale = sale_of(reference)
        if sale is None:
            return 404, {}
        query = urllib.parse.parse_qs(urllib.parse.urlparse(handler.path).query)
        redirect = str((sale['asked'].get('IntegrationUrls') or {}).get('Redirection') or sale['asked'].get('CallBackUrl') or '')
        if 'answer' in query:
            sale['status'] = 'PAID' if query['answer'][0] == 'yes' else 'FAILED'
            keep_sale(reference, sale)
            return 302, redirect + ('&' if '?' in redirect else '?') + 'paymentId=' + reference
        return 200, '<!doctype html><title>A provider of the tests</title><h1>No money moves here</h1><pre>' + html.escape(json.dumps(sale['asked'].get('Order') or sale['asked'], ensure_ascii=False, indent=1)) \
            + '</pre><a id="pay" href="?answer=yes">Pay</a> <a id="refuse" href="?answer=no">Refuse</a>'
    if '/refunds' in path or path.endswith('/MakeRefund'):
        return 200, {'IsSuccess': True, 'Message': '', 'Data': {'RefundId': 'RF' + secrets.token_hex(5), 'Status': 'SUCCESS', 'Amount': body.get('Amount')}}
    sale = sale_of(path.rsplit('/', 1)[-1])
    if sale is None:
        return 404, {'IsSuccess': False, 'Message': 'not found', 'Data': None}
    reference, order = path.rsplit('/', 1)[-1], sale['asked'].get('Order') or {}
    amount, currency = str(order.get('Amount', '0')), order.get('Currency', 'SAR')
    return 200, {'IsSuccess': True, 'Message': '', 'ValidationErrors': None, 'Data': {
        'Invoice': {'Id': reference, 'Status': sale['status'], 'Reference': reference, 'ExternalIdentifier': order.get('ExternalIdentifier'), 'UserDefinedField': None},
        'Transaction': {'Id': reference, 'Status': {'PAID': 'SUCCESS', 'PENDING': 'INPROGRESS'}.get(sale['status'], 'FAILED'), 'PaymentMethod': 'VISA/MASTER', 'PaymentId': reference, 'ReferenceId': reference,
                        'TrackId': reference, 'AuthorizationId': 'TEST', 'Error': {'Code': '', 'Message': ''}, 'Card': {'Brand': 'VISA', 'Number': '400000xxxxxx0002', 'NameOnCard': 'TEST'}},
        'Customer': sale['asked'].get('Customer') or {}, 'Suppliers': [],
        'Amount': {key: value for key, value in {'BaseCurrency': currency, 'ValueInBaseCurrency': amount, 'DisplayCurrency': currency, 'ValueInDisplayCurrency': amount, 'PayCurrency': currency,
                                                 'ValueInPayCurrency': amount, 'ServiceCharge': '0', 'ReceivableAmount': amount}.items()}}}


def answer(handler, kind, method, host, path, body):
    if host == 'oauth2.googleapis.com':
        return 200, {'access_token': 'a-token-of-the-test-world', 'expires_in': 3600, 'token_type': 'Bearer'}
    if host == 'fcm.googleapis.com':
        return 200, {'name': f"projects/lavkoo-test/messages/{secrets.token_hex(8)}"}
    if host == 'translate.googleapis.com':
        # The words come back as they were sent, with the language they were asked for beside them.
        asked = dict(urllib.parse.parse_qsl(urllib.parse.urlparse(handler.path).query))
        lines = asked['q'].splitlines()
        return 200, [[[f"{line} ({asked['tl']})" + ('\n' if place < len(lines) else ''), line] for place, line in enumerate(lines, 1)]]
    if host == 'api.openai.com':
        # It writes back the first words that stood in quotes in what it was asked, so that a test sees its own words return.
        question = body['messages'][0]['content'][0]['text']
        words = f'''{re.search(r'"([^"]+)"', question)[1]}, written by the outside'''
        if re.search(r'"title":', question):
            words = json.dumps({'title': words})
        return 200, {'id': 'chatcmpl-test', 'object': 'chat.completion', 'created': int(datetime.datetime.now().timestamp()), 'model': body['model'],
                     'choices': [{'index': 0, 'message': {'role': 'assistant', 'content': words}, 'finish_reason': 'stop'}],
                     'usage': {'prompt_tokens': 1, 'completion_tokens': 1, 'total_tokens': 2}}
    if 'myfatoorah' in host:
        return myfatoorah(handler, method, path, body)
    if kind == 'whatsapp' or '/api/send/' in path:
        return 200, {'status': 200, 'message': 'queued', 'data': {'messageId': secrets.randbelow(10 ** 9)}}
    if kind == 'sms':
        if 'nexmo' in host:
            return 200, {'message-count': '1', 'messages': [{'status': '0', 'message-id': secrets.token_hex(8)}]}
        return 200, {'status': 'success', 'type': 'success', 'sid': 'SM' + secrets.token_hex(16), 'message': 'queued'}
    if path.endswith('/api/parcel/create-with-security'):
        return 200, {'success': True, 'status': True, 'data': {'id': secrets.randbelow(10 ** 8), 'barcode': 'TEST' + secrets.token_hex(4).upper(), 'status': 'created'}}
    if path.endswith('/api/secret/cheack'):
        return 200, {'success': True, 'status': True, 'data': {'name': 'A courier of the tests'}}
    return 503, {'error': 'nobody answers for this address in the test world', 'host': host, 'path': path}


class Outside(BaseHTTPRequestHandler):
    protocol_version = 'HTTP/1.1'
    server_version = 'outside-of-a-test-world'
    sys_version = ''

    def log_message(self, *_):
        pass

    def reply(self, status, content):
        headers = {}
        if status == 302:
            headers, content = {'Location': content}, ''
        is_page = isinstance(content, str)
        content = content.encode() if is_page else json.dumps(content, ensure_ascii=False).encode()
        self.send_response(status)
        for name, value in (headers | {'Content-Type': 'text/html; charset=utf-8' if is_page else 'application/json', 'Content-Length': str(len(content)), 'Connection': 'close'}).items():
            self.send_header(name, value)
        self.end_headers()
        self.wfile.write(content)

    def serve(self):
        length = int(self.headers.get('Content-Length') or 0)
        raw = self.rfile.read(length) if length else b''
        address = urllib.parse.urlparse(self.path)
        host = (self.headers.get('Host') or '').split(':')[0]
        if host in ('127.0.0.1', 'localhost') and address.path == '/received':
            return self.reply(200, received(urllib.parse.parse_qs(address.query)))
        if host in ('127.0.0.1', 'localhost') and address.path == '/behave':
            wish = json.loads(raw)
            BEHAVIOUR[wish['kind']] = {'status': int(wish.get('status', 200)), 'times': int(wish.get('times', 1)), 'delay': float(wish.get('delay', 0))}
            return self.reply(200, BEHAVIOUR)
        kind = kind_of(host + address.path)
        content_type = self.headers.get('Content-Type', '')
        if 'json' in content_type:
            try:
                body = json.loads(raw)
            except ValueError:
                body = {'unreadable': raw[:2000].decode('utf-8', 'replace')}
        elif 'multipart' in content_type:
            parts = email.message_from_bytes(b'Content-Type: ' + content_type.encode() + b'\r\n\r\n' + raw, policy=email.policy.HTTP)
            body = {part.get_param('name', header='content-disposition'): part.get_payload(decode=True).decode('utf-8', 'replace') for part in parts.iter_parts()}
        elif 'form-urlencoded' in content_type:
            body = dict(urllib.parse.parse_qsl(raw.decode('utf-8', 'replace')))
        else:
            body = {'raw': raw[:4000].decode('utf-8', 'replace')} if raw else {}
        wish = BEHAVIOUR.get(kind)
        if wish and wish['times'] > 0:
            wish['times'] -= 1
            time.sleep(wish['delay'])
            status, content = wish['status'], {'error': 'the test asked for this'}
            if status == 200:
                status, content = answer(self, kind, self.command, host, address.path, body)
        else:
            status, content = answer(self, kind, self.command, host, address.path, body if isinstance(body, dict) else {})
        write_down(kind, {'at': datetime.datetime.now().isoformat(), 'method': self.command, 'host': host, 'path': address.path,
                          'query': without_secrets(dict(urllib.parse.parse_qsl(address.query))), 'headers': without_secrets(dict(self.headers.items())), 'body': without_secrets(body), 'answered': status}, 'json')
        if status == 0:
            self.close_connection = True
            return self.connection.close()
        self.reply(status, content)

    do_GET = do_POST = do_PUT = do_PATCH = do_DELETE = serve


def received(query):
    kind, limit = query.get('kind', [''])[0], int(query.get('limit', ['20'])[0])
    files = sorted((file for file in SETTINGS.folder.glob((kind if re.fullmatch('[a-z]+', kind) else '*') + '/*') if file.parent.name != 'payments'), key=lambda file: file.name, reverse=True)[:limit]
    return [{'kind': file.parent.name, 'file': str(file)} | (json.loads(file.read_text()) if file.suffix == '.json' else letter(file)) for file in files]


def letter(file):
    message = email.message_from_bytes(file.read_bytes(), policy=email.policy.default)
    body = message.get_body(preferencelist=('html', 'plain'))
    return {'to': message['X-Test-Envelope-To'], 'subject': str(message['Subject']), 'from': str(message['From']), 'body': body.get_content() if body else ''}


class Catch(ThreadingHTTPServer):
    daemon_threads = True
    request_queue_size = 128

    def finish_request(self, request, client_address):
        request.settimeout(60)
        try:
            if request.recv(1, socket.MSG_PEEK) == b'\x16':
                hello = {}

                def choose(connection, name, _):
                    connection.context = context_for(name or 'nobody.invalid')
                    hello['name'] = name
                front = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
                front.sni_callback = choose
                context_for('nobody.invalid')
                front.load_cert_chain(SETTINGS.folder / ('.' + hashlib.sha256(b'nobody.invalid').hexdigest()[:16] + '.pem'))
                request = front.wrap_socket(request, server_side=True)
            super().finish_request(request, client_address)
        except (OSError, ssl.SSLError) as error:
            print('a connection was lost:', error, flush=True)


class Mail(socketserver.StreamRequestHandler):
    def say(self, line):
        self.wfile.write(line.encode() + b'\r\n')

    def handle(self):
        recipients = []
        self.say('220 mail of a test world')
        while line := self.rfile.readline():
            command = line.decode('utf-8', 'replace').strip()
            word = command[:4].upper()
            if word == 'EHLO':
                self.wfile.write(b'250-mail of a test world\r\n250-8BITMIME\r\n250 AUTH PLAIN LOGIN\r\n')
            elif word == 'AUTH':
                if command.upper() == 'AUTH LOGIN':
                    self.say('334 ' + base64.b64encode(b'Username:').decode()); self.rfile.readline()
                    self.say('334 ' + base64.b64encode(b'Password:').decode()); self.rfile.readline()
                elif command.upper() == 'AUTH PLAIN':
                    self.say('334 '); self.rfile.readline()
                self.say('235 welcome')
            elif word == 'RCPT':
                recipients.append(command.split(':', 1)[1].strip().strip('<>'))
                self.say('250 yes')
            elif word == 'DATA':
                wish = BEHAVIOUR.get('mail')
                if wish and wish['times'] > 0:
                    wish['times'] -= 1
                    time.sleep(wish['delay'])
                    self.say('451 the test asked for this')
                    recipients = []
                    continue
                self.say('354 go on')
                content = b''
                while (line := self.rfile.readline()) not in (b'.\r\n', b'.\n', b''):
                    content += line[1:] if line.startswith(b'..') else line
                write_down('mail', b'X-Test-Envelope-To: ' + ', '.join(recipients).encode() + b'\r\n' + content, 'eml')
                recipients = []
                self.say('250 kept')
            elif word == 'QUIT':
                return self.say('221 goodbye')
            else:
                self.say('250 yes')


class Names(socketserver.BaseRequestHandler):
    def handle(self):
        question, connection = self.request
        end = 12
        while question[end]:
            end += question[end] + 1
        asked = question[12:end + 5]
        is_v4 = struct.unpack('!H', question[end + 1:end + 3])[0] == 1
        reply = question[:2] + b'\x81\x80\x00\x01' + (b'\x00\x01' if is_v4 else b'\x00\x00') + b'\x00\x00\x00\x00' + asked
        connection.sendto(reply + (b'\xc0\x0c\x00\x01\x00\x01\x00\x00\x00\x3c\x00\x04' + socket.inet_aton('198.51.100.7') if is_v4 else b''), self.client_address)


class ThreadedMail(socketserver.ThreadingTCPServer):
    allow_reuse_address = daemon_threads = True


class ThreadedNames(socketserver.ThreadingUDPServer):
    allow_reuse_address = daemon_threads = True


os.umask(0o022)
servers = [ThreadedMail(('127.0.0.1', SETTINGS.mail), Mail), Catch(('127.0.0.1', SETTINGS.open), Outside), Catch(('127.0.0.1', SETTINGS.catch), Outside), ThreadedNames(('127.0.0.1', SETTINGS.names), Names)]
for server in servers:
    threading.Thread(target=server.serve_forever, daemon=True).start()
print('the outside is there', flush=True)
threading.Event().wait()
