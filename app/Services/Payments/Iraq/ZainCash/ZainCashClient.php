<?php

namespace App\Services\Payments\Iraq\ZainCash;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Local\ProviderReply;
use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * The calls of ZainCash's payment gateway. Each is made with an access token of its own, asked for with the one right the call needs, and kept nowhere.
 * Null is the answer where no token was given: the call itself was then never made.
 */
final class ZainCashClient
{
    public const READ = 'payment:read';

    public const PAY = 'payment:write';

    public const GIVE_BACK = 'reverse:write';

    public const READ_REFUNDS = 'reverse:read';

    private const TRANSACTION = '/api/v2/payment-gateway/transaction/';

    private const REFUNDS_ON_A_PAGE = 50;

    private const PAGES_LOOKED_AT = 4;

    /** @param list<string> $rights */
    public function token(AccountInUse $account, array $rights): ProviderReply
    {
        $api = $this->apiOf(account: $account);

        return ProviderReply::to(static fn (PendingRequest $http): Response => $http->asForm()->post($api . '/oauth2/token', [
            'grant_type' => 'client_credentials',
            'client_id' => (string) $account->secret(ZainCashConnector::CLIENT),
            'client_secret' => (string) $account->secret(ZainCashConnector::SECRET),
            'scope' => implode(' ', $rights),
        ]));
    }

    /** @param array<string, mixed> $transaction */
    public function begin(AccountInUse $account, array $transaction): ?ProviderReply
    {
        return $this->call(account: $account, right: self::PAY, call: static fn (PendingRequest $http, string $at): Response => $http->post($at . 'init', $transaction));
    }

    public function transaction(AccountInUse $account, string $id): ?ProviderReply
    {
        return $this->call(account: $account, right: self::READ, call: static fn (PendingRequest $http, string $at): Response => $http->get($at . 'inquiry/' . rawurlencode($id)));
    }

    public function giveBackAll(AccountInUse $account, string $id): ?ProviderReply
    {
        return $this->call(account: $account, right: self::GIVE_BACK, call: static fn (PendingRequest $http, string $at): Response => $http->post($at . 'reverse', ['transactionId' => $id]));
    }

    public function giveBackPart(AccountInUse $account, string $id, int $dinars): ?ProviderReply
    {
        return $this->call(account: $account, right: self::GIVE_BACK, call: static fn (PendingRequest $http, string $at): Response => $http->post($at . 'partial-reverse', [
            'transactionId' => $id,
            'amount' => $dinars,
        ]));
    }

    /** ZainCash has a list of refunds and no question for one, and never says whether its first page is 0 or 1. Null where it is not on the pages looked at. */
    public function refundOf(AccountInUse $account, string $reference): ?ProviderReply
    {
        $token = $this->token(account: $account, rights: [self::READ_REFUNDS])->text('access_token');
        $at = $this->apiOf(account: $account) . self::TRANSACTION;

        for ($page = 0; $token !== '' && $page < self::PAGES_LOOKED_AT; $page++) {
            $list = ProviderReply::to(static fn (PendingRequest $http): Response => $http->withToken($token)
                ->withBody((string) json_encode(['page' => $page, 'size' => self::REFUNDS_ON_A_PAGE]), 'application/json')
                ->get($at . 'reversals'));

            foreach ($list->isGood() ? $list->all() : [] as $one) {
                if (is_array($one) && ($one['reversalReferenceId'] ?? null) === $reference) {
                    return ProviderReply::holding($one);
                }
            }
        }

        return null;
    }

    /** @param Closure(PendingRequest, string): Response $call */
    private function call(AccountInUse $account, string $right, Closure $call): ?ProviderReply
    {
        $token = $this->token(account: $account, rights: [$right])->text('access_token');
        $at = $this->apiOf(account: $account) . self::TRANSACTION;

        return $token === '' ? null : ProviderReply::to(static fn (PendingRequest $http): Response => $call($http->withToken($token), $at));
    }

    private function apiOf(AccountInUse $account): string
    {
        return ZainCashAddresses::api(account: $account) ?? throw new RuntimeException('This account names no host of ZainCash.');
    }
}
