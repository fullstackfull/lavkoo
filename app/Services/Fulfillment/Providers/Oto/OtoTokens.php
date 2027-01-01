<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderHttp;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The hour-long access token OTO issues from the refresh token (docs.tryoto.com/api-reference/authorization/refresh-token, read 2027-01-01).
 *
 * One worker renews it for all of them. The others wait, read again and use what it brought, so ten parcels sent at once ask for one token.
 */
class OtoTokens
{
    /** Given up this long before it lapses, so a call never leaves with a token that ends on the way. */
    private const SPARE_SECONDS = 120;
    private const TURN_SECONDS = 40;
    private const WAIT_SECONDS = 25;

    public function __construct(
        private readonly OtoAccounts $accounts,
        private readonly ProviderHttp $http,
    ) {
    }

    /** @throws ProviderUnavailableException where the account has no refresh token, or OTO issues none */
    public function for(ProviderConfig $account): string
    {
        $kept = $this->usable($account);
        if ($kept !== null) {
            return $kept;
        }

        try {
            return Cache::lock('oto-token:' . $account->accountId, self::TURN_SECONDS)->block(self::WAIT_SECONDS, fn (): string => $this->usable($this->again($account)) ?? $this->renew($this->again($account)));
        } catch (LockTimeoutException) {
            throw new ProviderUnavailableException(translate('oto_token_is_being_renewed'));
        }
    }

    public function forget(ProviderConfig $account, string $refused): void
    {
        $this->accounts->forgetToken(id: (int) $account->accountId, refused: $refused);
    }

    private function again(ProviderConfig $account): ProviderConfig
    {
        return $this->accounts->account((int) $account->accountId) ?? throw new ProviderUnavailableException(translate('provider_account_missing'));
    }

    private function usable(ProviderConfig $account): ?string
    {
        $expires = (int) $account->secret(OtoAccounts::ACCESS_TOKEN_EXPIRES);

        return $expires > Carbon::now()->getTimestamp() + self::SPARE_SECONDS ? $account->secret(OtoAccounts::ACCESS_TOKEN) : null;
    }

    private function renew(ProviderConfig $account): string
    {
        $refresh = $account->secret(OtoAccounts::REFRESH_TOKEN) ?? throw new ProviderUnavailableException(translate('oto_refresh_token_is_missing'));
        $operation = OtoOperation::RefreshToken;
        $answer = OtoAnswer::from($this->http->send(
            provider: $account->provider,
            operation: $operation->value,
            method: $operation->method(),
            url: $account->baseUrl . $operation->path(),
            json: ['refresh_token' => $refresh],
            accountId: $account->accountId,
        ), $operation);

        $token = $answer->text('access_token');
        if (!$answer->ok() || $token === null) {
            throw new ProviderUnavailableException(translate('oto_issued_no_token') . ($answer->code === null ? '' : " ({$answer->code})"));
        }

        $issued = [
            OtoAccounts::ACCESS_TOKEN => $token,
            OtoAccounts::ACCESS_TOKEN_EXPIRES => (string) (Carbon::now()->getTimestamp() + max(0, (int) ($answer->data['expires_in'] ?? 0))),
            OtoAccounts::REFRESH_TOKEN => $answer->text('refresh_token') ?? $refresh,
        ];
        if (!$this->accounts->keepToken(id: (int) $account->accountId, issuedFrom: $refresh, issued: $issued)) {
            throw new ProviderUnavailableException(translate('oto_account_changed_meanwhile'));
        }

        return $token;
    }
}
