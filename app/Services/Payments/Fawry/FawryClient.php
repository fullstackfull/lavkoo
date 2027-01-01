<?php

namespace App\Services\Payments\Fawry;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Local\ProviderReply;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** The calls to Fawry. An account for trying is called at Fawry's staging and a real one at its production, and nothing else says which. */
final class FawryClient
{
    private const STAGING = 'https://atfawry.fawrystaging.com';

    private const PRODUCTION = 'https://www.atfawry.com';

    /** @param array<string, mixed> $charge */
    public function charge(AccountInUse $account, FawryWay $way, array $charge): ProviderReply
    {
        // Wallets have an address of their own.
        return $this->post(account: $account, path: $way === FawryWay::WALLET ? '/ECommerceWeb/api/payments/charge' : '/ECommerceWeb/Fawry/payments/charge', body: $charge);
    }

    /**
     * Fawry answers with the address of the page as plain text, so it is read beside the reply.
     *
     * @param array<string, mixed> $charge
     * @return array{0: ProviderReply, 1: string|null} the address only where it is one of Fawry's own
     */
    public function page(AccountInUse $account, array $charge): array
    {
        $address = null;
        $reply = ProviderReply::to(static function (PendingRequest $http) use ($account, $charge, &$address): Response {
            $response = $http->post(self::host(account: $account) . '/fawrypay-api/api/payments/init', $charge);
            $said = $response->json();
            $address = $response->successful() ? trim(is_string($said) ? $said : $response->body()) : null;

            return $response;
        });

        return [$reply, $address !== null && self::isOfFawry(address: $address, account: $account) ? $address : null];
    }

    public function status(AccountInUse $account, string $reference): ProviderReply
    {
        $merchant = (string) $account->secret('merchant_code');

        return ProviderReply::to(static fn (PendingRequest $http): Response => $http->get(self::host(account: $account) . '/ECommerceWeb/Fawry/payments/status/v2', [
            'merchantCode' => $merchant,
            'merchantRefNumber' => $reference,
            'signature' => FawrySignature::of((string) $account->secret('secure_key'), $merchant, $reference),
        ]));
    }

    /** What the banks give this merchant. Fawry wants no signature here. */
    public function bankPlans(AccountInUse $account): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $http): Response => $http->get(self::host(account: $account) . '/ECommerceWeb/api/merchant/installment-plans', [
            'accountNumber' => (string) $account->secret('merchant_code'),
        ]));
    }

    public function refund(AccountInUse $account, string $number, string $amount): ProviderReply
    {
        $merchant = (string) $account->secret('merchant_code');

        return $this->post(account: $account, path: '/ECommerceWeb/Fawry/payments/refund', body: [
            'merchantCode' => $merchant,
            'referenceNumber' => $number,
            'refundAmount' => $amount,
            'signature' => FawrySignature::of((string) $account->secret('secure_key'), $merchant, $number, $amount),
        ]);
    }

    /** Ends a number nobody paid yet. */
    public function cancelUnpaid(AccountInUse $account, string $number, string $language): ProviderReply
    {
        $merchant = (string) $account->secret('merchant_code');

        return $this->post(account: $account, path: '/ECommerceWeb/api/orders/cancel-unpaid-order', body: [
            'orderRefNo' => $number,
            'merchantAccount' => $merchant,
            'lang' => $language,
            'signature' => FawrySignature::of((string) $account->secret('secure_key'), $number, $merchant, $language),
        ]);
    }

    /** Lets go of money a bank only holds. */
    public function voidAuthorisation(AccountInUse $account, string $reference): ProviderReply
    {
        $merchant = (string) $account->secret('merchant_code');

        return $this->post(account: $account, path: '/ECommerceWeb/api/payment/cancel', body: [
            'merchantCode' => $merchant,
            'merchantRefNum' => $reference,
            'requestSignature' => FawrySignature::of((string) $account->secret('secure_key'), $reference, $merchant),
        ]);
    }

    /** @param array<string, mixed> $body */
    private function post(AccountInUse $account, string $path, array $body): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $http): Response => $http->post(self::host(account: $account) . $path, $body));
    }

    private static function host(AccountInUse $account): string
    {
        return $account->isTest() ? self::STAGING : self::PRODUCTION;
    }

    private static function isOfFawry(string $address, AccountInUse $account): bool
    {
        $host = (string) parse_url($address, PHP_URL_HOST);

        return parse_url($address, PHP_URL_SCHEME) === 'https'
            && in_array($host, $account->isTest() ? ['atfawry.fawrystaging.com'] : ['www.atfawry.com', 'atfawry.com'], true);
    }
}
