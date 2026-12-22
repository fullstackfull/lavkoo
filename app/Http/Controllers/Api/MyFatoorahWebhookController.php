<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PaymentRequest;
use App\Services\MyFatoorah\WebhookProcessor;
use App\Services\MyFatoorah\WebhookSigners;
use App\Services\Payments\ConfirmationAddresses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * POST /api/myfatoorah/webhook — MyFatoorah's V2 webhook.
 *
 * The URL is public and unguessable to nobody, so authentication is the signature in the
 * `MyFatoorah-Signature` header: HMAC-SHA256 of a documented string, keyed with the portal secret, in
 * base64. An unsigned or wrongly signed delivery gets a flat 401 that says nothing about why.
 *
 * An event type whose signed-field order MyFatoorah does not publish — everything except
 * PAYMENT_STATUS_CHANGED — cannot be authenticated and is therefore refused. An earlier version let one
 * through on the grounds that the processor would only re-read the API rather than believe the body.
 * That was wrong twice over: the re-read is itself an outbound provider call, so anyone who could reach
 * this URL could spend our MyFatoorah rate limit and fill our tables, and "we only do something small
 * with untrusted input" is not a basis for accepting untrusted input on a payment endpoint. Refund state
 * is not lost by that: it is confirmed by an operator against the portal, which is how this integration
 * treats refunds anyway.
 *
 * It answers quickly and almost always 200. MyFatoorah retries up to five times over three minutes, and
 * a 500 on something we will never be able to process (an event type we cannot verify, a payment from
 * another installation on the same merchant account) would just buy four more copies of it. A 200 means
 * "received", not "the order is done" — the work is small enough to do inline, but it is the recording
 * that the 200 promises.
 *
 * Authenticating a delivery is not the same as deciding what it may move, and `mayMove()` asks the two
 * questions that decide it about the payment the delivery names:
 *
 *   WHOSE SIGNATURE -- every merchant account signs with a secret of its own, so a delivery speaks only
 *   for a payment its own signer took: the platform's secret for a payment that names no company
 *   account, and the company's own for one that names an account of its (WebhookSigners).
 *
 *   WHOSE ADDRESS -- this is the PLATFORM-WIDE address of this gateway, and a payment taken through a
 *   company's gateway account was given that company's own address when it started, so this one is not
 *   expected to confirm it (GCC-21). The whole of that policy lives in
 *   App\Services\Payments\ConfirmationAddresses.
 *
 * A payment that names no company account is the platform's on both counts and is confirmed here exactly
 * as it always was, which is every payment on a shipped installation.
 *
 * Deliberately outside the `api` middleware group: that group writes a telemetry row per request, and
 * these bodies carry a cardholder name and a masked card number.
 */
class MyFatoorahWebhookController extends Controller
{
    public function __construct(
        private readonly WebhookSigners $signers,
        private readonly WebhookProcessor $processor,
        private readonly ConfirmationAddresses $addresses,
    ) {
    }

    public function receive(Request $request): JsonResponse
    {
        $raw = $request->getContent();

        if (strlen($raw) > (int) config('myfatoorah.webhook.max_body_bytes', 65536)) {
            return response()->json(['success' => false], 413);
        }

        if (!$this->ipAllowed($request)) {
            return $this->unauthorised('ip');
        }

        $payload = json_decode($raw, true);

        if (!is_array($payload) || $payload === []) {
            return response()->json(['success' => false, 'message' => 'Invalid payload'], 422);
        }

        // Is this really from MyFatoorah, and from which merchant account? Nothing gets past here on anything but a verified signature.
        $signature = $request->header((string) config('myfatoorah.webhook.signature_header', 'MyFatoorah-Signature'));
        $signedByThePlatform = $this->signers->isThePlatform(payload: $payload, signature: $signature);
        $company = $signedByThePlatform ? null : $this->signers->companyBehind(payload: $payload, signature: $signature);

        if (!$signedByThePlatform && $company === null) {
            return $this->unauthorised('signature');
        }

        $accountId = $company === null ? null : (int) $company->id;
        $attempt = $this->processor->attemptFor(payload: $payload, accountId: $accountId);

        if ($attempt !== null && !$this->mayMove(payment: $attempt->paymentRequest(), payload: $payload, signature: $signature)) {
            return $this->unauthorised('payment');
        }

        try {
            $outcome = $this->processor->handle($payload, $raw, $accountId, $attempt);
        } catch (\Throwable $e) {
            // A real fault on our side. 500 so MyFatoorah retries, which is what we want for a
            // transient database problem.
            Log::error('myfatoorah.webhook_failed', ['exception' => $e::class]);

            return response()->json(['success' => false], 500);
        }

        return response()->json([
            'success' => true,
            'status' => $outcome['result'],
        ], $outcome['http'] ?? 200);
    }

    /**
     * May a delivery with this signature, at this address, move the payment it names (GCC-21)?
     *
     * Asked AFTER the signature and BEFORE the processor, which is where it has to be. The processor is the only writer of the event table and the only
     * caller of verification and settlement, so a refusal here leaves no event row, no column of the attempt, no status, no ledger row and no order
     * side effect — the same ordering, and the same reason for it, as the company address' own question
     * (App\Http\Controllers\Api\PaymentAccountWebhookController).
     *
     * A delivery naming NO attempt of ours never comes to it, as at a company address: it is an invoice of another installation on the same merchant
     * login, and the processor records it and acts on nothing. The three shapes of a payment that recorded NO address, and why each of them expects
     * this one, are named on App\Services\Payments\PaymentAccountBinding::expectsAnAddressOtherThan().
     *
     * The refusal is the same flat 401 every other refusal here gives. MyFatoorah will retry it and give up, which is right: the confirmation of that
     * payment is not lost by this address declining it. The gateway was given the company's own address for it, and its customer's return and the
     * reconciliation sweep read it from its own merchant account whatever any address answers.
     *
     * The attempt this read is handed on to the processor, so a delivery costs one look-up of it whichever way it is answered.
     */
    private function mayMove(?PaymentRequest $payment, array $payload, ?string $signature): bool
    {
        return $this->signers->speakFor(payment: $payment, payload: $payload, signature: $signature)
            && $this->addresses->mayConfirm(address: route('myfatoorah.webhook'), payment: $payment);
    }

    private function ipAllowed(Request $request): bool
    {
        $allowList = (array) config('myfatoorah.webhook.ip_allowlist', []);

        if ($allowList === []) {
            // MyFatoorah publishes no source ranges, so an allow-list is opt-in for operators who have
            // been given them. Empty means "rely on the signature", which is the documented control.
            return true;
        }

        return IpUtils::checkIp((string) $request->ip(), $allowList);
    }

    /** One flat refusal for every reason, so a prober learns nothing from the difference. */
    private function unauthorised(string $reason): JsonResponse
    {
        Log::warning('myfatoorah.webhook_rejected', ['reason' => $reason]);

        return response()->json(['success' => false, 'message' => 'Unauthorized request'], 401);
    }
}
