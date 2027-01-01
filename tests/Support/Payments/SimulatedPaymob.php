<?php

namespace Tests\Support\Payments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Answers as Paymob's documentation says it does (read on 2026-12-31), one server for each region, and is not Paymob: what passes here has been verified
 * with nobody. The status of an inquiry that finds nothing is not documented; the 404 here is made up.
 */
final class SimulatedPaymob
{
    /** @var array<string, array{host: string, secret: string, api: string, hmac: string, integrations: array<int, array{currency: string, live: bool}>}> by merchant */
    private array $merchants = [];

    /** @var array<int, array<string, mixed>> */
    private array $transactions = [];

    /** @var array<string, array<string, mixed>> by our reference */
    public array $intentions = [];

    /** @var list<array{host: string, path: string, body: array<string, mixed>, authorization: string}> */
    public array $asked = [];

    /** @var array<string, array<string, mixed>> links by our reference */
    public array $links = [];

    /** @var array<int, array<int, list<array<string, mixed>>>>|null by integration number and amount, as the published widget reads them; null: no answer */
    public ?array $bankPlans = [];

    private bool $losesTheNextAnswer = false;

    private int $next = 192036400;

    public static function open(): self
    {
        $paymob = new self();
        Http::preventStrayRequests();
        Http::fake(static fn (Sent $sent) => $paymob->answer(sent: $sent));

        return $paymob;
    }

    /** @param array<int, array{currency: string, live: bool}> $integrations */
    public function merchant(string $id, string $host, string $secret, string $api, string $hmac, array $integrations): void
    {
        $this->merchants[$id] = compact('host', 'secret', 'api', 'hmac', 'integrations');
    }

    /** The request is carried out and its answer never arrives. */
    public function loseTheNextAnswer(): void
    {
        $this->losesTheNextAnswer = true;
    }

    /** @param array<string, mixed> $as what differs from a plain card payment that went through */
    public function pay(string $ourReference, array $as = []): int
    {
        $intention = $this->intentions[$ourReference] ?? $this->links[$ourReference];
        $id = $this->next++;
        $this->transactions[$id] = array_replace([
            'id' => $id,
            'pending' => false,
            'amount_cents' => $intention['amount'],
            'success' => true,
            'is_auth' => false,
            'is_capture' => false,
            'is_standalone_payment' => true,
            'is_voided' => false,
            'is_refunded' => false,
            'is_3d_secure' => true,
            'integration_id' => $intention['payment_methods'][0],
            'profile_id' => (int) $intention['merchant'],
            'has_parent_transaction' => false,
            'order' => ['id' => $intention['order'], 'merchant_order_id' => $ourReference],
            'created_at' => '2026-12-31T10:20:30.123456',
            'currency' => $intention['currency'],
            'source_data' => ['pan' => '2346', 'type' => 'card', 'sub_type' => 'MasterCard'],
            'is_void' => false,
            'is_refund' => false,
            'error_occured' => false,
            'refunded_amount_cents' => 0,
            'captured_amount' => 0,
            'is_live' => $this->merchants[$intention['merchant']]['integrations'][$intention['payment_methods'][0]]['live'],
            'owner' => 302852,
            'parent_transaction' => null,
        ], $as);

        return $id;
    }

    /** @param array<string, mixed> $as */
    public function change(int $transaction, array $as): void
    {
        $this->transactions[$transaction] = array_replace($this->transactions[$transaction], $as);
    }

    /** @param array<string, mixed> $as what is changed after it was signed */
    public function notification(int $transaction, array $as = [], ?string $signedWith = null): Request
    {
        $told = $this->transactions[$transaction];
        $body = json_encode(['type' => 'TRANSACTION', 'obj' => array_replace($told, $as)]);

        return Request::create('/told?hmac=' . $this->signature(of: $told, orderAt: ['order', 'id'], secret: $signedWith), 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: $body);
    }

    public function savedCard(string $merchant): Request
    {
        $card = ['card_subtype' => 'Visa', 'created_at' => '2026-12-31T10:20:30.1', 'email' => 'a@example.com', 'id' => 5, 'masked_pan' => 'xxxx-2346', 'merchant_id' => (int) $merchant, 'order_id' => 9, 'token' => 'made-up'];

        return Request::create('/told?hmac=' . hash_hmac('sha512', implode('', $card), $this->merchants[$merchant]['hmac']), 'POST', content: json_encode(['type' => 'TOKEN', 'obj' => $card]));
    }

    public function wayBack(int $transaction): Request
    {
        $told = $this->transactions[$transaction];
        $flat = array_map(static fn (mixed $value): string => is_bool($value) ? ($value ? 'true' : 'false') : (string) $value, array_filter($told, static fn (mixed $value): bool => is_scalar($value)));
        $flat += ['order' => (string) $told['order']['id'], 'merchant_order_id' => $told['order']['merchant_order_id']];

        // Written with dots, as Paymob writes them.
        return Request::create('/back?' . http_build_query($flat + [
            'source_data.pan' => $told['source_data']['pan'], 'source_data.sub_type' => $told['source_data']['sub_type'], 'source_data.type' => $told['source_data']['type'],
            'hmac' => $this->signature(of: $told, orderAt: ['order', 'id'], secret: null),
        ]));
    }

    /** @param array<string, mixed> $of */
    private function signature(array $of, array $orderAt, ?string $secret): string
    {
        $say = static fn (mixed $value): string => is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        $text = $say($of['amount_cents']) . $of['created_at'] . $of['currency'] . $say($of['error_occured']) . $say($of['has_parent_transaction']) . $of['id'] . $of['integration_id']
            . $say($of['is_3d_secure']) . $say($of['is_auth']) . $say($of['is_capture']) . $say($of['is_refunded']) . $say($of['is_standalone_payment']) . $say($of['is_voided'])
            . $of[$orderAt[0]][$orderAt[1]] . $of['owner'] . $say($of['pending']) . $of['source_data']['pan'] . $of['source_data']['sub_type'] . $of['source_data']['type'] . $say($of['success']);

        return hash_hmac('sha512', $text, $secret ?? $this->merchants[(string) $of['profile_id']]['hmac']);
    }

    private function answer(Sent $sent): mixed
    {
        $address = parse_url($sent->url());
        $host = $address['scheme'] . '://' . $address['host'];
        $body = $sent->isMultipart() ? array_column($sent->data(), 'contents', 'name') : $sent->data();
        $authorization = $sent->header('Authorization')[0] ?? '';
        $this->asked[] = ['host' => $host, 'path' => $address['path'], 'body' => $body, 'authorization' => $authorization];

        $answer = match (true) {
            $address['path'] === '/v1/intention/' => $this->intend(merchant: $this->merchantBy(host: $host, key: 'secret', value: str_replace('Token ', '', $authorization)), body: $body),
            $address['path'] === '/api/auth/tokens' => $this->token(merchant: $this->merchantBy(host: $host, key: 'api', value: $body['api_key'] ?? '')),
            $address['path'] === '/api/ecommerce/orders/transaction_inquiry' => $this->inquire(merchant: $this->merchantOfToken(host: $host, authorization: $authorization), find: fn (array $one): bool => isset($body['order_id'])
                ? (string) $one['order']['id'] === (string) $body['order_id']
                : $one['order']['merchant_order_id'] === $body['merchant_order_id']),
            $address['path'] === '/api/ecommerce/installment-plans/product' => $this->bankPlans === null
                ? Http::response(['detail' => 'not now'], 503)
                : Http::response(['data' => $this->bankPlans[$body['integration_id']][$body['amount_cents']] ?? []]),
            $address['path'] === '/api/ecommerce/payment-links' => $this->linked(merchant: $this->merchantOfToken(host: $host, authorization: $authorization), body: $body, host: $host),
            $address['path'] === '/api/ecommerce/payment-links/cancel' => $this->unlinked(merchant: $this->merchantOfToken(host: $host, authorization: $authorization), link: (string) $body['payment_link_id']),
            str_starts_with($address['path'], '/api/acceptance/transactions/') => $this->inquire(merchant: $this->merchantOfToken(host: $host, authorization: $authorization), find: fn (array $one): bool => (string) $one['id'] === basename($address['path'])),
            $address['path'] === '/api/acceptance/void_refund/refund' => $this->giveBack(merchant: $this->merchantBy(host: $host, key: 'secret', value: str_replace('Token ', '', $authorization)), body: $body),
            default => Http::response(['detail' => 'no such address'], 404),
        };

        if ($this->losesTheNextAnswer) {
            $this->losesTheNextAnswer = false;

            throw new ConnectionException('cut');
        }

        return $answer;
    }

    private function merchantBy(string $host, string $key, string $value): ?string
    {
        foreach ($this->merchants as $id => $merchant) {
            if ($merchant['host'] === $host && $merchant[$key] === $value) {
                return (string) $id;
            }
        }

        return null;
    }

    private function merchantOfToken(string $host, string $authorization): ?string
    {
        $id = str_replace('Bearer made-up-token-of-', '', $authorization);

        return ($this->merchants[$id]['host'] ?? null) === $host ? $id : null;
    }

    private function token(?string $merchant): mixed
    {
        return $merchant === null ? Http::response(['detail' => 'incorrect credentials'], 403) : Http::response(['token' => 'made-up-token-of-' . $merchant, 'profile' => ['id' => (int) $merchant]], 201);
    }

    /** @param array<string, mixed> $body */
    private function intend(?string $merchant, array $body): mixed
    {
        if ($merchant === null) {
            return Http::response(['detail' => 'Authentication credentials were not provided.'], 401);
        }

        $billing = $body['billing_data'] ?? [];
        $known = $this->merchants[$merchant]['integrations'];

        return match (true) {
            array_diff($body['payment_methods'], array_keys($known)) !== [] => Http::response(['detail' => 'Integration ID does not exist'], 404),
            array_diff(['first_name', 'last_name', 'email', 'phone_number'], array_keys(array_filter($billing))) !== [] => Http::response(['billing_data' => ['This field is required.']], 400),
            array_sum(array_column($body['items'], 'amount')) !== $body['amount'] => Http::response(['items' => ['The sum of the items is not the amount.']], 400),
            isset($this->intentions[$body['special_reference']]) => Http::response(['special_reference' => ['already exists']], 400),
            default => $this->intended(merchant: $merchant, body: $body, known: $known),
        };
    }

    /**
     * @param array<string, mixed> $body
     * @param array<int, array{currency: string, live: bool}> $known
     */
    private function intended(string $merchant, array $body, array $known): mixed
    {
        $order = $this->next++;
        $this->intentions[$body['special_reference']] = $body + ['merchant' => $merchant, 'order' => $order];

        return Http::response([
            'id' => 'pi_test_' . $order,
            'client_secret' => 'egy_csk_test_' . $order,
            'intention_order_id' => $order,
            'special_reference' => $body['special_reference'],
            'status' => 'intended',
            'confirmed' => false,
            'payment_methods' => array_map(static fn (int $number): array => ['integration_id' => $number, 'method_type' => 'online'] + $known[$number], $body['payment_methods']),
        ], 201);
    }

    /** @param array<string, string> $body */
    private function linked(?string $merchant, array $body, string $host): mixed
    {
        $number = (int) ($body['payment_methods'] ?? 0);
        $known = $this->merchants[$merchant]['integrations'][$number] ?? null;

        if ($merchant === null || $known === null || ($known['live'] ? 'true' : 'false') !== $body['is_live']) {
            return $merchant === null ? Http::response(['detail' => 'incorrect credentials'], 401) : Http::response(['detail' => 'Integration ID/Name does not exist in our system .'], 404);
        }
        if (isset($this->links[$body['reference_id']])) {
            return Http::response(['message' => 'Reference ID already exists.'], 400);
        }

        $order = $this->next++;
        $link = $this->next++;
        $this->links[$body['reference_id']] = ['amount' => (int) $body['amount_cents'], 'currency' => $known['currency'], 'payment_methods' => [$number], 'merchant' => $merchant, 'order' => $order, 'link' => $link, 'ended' => false] + $body;

        return Http::response(['id' => $link, 'currency' => null, 'reference_id' => $body['reference_id'], 'amount_cents' => (int) $body['amount_cents'], 'expires_at' => $body['expires_at'], 'client_url' => $host . '/api/ecommerce/payment-links/unrestricted?token=made-up-' . $link, 'state' => 'created', 'order' => $order]);
    }

    private function unlinked(?string $merchant, string $link): mixed
    {
        foreach ($this->links as $reference => $one) {
            if ($one['merchant'] === $merchant && (string) $one['link'] === $link) {
                $this->links[$reference]['ended'] = true;

                return Http::response(['success' => true, 'message' => 'Canceled by merchant', 'payment_link_id' => (int) $link]);
            }
        }

        return Http::response(['detail' => 'Not found.'], 404);
    }

    private function inquire(?string $merchant, \Closure $find): mixed
    {
        if ($merchant === null) {
            return Http::response(['detail' => 'Authentication credentials were not provided.'], 401);
        }

        $found = array_filter($this->transactions, static fn (array $one): bool => (string) $one['profile_id'] === $merchant && $find($one));

        return $found === [] ? Http::response(['detail' => 'Not found.'], 404) : Http::response(end($found));
    }

    /** @param array<string, mixed> $body */
    private function giveBack(?string $merchant, array $body): mixed
    {
        $parent = $this->transactions[(int) $body['transaction_id']] ?? null;

        if ($merchant === null || $parent === null || (string) $parent['profile_id'] !== $merchant) {
            return Http::response(['message' => 'Transaction not found'], 404);
        }

        $given = $parent['refunded_amount_cents'] + $body['amount_cents'];

        if ($given > $parent['amount_cents']) {
            return Http::response(['message' => 'Requested Refund Amount is greater than the maximum refund amount permissible.'], 400);
        }

        $id = $this->next++;
        $this->change(transaction: $parent['id'], as: ['is_refunded' => true, 'refunded_amount_cents' => $given]);
        $this->transactions[$id] = array_replace($parent, ['id' => $id, 'is_refund' => true, 'is_refunded' => false, 'refunded_amount_cents' => 0, 'amount_cents' => $body['amount_cents'], 'has_parent_transaction' => true, 'parent_transaction' => $parent['id']]);

        return Http::response($this->transactions[$id]);
    }
}
