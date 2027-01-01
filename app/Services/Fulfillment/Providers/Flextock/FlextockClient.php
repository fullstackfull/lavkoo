<?php

namespace App\Services\Fulfillment\Providers\Flextock;

use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\Entrusted\CompanyAnswer;
use App\Services\Fulfillment\Providers\Entrusted\CompanyClient;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;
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
    public const USERNAME = 'username';
    public const PASSWORD = 'password';
    public const KEY = 'key';
    public const ACCESS_TOKEN = 'access_token';
    public const REFRESH_TOKEN = 'refresh_token';

    private const TYPED = [self::USERNAME, self::PASSWORD, self::KEY];
    private const TURN_SECONDS = 50;
    private const WAIT_SECONDS = 30;

    public function __construct(EntrustedCompanies $companies, ProviderHttp $http)
    {
        parent::__construct($companies, $http);
    }

    public static function keysOf(EntrustedService $service): array
    {
        return self::TYPED;
    }

    /** Signs in with what a person typed, whatever token is kept: what "check the connection" wants to know. */
    public function signIn(ProviderConfig $account): CompanyAnswer
    {
        $config = $this->allowed($account, FlextockOperation::SignIn);
        $this->inTurn($config, $config->secret(self::ACCESS_TOKEN), mayRenew: false);

        return new CompanyAnswer(kind: CompanyAnswer::DONE);
    }

    protected function signature(ProviderConfig $account): array
    {
        return ['Authorization' => 'Bearer ' . ($account->secret(self::ACCESS_TOKEN) ?? $this->inTurn($account, null))];
    }

    protected function signedInAnew(ProviderConfig $account): bool
    {
        $this->inTurn($account, $account->secret(self::ACCESS_TOKEN));

        return true;
    }

    /** @param string|null $refused the token Flextock no longer takes */
    private function inTurn(ProviderConfig $account, ?string $refused, bool $mayRenew = true): string
    {
        try {
            return Cache::lock('flextock-token:' . $account->accountId, self::TURN_SECONDS)->block(self::WAIT_SECONDS, function () use ($account, $refused, $mayRenew): string {
                $now = $this->companies->account((int) $account->accountId, EntrustedCompanies::serviceOf($account)) ?? throw new ProviderUnavailableException(translate('provider_account_missing'));
                $kept = $now->secret(self::ACCESS_TOKEN);

                return $kept !== null && $kept !== $refused ? $kept : $this->issue($now, $mayRenew);
            });
        } catch (LockTimeoutException) {
            throw new ProviderUnavailableException(translate('entrusted_is_signing_in'));
        }
    }

    private function issue(ProviderConfig $account, bool $mayRenew): string
    {
        $refresh = $mayRenew ? $account->secret(self::REFRESH_TOKEN) : null;
        $typed = array_combine(self::TYPED, array_map($account->secret(...), self::TYPED));
        if (in_array(null, $typed, true)) {
            throw new ProviderUnavailableException(translate('entrusted_key_is_missing'));
        }

        $answer = $refresh === null ? null : CompanyAnswer::from($this->send($account, FlextockOperation::RenewToken, ['refresh' => $refresh], [], null, []));
        if ($answer?->text('access') === null) {
            $answer = CompanyAnswer::from($this->send($account, FlextockOperation::SignIn, $typed, [], null, []));
        }
        $access = $answer->text('access') ?? throw new ProviderUnavailableException(translate('entrusted_could_not_sign_in'));

        $isKept = CarrierAccountBook::of($account->provider->code())->keepIssued((int) $account->accountId, self::PASSWORD, $typed[self::PASSWORD], [
            self::ACCESS_TOKEN => $access, self::REFRESH_TOKEN => $answer->text('refresh') ?? $refresh,
        ]);

        return $isKept ? $access : throw new ProviderUnavailableException(translate('entrusted_account_changed_meanwhile'));
    }
}
