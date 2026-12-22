<?php

namespace Tests\Support;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LogicException;

/**
 * MyFatoorah with more than one merchant on it, for the tests that ask whose account a call was made as.
 *
 * A merchant is a host and a key. Each keeps a book of its own and knows nothing of another's: a key taken to another country's host is not known
 * there, and an invoice, a payment or a refund of another merchant is not found. So a call made as the wrong account is answered here the way the
 * provider would answer it and not by luck the right way, and two merchants number their invoices, and their payments, alike.
 *
 * Every call is written down as it left the server -- method, address, key, headers and body -- for a test to read. Nothing here ever reaches the
 * network.
 */
final class MyFatoorahMerchants
{
    /** The provider's own hosts, named here because here is where every call to one is answered: a test that means one takes it from its stand-in. */
    public const SANDBOX = 'apitest.myfatoorah.com';

    public const SAUDI_ARABIA = 'api-sa.myfatoorah.com';

    public const KUWAIT = 'api.myfatoorah.com';

    /** @var list<array{method: string, url: string, key: string, headers: array<string, list<string>>, body: string}> */
    private array $calls = [];

    /** @var array<string, list<array<string, mixed>>> by merchant, the invoices it issued */
    private array $books = [];

    /** @var array<string, int> by merchant, how many payments it has taken */
    private array $payments = [];

    private int $refunds = 0;

    private int $firstNumber = 1;

    private bool $theNextAnswerIsLost = false;

    /** @var array<string, list<array<string, string>>> by merchant, the payment methods it has enabled */
    private array $methods = [];

    /** @var list<array{string, string}> a merchant and a path it may not use: whatever it asks there is answered 404 */
    private array $notAllowed = [];

    private bool $theNextCallIsLost = false;

    /** A merchant account of this host and key, beside the ones already open. */
    public function open(string $host, string $key, array $methods = [['ApiName' => 'KNET', 'Name' => 'KNET']]): self
    {
        $this->books["{$host}|{$key}"] = [];
        $this->methods["{$host}|{$key}"] = $methods;
        $this->payments["{$host}|{$key}"] = 0;

        return $this;
    }

    /** The same merchant under a new key: the old one stops working and its book stays its book. */
    public function replaceTheKey(string $host, string $old, string $new): void
    {
        foreach (['books', 'methods', 'payments'] as $kept) {
            $this->{$kept}["{$host}|{$new}"] = $this->{$kept}["{$host}|{$old}"];
            unset($this->{$kept}["{$host}|{$old}"]);
        }
    }

    /** What the invoices and the payments of each merchant are numbered from, for a run held against a recording that began there. */
    public function numberFrom(int $number): void
    {
        $this->firstNumber = $number;
    }

    /** From here on these merchants answer every call that leaves the server, and nobody else does. */
    public function answer(): self
    {
        Http::fake(fn (Request $request): PromiseInterface => $this->answerTo($request));

        return $this;
    }

    /** The next call is received and acted on, and its answer never arrives. */
    public function loseTheNextAnswer(): void
    {
        $this->theNextAnswerIsLost = true;
    }

    /** The next call never arrives, so nothing is done about it. From the server's side it looks exactly like an answer that was lost. */
    public function loseTheNextCall(): void
    {
        $this->theNextCallIsLost = true;
    }

    /** A path this merchant is not given, which from the server's side looks exactly like an invoice that does not exist. */
    public function doNotAllow(string $host, string $key, string $path): void
    {
        $this->notAllowed[] = ["{$host}|{$key}", $path];
    }

    /**
     * The customer pays the invoice made for this reference, at the merchant that issued it. Answers the id of the payment.
     *
     * @param string|null $amount what they paid, when it is not what the invoice asked for
     */
    public function customerPays(string $reference, ?string $amount = null): string
    {
        foreach ($this->books as $merchant => $invoices) {
            foreach ($invoices as $position => $invoice) {
                if ($invoice['reference'] === $reference) {
                    $this->books[$merchant][$position]['paid'] = $amount ?? $invoice['amount'];

                    return $this->books[$merchant][$position]['payment_id'] = 'PAY-' . ($this->firstNumber + $this->payments[$merchant]++);
                }
            }
        }

        throw new LogicException("No merchant issued an invoice for {$reference}.");
    }

    /**
     * What left the server since this was last asked, and it is forgotten.
     *
     * @return list<array{method: string, url: string, key: string, headers: array<string, list<string>>, body: string}>
     */
    public function calls(): array
    {
        [$calls, $this->calls] = [$this->calls, []];

        return $calls;
    }

    /** @return list<array<string, mixed>> the invoices this merchant issued, in the order it issued them */
    public function bookOf(string $host, string $key): array
    {
        return $this->books["{$host}|{$key}"];
    }

    private function answerTo(Request $request): PromiseInterface
    {
        $host = (string) parse_url($request->url(), PHP_URL_HOST);
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $key = substr((string) ($request->header('Authorization')[0] ?? ''), strlen('Bearer '));
        $this->calls[] = [
            'method' => $request->method(),
            'url' => $request->url(),
            'key' => $key,
            'headers' => $request->headers(),
            'body' => $request->body(),
        ];

        if ($this->theNextCallIsLost) {
            $this->theNextCallIsLost = false;

            return (Factory::failedConnection())($request);
        }

        [$status, $message, $data] = match (true) {
            !isset($this->books["{$host}|{$key}"]) => [401, 'The key is not one of this host.', []],
            !$this->isAllowed(merchant: "{$host}|{$key}", path: $path) => self::notFound(),
            default => $this->answerOf(merchant: "{$host}|{$key}", method: $request->method(), path: $path, body: $request->data()),
        };

        if ($this->theNextAnswerIsLost) {
            $this->theNextAnswerIsLost = false;

            return (Factory::failedConnection())($request);
        }

        return Http::response(['IsSuccess' => $status < 300, 'Message' => $message, 'ValidationErrors' => null, 'Data' => $data], $status);
    }

    private function isAllowed(string $merchant, string $path): bool
    {
        foreach ($this->notAllowed as [$ofMerchant, $notAllowed]) {
            if ($ofMerchant === $merchant && str_starts_with($path, $notAllowed)) {
                return false;
            }
        }

        return true;
    }

    /** @return array{0: int, 1: string, 2: array<string, mixed>} */
    private function answerOf(string $merchant, string $method, string $path, array $body): array
    {
        $last = rawurldecode(basename($path));

        return match (true) {
            $method === 'POST' && $path === '/v3/payments' => $this->issue(merchant: $merchant, order: $body['Order']),
            $method === 'POST' && $path === '/v3/refunds' => $this->giveBack(merchant: $merchant, refund: $body),
            $path === '/v3/payment-methods' => [200, '', ['PaymentMethods' => $this->methods[$merchant]]],
            str_starts_with($path, '/v3/invoices/external/') => $this->invoiceWhere(merchant: $merchant, column: 'reference', value: $last),
            str_starts_with($path, '/v3/invoices/') => $this->invoiceWhere(merchant: $merchant, column: 'invoice_id', value: $last),
            str_starts_with($path, '/v3/payments/') => $this->paymentOf(merchant: $merchant, paymentId: $last),
            default => self::notFound(),
        };
    }

    private function issue(string $merchant, array $order): array
    {
        $invoice = [
            'invoice_id' => 'INV-' . ($this->firstNumber + count($this->books[$merchant])),
            'reference' => (string) $order['ExternalIdentifier'],
            'amount' => (string) $order['Amount'],
            'currency' => (string) $order['Currency'],
            'payment_id' => null,
            'paid' => null,
            'given_back' => 0.0,
        ];
        $this->books[$merchant][] = $invoice;

        return [201, '', [
            'InvoiceId' => $invoice['invoice_id'],
            'PaymentId' => null,
            'PaymentURL' => 'https://portal.myfatoorah.com/pay/' . $invoice['reference'],
        ]];
    }

    private function invoiceWhere(string $merchant, string $column, string $value): array
    {
        $position = $this->positionWhere(merchant: $merchant, column: $column, value: $value);

        if ($position === null) {
            return self::notFound();
        }

        $invoice = $this->books[$merchant][$position];

        return [200, '', array_filter([
            'Invoice' => [
                'Id' => $invoice['invoice_id'],
                'Status' => $invoice['payment_id'] === null ? 'PENDING' : 'PAID',
                'ExternalIdentifier' => $invoice['reference'],
            ],
            'Transaction' => $invoice['payment_id'] === null ? null : ['PaymentId' => $invoice['payment_id'], 'Status' => 'SUCCESS'],
        ])];
    }

    private function paymentOf(string $merchant, string $paymentId): array
    {
        $position = $this->positionWhere(merchant: $merchant, column: 'payment_id', value: $paymentId);

        if ($position === null) {
            return self::notFound();
        }

        $invoice = $this->books[$merchant][$position];

        return [200, '', [
            'Invoice' => ['Id' => $invoice['invoice_id'], 'Status' => 'PAID', 'ExternalIdentifier' => $invoice['reference']],
            'Transaction' => ['PaymentId' => $paymentId, 'Status' => 'SUCCESS', 'PaymentMethod' => 'CARD', 'Error' => ['Code' => '', 'Message' => '']],
            'Amount' => [
                'BaseCurrency' => $invoice['currency'],
                'ValueInBaseCurrency' => $invoice['paid'],
                'DisplayCurrency' => $invoice['currency'],
                'ValueInDisplayCurrency' => $invoice['paid'],
                'PayCurrency' => $invoice['currency'],
                'ValueInPayCurrency' => $invoice['paid'],
            ],
        ]];
    }

    /** A merchant gives back what it took and no more, and only for a payment of its own. */
    private function giveBack(string $merchant, array $refund): array
    {
        $position = $this->positionWhere(merchant: $merchant, column: 'payment_id', value: (string) $refund['PaymentId']);

        if ($position === null) {
            return self::notFound();
        }

        $invoice = &$this->books[$merchant][$position];
        $givenBack = round($invoice['given_back'] + (float) $refund['Amount'], 3);

        if ($givenBack > (float) $invoice['paid']) {
            return [400, 'More than this payment took.', []];
        }

        $invoice['given_back'] = $givenBack;
        $id = ++$this->refunds;

        return [201, '', ['Refund' => ['Id' => "R-{$id}", 'Reference' => "RR-{$id}", 'Status' => 'Pending', 'InvoiceId' => $invoice['invoice_id']]]];
    }

    private function positionWhere(string $merchant, string $column, string $value): ?int
    {
        foreach ($this->books[$merchant] as $position => $invoice) {
            if ($invoice[$column] === $value) {
                return $position;
            }
        }

        return null;
    }

    /** @return array{0: int, 1: string, 2: array<string, mixed>} */
    private static function notFound(): array
    {
        return [404, 'Not found.', []];
    }
}
