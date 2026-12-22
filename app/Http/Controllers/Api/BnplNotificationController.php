<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BnplPaymentAttempt;
use App\Services\Payments\Bnpl\BnplAdapters;
use App\Services\Payments\Bnpl\BnplAuthorisation;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplNotice;
use App\Services\Payments\Bnpl\BnplOrderRelease;
use App\Services\Payments\Bnpl\BnplProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * POST /api/payments/bnpl/{provider}/notification -- where a buy-now-pay-later provider says something happened.
 *
 * **It believes nothing the delivery says.** The delivery is a HINT that something happened to one attempt, and the only
 * thing taken from it is which attempt. Where a provider writes that, and whether it is our identifier or its own
 * reference, is the adapter's to know ({@see BnplProvider::paymentNamedIn()}). Everything that decides anything --
 * whether the promise was authorised, for what amount, in which currency, whether it still stands -- is then read from
 * the provider SERVER-TO-SERVER ({@see BnplAuthorisation::askAgain()}), because a platform that released orders on the
 * strength of a posted body would release one for whatever amount the caller typed.
 *
 * That read-back is what keeps this address from being a way to move money. A provider's signature is checked as well,
 * by the adapter and with the credentials of the account the payment was started against
 * ({@see BnplProvider::vouchesFor()}): a delivery that is not the provider's own is turned away before the provider is
 * asked anything. **It ships closed**: {@see BnplMode} is `off`, so every delivery is refused before anything is looked
 * up, and no adapter is registered, so a delivery naming a provider resolves nothing.
 *
 * It answers 200 for anything it has recorded or deliberately ignored, as the MyFatoorah address does and for the
 * same reason: a provider retries, and a 500 about something that will never be processable buys more copies of it. A
 * 200 here promises that the delivery was RECEIVED, never that an order exists. A delivery it could NOT look into,
 * because the provider did not answer when it was asked, is the opposite case and is answered 503: the same delivery is
 * worth having again.
 *
 * Deliberately outside the `api` middleware group: that group writes a telemetry row per request.
 */
class BnplNotificationController extends Controller
{
    public function __construct(
        private readonly BnplMode $mode,
        private readonly BnplAdapters $adapters,
        private readonly BnplAuthorisation $authorisation,
        private readonly BnplOrderRelease $release,
    ) {
    }

    public function receive(Request $request, string $provider): JsonResponse
    {
        if (!$this->mode->isOn()) {
            // Off is how this ships. Nothing is looked up, so an attacker learns nothing about what exists.
            return response()->json(['received' => false], 404);
        }

        $reader = $this->adapters->for($provider);

        if ($reader === null) {
            // No adapter is registered for any provider on a shipped installation, deliberately: see the class
            // comment and the owner's Q-09.
            return response()->json(['received' => false], 404);
        }

        $notice = $reader->paymentNamedIn($request);

        if (($notice?->externalIdentifier ?? $notice?->providerReference) === null) {
            return response()->json(['received' => false, 'reason' => 'no_external_identifier'], 422);
        }

        $attempt = $this->attemptNamedBy($notice, strtolower($provider));

        if ($attempt === null) {
            // A delivery about a payment this installation never started: another installation on the same merchant
            // account, or a probe. Recorded and accepted, so the provider stops retrying.
            Log::info('bnpl.notification_for_an_attempt_this_installation_does_not_have', [
                'provider' => strtolower($provider),
            ]);

            return response()->json(['received' => true]);
        }

        // Through the account the payment was started against, which may no longer be there to ask with.
        $adapter = $this->adapters->of($attempt);

        if ($adapter !== null && !$adapter->vouchesFor($request)) {
            Log::warning('bnpl.a_notification_is_not_the_providers_own', ['provider' => $attempt->provider]);

            return response()->json(['received' => false], 401);
        }

        $verified = $adapter === null ? null : $this->authorisation->askAgain($attempt, $adapter);

        if ($verified === null) {
            return response()->json(['received' => false, 'reason' => 'the_provider_could_not_be_asked'], 503);
        }

        if (!$verified->statusEnum()->mayReleaseAnOrder()) {
            return response()->json(['received' => true, 'status' => $verified->status]);
        }

        $claim = $this->release->release($verified);

        return response()->json([
            'received' => true,
            'status' => $verified->status,
            'released' => $claim['claimed'],
        ]);
    }

    /** By our own identifier first, and by the provider's reference where the delivery carries no other name of an attempt here. */
    private function attemptNamedBy(BnplNotice $notice, string $provider): ?BnplPaymentAttempt
    {
        foreach (['external_identifier' => $notice->externalIdentifier, 'provider_reference' => $notice->providerReference] as $column => $name) {
            $attempt = $name === null ? null : BnplPaymentAttempt::query()->where('provider', $provider)->where($column, $name)->first();

            if ($attempt !== null) {
                return $attempt;
            }
        }

        return null;
    }
}
