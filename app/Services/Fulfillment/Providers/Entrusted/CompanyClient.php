<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Services\Fulfillment\Exceptions\ProviderAccountMissingException;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\HttpResult;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderHttp;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The one door to a company. Every call names the account it is made on and the operation it is, and waits for that account's switch.
 *
 * It asks once. What may be asked again, and when, is decided by whoever asked. A limit the company states is kept here before it is reached, and after
 * "too many requests" the operation rests: neither leaves the host, so neither can have done anything.
 */
abstract class CompanyClient
{
    private const REST_SECONDS = 60;
    private const A_MINUTE = 60;

    public function __construct(
        protected readonly EntrustedCompanies $companies,
        protected readonly ProviderHttp $http,
    ) {
    }

    /** @return list<string> the keys this service cannot work without */
    abstract public static function keysOf(EntrustedService $service): array;

    /** @return array<string, string> what signs a request of this account @throws ProviderUnavailableException where it cannot sign in */
    abstract protected function signature(ProviderConfig $account): array;

    /**
     * @param array<string, mixed> $with the body of a POST, PUT or PATCH, the query of a GET
     * @param array<string, string> $about what stands in the braces of the address
     * @throws ProviderUnavailableException where the operation is shut or the account cannot sign in: nothing was sent
     */
    public function ask(ProviderConfig $account, CompanyOperation $operation, array $with = [], array $about = [], ?int $fulfillmentId = null, bool $isAFile = false): CompanyAnswer
    {
        $config = $this->allowed($account, $operation);
        if ($this->mustRest($config, $operation)) {
            return new CompanyAnswer(kind: CompanyAnswer::SLOW_DOWN, message: translate('entrusted_rests_after_too_many_requests'));
        }

        $answer = CompanyAnswer::from($this->send($config, $operation, $with, $about, $fulfillmentId, $this->signature($config)), $isAFile);
        if ($answer->kind === CompanyAnswer::NOT_SIGNED_IN && $this->signedInAnew($config)) {
            $config = $this->allowed($account, $operation);
            $answer = CompanyAnswer::from($this->send($config, $operation, $with, $about, $fulfillmentId, $this->signature($config)), $isAFile);
        }
        if ($answer->kind === CompanyAnswer::SLOW_DOWN) {
            Cache::put($this->resting($config, $operation), true, max(self::REST_SECONDS, (int) $answer->get('waiting_time', 0)));
        }

        return $answer;
    }

    /** Whether something refused as "not signed in" is worth one more try, because what it was signed with can lapse. */
    protected function signedInAnew(ProviderConfig $account): bool
    {
        return false;
    }

    /** @param array<string, mixed> $with @param array<string, string> $about @param array<string, string> $headers */
    protected function send(ProviderConfig $config, CompanyOperation $operation, array $with, array $about, ?int $fulfillmentId, array $headers): HttpResult
    {
        $path = preg_replace_callback('/\{(\w+)}/', static fn (array $word): string => rawurlencode($about[$word[1]] ?? ''), $operation->path());
        $isGet = $operation->method() === 'GET';

        return $this->http->send(
            provider: $config->provider,
            operation: $operation->value,
            method: $operation->method(),
            url: $config->baseUrl . $path,
            headers: $headers,
            json: $isGet || $operation->method() === 'DELETE' ? null : $with,
            query: $isGet ? $with : [],
            fulfillmentId: $fulfillmentId,
            accountId: $config->accountId,
        );
    }

    /** The account as it is now, with the operation open for its service. Asked before signing in, so a shut request does not even do that. */
    protected function allowed(ProviderConfig $account, CompanyOperation $operation): ProviderConfig
    {
        $now = $this->companies->account((int) $account->accountId, EntrustedCompanies::serviceOf($account)) ?? throw ProviderAccountMissingException::of($account->account());
        if ($operation->operation() !== null) {
            try {
                $this->companies->mustBeOpen($now, $operation->operation());
            } catch (EntrustedRefusal $shut) {
                throw new ProviderUnavailableException($shut->getMessage());
            }
        }
        $this->companies->mustLetPass($now, $operation);

        return $now;
    }

    /** The company counts by the address the calls come from, so all accounts of this host share one count. */
    private function mustRest(ProviderConfig $config, CompanyOperation $operation): bool
    {
        $most = $operation->mostInAMinute();

        return Cache::has($this->resting($config, $operation))
            || ($most !== null && !RateLimiter::attempt('entrusted:' . $operation->value, $most, static fn (): bool => true, self::A_MINUTE));
    }

    private function resting(ProviderConfig $config, CompanyOperation $operation): string
    {
        return 'entrusted-rests:' . $operation->value . ($operation->mostInAMinute() === null ? ':' . $config->accountId : '');
    }
}
