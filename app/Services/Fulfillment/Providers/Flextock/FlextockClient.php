<?php

namespace App\Services\Fulfillment\Providers\Flextock;

use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\Direct\CompanyAnswer;
use App\Services\Fulfillment\Providers\Direct\CompanyClient;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderHttp;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Flextock gives an access token and one to renew it with, and does not say how long either lives: a token is used until it is refused with 401, then renewed,
 * and where that is refused too the account signs in again. One worker does it for all of them.
 */
class FlextockClient extends CompanyClient
{
    private const TURN_SECONDS = 50;
    private const WAIT_SECONDS = 30;

    public function __construct(FlextockAccounts $accounts, ProviderHttp $http)
    {
        parent::__construct($accounts, $http);
    }

    /** Signs in with what a person typed, whatever token is kept: what "check the connection" wants to know. */
    public function signIn(ProviderAccount $account): CompanyAnswer
    {
        $config = $this->allowed($account, FlextockOperation::SignIn);
        $this->inTurn($config, $config->secret(FlextockAccounts::ACCESS_TOKEN), mayRenew: false);

        return new CompanyAnswer(kind: CompanyAnswer::DONE);
    }

    protected function signature(ProviderConfig $account): array
    {
        return ['Authorization' => 'Bearer ' . ($account->secret(FlextockAccounts::ACCESS_TOKEN) ?? $this->inTurn($account, null))];
    }

    protected function signedInAnew(ProviderConfig $account): bool
    {
        $this->inTurn($account, $account->secret(FlextockAccounts::ACCESS_TOKEN));

        return true;
    }

    /** @param string|null $refused the token Flextock no longer takes */
    private function inTurn(ProviderConfig $account, ?string $refused, bool $mayRenew = true): string
    {
        try {
            return Cache::lock('flextock-token:' . $account->accountId, self::TURN_SECONDS)->block(self::WAIT_SECONDS, function () use ($account, $refused, $mayRenew): string {
                $now = $this->accounts->account((int) $account->accountId) ?? throw new ProviderUnavailableException(translate('provider_account_missing'));
                $kept = $now->secret(FlextockAccounts::ACCESS_TOKEN);

                return $kept !== null && $kept !== $refused ? $kept : $this->issue($now, $mayRenew);
            });
        } catch (LockTimeoutException) {
            throw new ProviderUnavailableException(translate('direct_is_signing_in'));
        }
    }

    private function issue(ProviderConfig $account, bool $mayRenew): string
    {
        $refresh = $mayRenew ? $account->secret(FlextockAccounts::REFRESH_TOKEN) : null;
        $typed = array_combine(
            [FlextockAccounts::USERNAME, FlextockAccounts::PASSWORD, FlextockAccounts::KEY],
            array_map($account->secret(...), [FlextockAccounts::USERNAME, FlextockAccounts::PASSWORD, FlextockAccounts::KEY]),
        );
        if (in_array(null, $typed, true)) {
            throw new ProviderUnavailableException(translate('direct_key_is_missing'));
        }

        $answer = $refresh === null ? null : CompanyAnswer::from($this->send($account, FlextockOperation::RenewToken, ['refresh' => $refresh], [], null, []));
        if ($answer?->text('access') === null) {
            $answer = CompanyAnswer::from($this->send($account, FlextockOperation::SignIn, $typed, [], null, []));
        }
        $access = $answer->text('access') ?? throw new ProviderUnavailableException(translate('direct_could_not_sign_in'));

        $isKept = $this->accounts->reseal((int) $account->accountId, static fn (array $keys): ?array => array_intersect_key($keys, $typed) == $typed
            ? [FlextockAccounts::ACCESS_TOKEN => $access, FlextockAccounts::REFRESH_TOKEN => $answer->text('refresh') ?? $refresh] + $keys
            : null);

        return $isKept ? $access : throw new ProviderUnavailableException(translate('direct_account_changed_meanwhile'));
    }
}
