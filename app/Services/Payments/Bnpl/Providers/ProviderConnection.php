<?php

namespace App\Services\Payments\Bnpl\Providers;

use App\Services\Payments\GatewayAnswer;
use Closure;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;

/**
 * One company's line to a pay-later provider: a question, or a request to do something (D2-09).
 *
 * The two are heard differently, and that is why this is a class. **A question** that was not answered in full taught nobody anything, so it
 * throws and is asked again later: a provider whose server is down has not said that a payment does not exist. **A request** the provider turned
 * down is an answer and comes back as one, because it has to be written down. But one nobody can say the fate of -- the connection broke, the
 * provider's server failed, it is still at work on the same thing -- throws as well, and the operation stays asked until a question settles it
 * ({@see \App\Services\Payments\Bnpl\BnplSettlement}).
 *
 * No redirect is followed, because it would carry the company's credential to wherever it points. What a provider writes about a failure is
 * neither thrown nor logged: it may repeat what it was sent, and that is somebody's name and telephone number.
 */
final readonly class ProviderConnection
{
    /** Too slow, in conflict with something else, locked, too early, too often: neither a yes nor a no. */
    private const SAYS_NEITHER_YES_NOR_NO = [408, 409, 423, 425, 429];

    public function __construct(
        private string $provider,
        private string $host,
        #[SensitiveParameter] private string $credential,
    ) {
    }

    /**
     * What the provider says about this, or null when it says that there is no such thing.
     *
     * @param array<string, string|int> $query
     */
    public function ask(string $path, array $query = []): ?GatewayAnswer
    {
        $response = $this->send(static fn (PendingRequest $request): Response => $request->get($path, $query));
        if ($response->status() === 404) {
            return null;
        }

        $says = GatewayAnswer::of($response->successful() ? $response->json() : null);

        return $says->isEmpty() ? throw $this->noAnswer($response->status()) : $says;
    }

    /** @param array<string, mixed> $body */
    public function tell(string $path, array $body = []): ProviderReply
    {
        $response = $this->send(static fn (PendingRequest $request): Response => $request->post($path, $body));
        $isRefused = $response->clientError() && !in_array($response->status(), self::SAYS_NEITHER_YES_NOR_NO, true);

        return $isRefused || $response->successful()
            ? new ProviderReply(isRefused: $isRefused, says: GatewayAnswer::of($response->json()), status: $response->status())
            : throw $this->noAnswer($response->status());
    }

    /**
     * The bare status of a question whose answer does not matter: whether the provider knows who is asking. Null where it did not answer.
     *
     * @param array<string, string|int> $query
     */
    public function statusOf(string $path, array $query = []): ?int
    {
        try {
            return $this->send(static fn (PendingRequest $request): Response => $request->get($path, $query))->status();
        } catch (ProviderUnavailable) {
            return null;
        }
    }

    /** @param Closure(PendingRequest): Response $call */
    private function send(Closure $call): Response
    {
        try {
            return $call(Http::baseUrl($this->host)
                ->withToken($this->credential)
                ->acceptJson()
                ->connectTimeout((int) config('gcc.storefronts.payment_accounts.inquiry.connect_timeout', 10))
                ->timeout((int) config('gcc.storefronts.payment_accounts.inquiry.timeout', 30))
                ->withoutRedirecting());
        } catch (HttpClientException) {
            throw $this->noAnswer(status: null);
        }
    }

    private function noAnswer(?int $status): ProviderUnavailable
    {
        Log::warning('bnpl.a_provider_gave_no_answer', ['provider' => $this->provider, 'status' => $status]);

        return ProviderUnavailable::noAnswer(provider: $this->provider, status: $status);
    }
}
