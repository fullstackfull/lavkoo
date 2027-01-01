<?php

namespace App\Services\Payments\Iraq\Wayl;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Local\ProviderReply;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** The calls of Wayl Checkout that are used here. Nothing else of Wayl is called, and no product or stock is sent to it. */
final class WaylClient
{
    public const REFUNDS_IN_ONE_ANSWER = 50;

    public function proveTheKey(AccountInUse $account): ProviderReply
    {
        return $this->get(account: $account, path: '/verify-auth-key');
    }

    /** @param array<string, mixed> $link */
    public function makeLink(AccountInUse $account, array $link): ProviderReply
    {
        return $this->post(account: $account, path: '/links', body: $link);
    }

    public function link(AccountInUse $account, string $reference): ProviderReply
    {
        return $this->get(account: $account, path: '/links/' . rawurlencode($reference));
    }

    public function invalidate(AccountInUse $account, string $reference): ProviderReply
    {
        return $this->post(account: $account, path: '/links/' . rawurlencode($reference) . '/invalidate', body: []);
    }

    public function askForARefund(AccountInUse $account, string $reference, int $dinars, string $reason): ProviderReply
    {
        return $this->post(account: $account, path: '/refunds', body: ['referenceId' => $reference, 'reason' => $reason, 'amount' => $dinars]);
    }

    public function refundsOf(AccountInUse $account, string $reference): ProviderReply
    {
        return $this->get(account: $account, path: '/refunds', query: ['referenceId' => $reference, 'take' => self::REFUNDS_IN_ONE_ANSWER, 'skip' => 0]);
    }

    public function refund(AccountInUse $account, string $id): ProviderReply
    {
        return $this->get(account: $account, path: '/refunds/' . rawurlencode($id));
    }

    /** @param array<string, string|int> $query */
    private function get(AccountInUse $account, string $path, array $query = []): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $http): Response => self::keyed(http: $http, account: $account)->get(self::address(path: $path), $query));
    }

    /** @param array<string, mixed> $body */
    private function post(AccountInUse $account, string $path, array $body): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $http): Response => self::keyed(http: $http, account: $account)->post(self::address(path: $path), $body));
    }

    private static function keyed(PendingRequest $http, AccountInUse $account): PendingRequest
    {
        return $http->withHeaders(['X-WAYL-AUTHENTICATION' => (string) $account->secret(WaylAccount::KEY)]);
    }

    private static function address(string $path): string
    {
        return config('wayl.api') . '/api/v1' . $path;
    }
}
