<?php

namespace App\Services\Payments\Local\MtnCash;

use App\Services\Payments\AddressOfAProvider;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Local\ProviderReply;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use SensitiveParameter;

/** One signed call of a terminal. What it sends may hold a phone and a code, so nothing of a call is ever written anywhere. */
final class MtnCashClient
{
    public function __construct(private readonly AddressOfAProvider $addresses)
    {
    }

    /** @param array<string, int|string> $body */
    public function ask(AccountInUse $account, string $name, #[SensitiveParameter] array $body): ?ProviderReply
    {
        $text = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR);
        $key = openssl_pkey_get_private((string) $account->secret('private_key'));

        if ($key === false || !openssl_sign($text, $signature, $key, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        $address = rtrim((string) $account->secret('api_url'), '/');
        $connection = $this->addresses->connection(gateway: $account->gateway, address: $address);

        return $connection === null ? null : ProviderReply::to(static fn (PendingRequest $http): Response => $http
            ->withOptions($connection)
            ->withHeaders([
                'Subject' => (string) $account->secret('terminal_id'),
                'Request-Name' => $name,
                'X-Signature' => base64_encode($signature),
                'Accept-Language' => 'en',
            ])
            ->withBody($text, 'application/json')
            ->post($address));
    }

    public function invoice(AccountInUse $account, int $number): ?ProviderReply
    {
        $reply = $this->ask(account: $account, name: 'pos_web/invoice/get', body: ['Invoice' => $number]);

        // MTN answers with the invoice inside `Receipt`.
        return $reply?->isGood() === true && is_array($reply->field('Receipt')) && in_array($reply->text('Errno'), ['', '0'], true)
            ? ProviderReply::holding(fields: $reply->field('Receipt'))
            : $reply;
    }
}
