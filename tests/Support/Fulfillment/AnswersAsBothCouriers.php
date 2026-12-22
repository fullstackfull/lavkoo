<?php

namespace Tests\Support\Fulfillment;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * M5AZN and Torod Point as two carriers that each serve several accounts, over faked HTTP, with every request they were sent kept.
 *
 * Each account has a book of its own, exactly as the carrier's does: an order made under one account is in no other account's list, and a
 * parcel asked about under another account is a parcel that carrier has never heard of. A call made with the wrong account therefore fails
 * here the way it would fail there, instead of being answered by a fake that answers anybody.
 *
 * Which account a call belongs to is read from what it carries: the bearer token (M5AZN), the warehouse user name (Torod Point's
 * fulfillment API) and the company id (Torod Point's last-mile API).
 */
trait AnswersAsBothCouriers
{
    /** Where the Saudi company's accounts are: the carriers' real addresses, named here because this is what answers in their place. */
    protected const SAUDI_SELLER_HOST = 'm5azn.com';
    protected const SAUDI_WAREHOUSE_HOST = 'apisv5.logestechs.com';
    protected const SAUDI_LASTMILE_HOST = 'apisv2.logestechs.com';

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string}> every request either carrier was sent, in order */
    protected array $wire = [];

    /** @var array<string, array<string, array{invoice: string, barcode: string, package: string, status: string, cod: mixed}>> warehouse orders per company */
    private array $warehouse = [];

    /** @var array<string, array<string, array{id: string, platform_order_id: string, status: string}>> M5AZN orders per seller account */
    private array $sellerOrders = [];

    /** @var list<string> our own references whose creation is taken and never answered */
    protected array $creationsLeftUnanswered = [];

    /** @var list<string> seller accounts whose current token is refused once, as an expired one is */
    protected array $tokensToRefuse = [];

    /** @var array<string, list<array<string, mixed>>> the catalogue each account serves, by company id or by seller e-mail */
    protected array $catalogueOf = [];

    /** @var array<string, list<array<string, mixed>>> the cities each account delivers to, by company id */
    protected array $citiesOf = [];

    /** @var list<string> companies the warehouse API answers with a failure of its own */
    protected array $warehouseIsDownFor = [];

    protected function bothCouriersAnswer(): void
    {
        Http::fake(function (Request $request): PromiseInterface {
            $this->wire[] = [
                'method' => $request->method(),
                'url' => $request->url(),
                'headers' => $this->headersOf($request),
                'body' => $request->body(),
            ];

            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            return Str::contains($path, ['/guests/', '/public/fulfillment/', '/addresses/'])
                ? $this->torodPointAnswers($request, $path)
                : $this->m5aznAnswers($request, $path);
        });
    }

    /** @return array<string, string> what our clients put on the request, without what the HTTP library adds */
    private function headersOf(Request $request): array
    {
        $headers = [];
        foreach ($request->headers() as $name => $values) {
            if (!in_array(strtolower($name), ['user-agent', 'content-length'], true)) {
                $headers[$name] = implode(', ', $values);
            }
        }
        ksort($headers);

        return $headers;
    }

    private function m5aznAnswers(Request $request, string $path): PromiseInterface
    {
        if (str_ends_with($path, '/auth/login')) {
            return Http::response(['success' => true, 'data' => ['accessToken' => self::tokenOf((string) $request['email'])]]);
        }

        $seller = self::sellerNamedBy($request->header('Authorization')[0] ?? '');
        if (in_array($seller, $this->tokensToRefuse, true)) {
            $this->tokensToRefuse = array_values(array_diff($this->tokensToRefuse, [$seller]));

            return Http::response(['message' => 'Unauthenticated.'], 401);
        }

        return match (true) {
            $request->method() === 'POST' && str_ends_with($path, '/orders') => $this->takeSellerOrder($seller, $request),
            str_contains($path, '/myproductlist') => Http::response(['data' => (int) ($request->data()['page'] ?? 1) > 1 ? [] : ($this->catalogueOf[$seller] ?? [])]),
            str_contains($path, '/qty-changed') => Http::response(['data' => $this->catalogueOf[$seller] ?? []]),
            str_ends_with($path, '/v1/orders') => Http::response(['data' => array_values($this->sellerOrders[$seller] ?? [])]),
            default => $this->sellerOrder($seller, basename($path)),
        };
    }

    private function takeSellerOrder(string $seller, Request $request): PromiseInterface
    {
        $ours = (string) $request['id'];
        $id = (string) (9000 + count($this->sellerOrders[$seller] ?? []) + 1);
        $this->sellerOrders[$seller][$id] = ['id' => $id, 'platform_order_id' => $ours, 'status' => 'shipped'];

        return in_array($ours, $this->creationsLeftUnanswered, true) ? Http::response('', 502) : Http::response(['success' => true, 'data' => ['id' => $id]]);
    }

    private function sellerOrder(string $seller, string $id): PromiseInterface
    {
        $order = $this->sellerOrders[$seller][$id] ?? null;

        return $order === null ? Http::response(['message' => 'Order not found.'], 404) : Http::response(['data' => $order]);
    }

    private function torodPointAnswers(Request $request, string $path): PromiseInterface
    {
        $company = $request->header('company-id')[0] ?? '';

        return match (true) {
            in_array($company, $this->warehouseIsDownFor, true) => Http::response(['message' => 'Service unavailable.'], 503),
            str_ends_with($path, '/addresses/cities') => Http::response(['data' => $this->citiesOf[$company] ?? [], 'total' => count($this->citiesOf[$company] ?? [])]),
            $request->method() === 'POST' && str_ends_with($path, '/fulfillment/order') => $this->takeWarehouseOrder($company, $request),
            str_ends_with($path, '/fulfillment/order') => Http::response(['data' => array_map(
                static fn (array $order): array => ['invoiceNumber' => $order['invoice'], 'barcode' => $order['barcode'], 'status' => $order['status']],
                array_values($this->warehouse[$company] ?? []),
            )]),
            str_ends_with($path, '/fulfillment/product') => Http::response(['data' => $this->catalogueOf[$company] ?? []]),
            str_ends_with($path, '/packages/status') => $this->packageStatus($company, (string) ($request->data()['barcode'] ?? '')),
            str_ends_with($path, '/cancel') => $this->packageOf($company, basename(dirname($path))) === null ? Http::response(['message' => 'Package not found.'], 404) : Http::response([]),
            str_ends_with($path, '/packages/pdf') => $this->packageOf($company, (string) ($request['barcodes'][0] ?? '')) === null
                ? Http::response(['message' => 'Package not found.'], 404)
                : Http::response(['url' => 'https://labels.s3.amazonaws.com/' . $request['barcodes'][0] . '.pdf']),
            default => Http::response(['message' => 'Not found.'], 404),
        };
    }

    private function takeWarehouseOrder(string $company, Request $request): PromiseInterface
    {
        $number = $company . str_pad((string) (count($this->warehouse[$company] ?? []) + 1), 4, '0', STR_PAD_LEFT);
        $this->warehouse[$company][(string) $request['invoiceNumber']] = [
            'invoice' => (string) $request['invoiceNumber'], 'barcode' => 'O' . $number, 'package' => 'P' . $number, 'status' => 'CREATED', 'cod' => $request['cod'],
        ];

        return in_array((string) $request['invoiceNumber'], $this->creationsLeftUnanswered, true)
            ? Http::response('', 502)
            : Http::response(['id' => (int) $number, 'barcode' => 'O' . $number]);
    }

    private function packageStatus(string $company, string $barcode): PromiseInterface
    {
        $order = $this->packageOf($company, $barcode);

        return $order === null ? Http::response(['message' => 'Package not found.'], 404) : Http::response(['status' => $order['status'], 'cod' => $order['cod']]);
    }

    /** @return array{invoice: string, barcode: string, package: string, status: string, cod: mixed}|null */
    private function packageOf(string $company, string $barcode): ?array
    {
        return collect($this->warehouse[$company] ?? [])->firstWhere('package', $barcode);
    }

    /** What the carrier now says of the parcel our reference names, wherever that parcel is. */
    protected function theParcelIsNow(string $invoice, string $status): void
    {
        foreach ($this->warehouse as $company => $orders) {
            if (isset($orders[$invoice])) {
                $this->warehouse[$company][$invoice]['status'] = $status;
            }
        }
    }

    /** @return array{invoice: string, barcode: string, package: string, status: string, cod: mixed} the warehouse's own record of the parcel our reference names */
    protected function warehouseRecordOf(string $invoice): array
    {
        return collect($this->warehouse)->collapse()->firstWhere('invoice', $invoice);
    }

    /** A token M5AZN would issue to this seller account: it names the account, and it lapses long after any test. */
    protected static function tokenOf(string $email): string
    {
        $encode = static fn (array $data): string => rtrim(strtr(base64_encode((string) json_encode($data)), '+/', '-_'), '=');

        return $encode(['typ' => 'JWT', 'alg' => 'RS256']) . '.' . $encode(['sub' => $email, 'exp' => 4102444800]) . '.signature';
    }

    private static function sellerNamedBy(string $authorization): string
    {
        $claims = explode('.', str_replace('Bearer ', '', $authorization))[1] ?? '';

        return (string) (json_decode((string) base64_decode(strtr($claims, '-_', '+/'), true), true)['sub'] ?? '');
    }
}
