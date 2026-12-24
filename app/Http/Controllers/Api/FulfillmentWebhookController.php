<?php

namespace App\Http\Controllers\Api;

use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\ProviderRegistry;
use App\Http\Controllers\Controller;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\WebhookEventProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Inbound provider webhooks: POST /api/fulfillment-webhooks/{provider}/{secret}/{type}
 *
 * The providers' webhooks carry no signature, so the endpoint is authenticated by a secret of the provider's account
 * that lives in the URL (LogesTechs can only be given a URL) or, where a provider can set headers, in
 * `Authorization: Bearer` / `X-Webhook-Secret`. The secret is compared in constant time, an optional IP
 * allow-list (addresses or CIDR ranges, IPv4 or IPv6) narrows who may call, and the request is refused unless integrations are switched on, the
 * account is enabled, and its webhooks are enabled. Every failure is the same flat 401: nothing about
 * what was wrong is revealed.
 *
 * A carrier has a secret per ACCOUNT, and the secret says whose call this is. Everything after the door is done as that account: the call is
 * judged by its switches and its allow-list, and the event is handed on with its name, so it can only ever reach a shipment that account sent.
 *
 * The handler itself only STORES the event (de-duplicated by a unique key) and queues it. Applying it —
 * matching, confirming terminal claims with the provider, the stale/terminal rules — happens later, so
 * the provider always gets a fast answer and a repeated delivery is harmless.
 */
class FulfillmentWebhookController extends Controller
{
    private const MAX_BODY_BYTES = 65536;

    public function __construct(
        private readonly ProviderConnectionManager $connections,
        private readonly WebhookEventProcessor $processor,
        private readonly ProviderRegistry $registry,
    ) {
    }

    public function receive(Request $request, string $provider, string $secret, string $type): JsonResponse
    {
        $code = $this->registry->fromSlug($provider);
        if ($code === null) {
            return response()->json(['success' => false], 404);
        }

        $signer = $this->signer($request, $code, $secret);
        if ($signer === null) {
            return response()->json(['success' => false, 'message' => 'Unauthorized request'], 401);
        }

        if (strlen($request->getContent()) > self::MAX_BODY_BYTES) {
            return response()->json(['success' => false], 413);
        }

        $payload = $request->json()->all();
        if ($payload === []) {
            return response()->json(['success' => false, 'message' => 'Invalid payload'], 422);
        }

        $result = $this->processor->ingest(provider: $code, type: $type, payload: $payload, signer: $signer);

        return match ($result['status']) {
            'invalid' => response()->json(['success' => false, 'message' => 'Invalid payload'], 422),
            'unsupported' => response()->json(['success' => false], 404),
            default => response()->json(['success' => true, 'status' => $result['status']]),
        };
    }

    /**
     * The account this call was signed by, or null where it is nobody's or that account takes no calls now.
     *
     * Every account's secret is compared, whichever fits, so the time an answer takes says nothing about which one did. A secret that two
     * accounts share names neither of them, and a call that could be either company's is refused rather than taken for one of them.
     */
    private function signer(Request $request, ProviderIdentity $carrier, string $pathSecret): ?ProviderConfig
    {
        $given = $request->bearerToken() ?? $request->header('X-Webhook-Secret') ?? $pathSecret;
        if (!$this->connections->isGloballyEnabled() || !is_string($given)) {
            return null;
        }

        $signers = array_values(array_filter($this->connections->accounts($carrier), static function (ProviderConfig $account) use ($given): bool {
            $expected = $account->secret('webhook_secret');

            return $expected !== null && hash_equals($expected, $given);
        }));

        return count($signers) === 1 && $this->takesCallsFrom((string) $request->ip(), $signers[0]) ? $signers[0] : null;
    }

    private function takesCallsFrom(string $address, ProviderConfig $account): bool
    {
        if (!$account->enabled || !$account->bool('webhooks_enabled')) {
            return false;
        }

        // Until an event can keep the name of the account that signed it, a country's own account could not be told from the platform-wide one.
        if ($account->country !== ProviderConnectionManager::PLATFORM_WIDE && !FulfillmentSchema::shipmentsNameTheirAccount()) {
            return false;
        }

        $allowList = array_values(array_filter(array_map('trim', explode(',', $account->string('webhook_ip_allowlist')))));

        return $allowList === [] || IpUtils::checkIp($address, $allowList);
    }
}
