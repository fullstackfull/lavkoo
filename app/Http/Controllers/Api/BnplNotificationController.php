<?php

namespace App\Http\Controllers\Api;

use App\Enums\Bnpl\AttemptStatus;
use App\Http\Controllers\Controller;
use App\Models\BnplPaymentAttempt;
use App\Services\Payments\Bnpl\BnplAuthorisation;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * POST /api/payments/bnpl/{provider}/notification -- where a buy-now-pay-later provider says something happened.
 *
 * **It believes nothing the body says.** The body is a HINT that something happened to one attempt, and the only
 * thing taken from it is which attempt: `external_identifier`, this platform's own key, which the provider was handed
 * at the start and is expected to echo. Everything that decides anything -- whether the promise was authorised, for
 * what amount, in which currency -- is then read from the provider SERVER-TO-SERVER
 * ({@see BnplAuthorisation::verify()}), because a platform that released orders on the strength of a posted body
 * would release one for whatever amount the caller typed.
 *
 * That is why this controller needs no signature check to be safe, and **it still is not open**: there is no provider
 * to authenticate yet (the owner's Q-09), {@see BnplMode} ships `off` so every delivery is refused before anything is
 * looked up, and no adapter is registered so a delivery naming a provider resolves nothing. When an adapter is
 * written, a signature verifier is written with it, against that provider's own documented scheme -- and the
 * read-back above is what keeps this address from being a way to move money even in the meantime.
 *
 * It answers 200 for anything it has recorded or deliberately ignored, as the MyFatoorah address does and for the
 * same reason: a provider retries, and a 500 about something that will never be processable buys more copies of it. A
 * 200 here promises that the delivery was RECEIVED, never that an order exists.
 *
 * Deliberately outside the `api` middleware group: that group writes a telemetry row per request.
 */
class BnplNotificationController extends Controller
{
    public function __construct(
        private readonly BnplMode $mode,
        private readonly BnplAuthorisation $authorisation,
    ) {
    }

    public function receive(Request $request, string $provider): JsonResponse
    {
        if (!$this->mode->isOn()) {
            // Off is how this ships. Nothing is looked up, so an attacker learns nothing about what exists.
            return response()->json(['received' => false], 404);
        }

        $adapter = $this->adapterFor($provider);

        if ($adapter === null) {
            // No adapter is registered for any provider on a shipped installation, deliberately: see the class
            // comment and the owner's Q-09.
            return response()->json(['received' => false], 404);
        }

        $identifier = (string) $request->input('external_identifier', '');

        if ($identifier === '') {
            return response()->json(['received' => false, 'reason' => 'no_external_identifier'], 422);
        }

        /** @var BnplPaymentAttempt|null $attempt */
        $attempt = BnplPaymentAttempt::query()
            ->where('provider', strtolower($provider))
            ->where('external_identifier', $identifier)
            ->first();

        if ($attempt === null) {
            // A delivery about a payment this installation never started: another installation on the same merchant
            // account, or a probe. Recorded and accepted, so the provider stops retrying.
            Log::info('bnpl.notification_for_an_attempt_this_installation_does_not_have', [
                'provider' => strtolower($provider),
            ]);

            return response()->json(['received' => true]);
        }

        $verified = $this->authorisation->verify($attempt, $adapter);

        if (!$verified->statusEnum()->mayReleaseAnOrder()) {
            return response()->json(['received' => true, 'status' => $verified->status]);
        }

        $claim = $this->authorisation->claimRelease($verified);

        return response()->json([
            'received' => true,
            'status' => $verified->refresh()->status,
            'released' => $claim['claimed'],
        ]);
    }

    /**
     * The adapter registered for this provider, or null where none is.
     *
     * Resolved out of the container by the gateway key, which is how an adapter is added without this controller
     * changing: a service provider binds `bnpl.provider.<key>` to a class implementing {@see BnplProvider}. Nothing
     * binds one on a shipped installation.
     */
    private function adapterFor(string $provider): ?BnplProvider
    {
        $key = 'bnpl.provider.' . strtolower($provider);

        if (!in_array(strtolower($provider), $this->mode->gateways(), true) || !app()->bound($key)) {
            return null;
        }

        $adapter = app($key);

        return $adapter instanceof BnplProvider ? $adapter : null;
    }
}
