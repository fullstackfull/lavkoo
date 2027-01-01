<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Services\Fulfillment\Exceptions\ProviderAccountMissingException;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderHttp;
use Illuminate\Support\Facades\Cache;

/**
 * The one door to OTO. Every call names the account it is made on and the operation it is, and waits for that account's switch.
 *
 * It asks once. What may be asked again, and when, is decided by whoever asked, with three exceptions kept here because they say that nothing was done:
 * a lapsed token is renewed and the call repeated one time; an operation the plan does not include is not asked again until the account is checked
 * again; and after "too many requests" this operation rests before the next one goes out.
 */
class OtoClient
{
    /** OTO asks for at least a minute after its "too many requests" (errors page, code OTO1105). */
    private const REST_SECONDS = 75;

    public function __construct(
        private readonly OtoAccounts $accounts,
        private readonly OtoTokens $tokens,
        private readonly OtoAbilities $abilities,
        private readonly ProviderHttp $http,
    ) {
    }

    /**
     * @param array<string, mixed> $with the body of a POST, the query of a GET
     * @param string $below what is added to the address, for the one operation that carries an order in it
     * @throws ProviderUnavailableException where the switch is shut or the account cannot sign in: nothing was sent
     */
    public function ask(ProviderAccount $account, OtoOperation $operation, array $with = [], string $below = '', ?int $fulfillmentId = null): OtoAnswer
    {
        $config = $this->allowed($account, $operation);
        if ($this->abilities->isOutOfPlan($config, $operation)) {
            return new OtoAnswer(kind: OtoAnswer::NEEDS_PLAN, code: 'OTO1150', message: translate('oto_plan_does_not_include_this'));
        }
        if (Cache::has($this->resting($config, $operation))) {
            return new OtoAnswer(kind: OtoAnswer::SLOW_DOWN, message: translate('oto_rests_after_too_many_requests'));
        }

        $token = $this->tokens->for($config);
        $answer = $this->send($config, $operation, $token, $with, $below, $fulfillmentId);
        if ($answer->kind === OtoAnswer::NOT_SIGNED_IN) {
            $this->tokens->forget($config, $token);
            $answer = $this->send($config, $operation, $this->tokens->for($this->again($account)), $with, $below, $fulfillmentId);
        }
        if ($answer->kind === OtoAnswer::SLOW_DOWN) {
            Cache::put($this->resting($config, $operation), true, self::REST_SECONDS);
        }
        $this->abilities->learn($config, $operation, $answer);

        return $answer;
    }

    /** Whether OTO answers at all. It needs no token and says nothing about the account. */
    public function isUp(ProviderAccount $account): bool
    {
        $config = $this->again($account);
        $operation = OtoOperation::Health;
        $answer = OtoAnswer::from($this->http->send(
            provider: $config->provider,
            operation: $operation->value,
            method: $operation->method(),
            url: $config->baseUrl . $operation->path(),
            accountId: $config->accountId,
        ), $operation);

        return $answer->ok() && strtoupper($answer->body) === 'OK';
    }

    private function allowed(ProviderAccount $account, OtoOperation $operation): ProviderConfig
    {
        $config = $this->again($account);
        $switch = $operation->switch();
        if ($switch !== null && !$this->accounts->isOpen($config, $switch)) {
            throw new ProviderUnavailableException(translate('oto_switch_is_off') . ' (' . translate($switch->labelKey()) . ')');
        }

        return $config;
    }

    private function again(ProviderAccount $account): ProviderConfig
    {
        $config = $account->id === null ? null : $this->accounts->account($account->id);

        return $config ?? throw ProviderAccountMissingException::of($account);
    }

    /** @param array<string, mixed> $with */
    private function send(ProviderConfig $config, OtoOperation $operation, string $token, array $with, string $below, ?int $fulfillmentId): OtoAnswer
    {
        $isGet = $operation->method() === 'GET';

        return OtoAnswer::from($this->http->send(
            provider: $config->provider,
            operation: $operation->value,
            method: $operation->method(),
            url: $config->baseUrl . $operation->path() . ($below === '' ? '' : '/' . rawurlencode($below)),
            headers: ['Authorization' => 'Bearer ' . $token],
            json: $isGet ? null : $with,
            query: $isGet ? $with : [],
            fulfillmentId: $fulfillmentId,
            accountId: $config->accountId,
        ), $operation);
    }

    private function resting(ProviderConfig $config, OtoOperation $operation): string
    {
        return 'oto-rests:' . $config->accountId . ':' . $operation->value;
    }
}
