<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Fulfillment\Providers\Oto\OtoNotifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Where OTO tells of a parcel: it is judged, kept once and answered. The work follows in the background. */
class OtoNotificationController extends Controller
{
    private const MAX_BODY_BYTES = 65536;

    public function __construct(private readonly OtoNotifications $notifications)
    {
    }

    public function receive(Request $request, string $account, string $type): JsonResponse
    {
        $listener = config('fulfillment.enabled') ? $this->notifications->listener(publicKey: $account, kind: $type) : null;
        if ($listener === null) {
            return response()->json(['success' => false], 404);
        }
        if (strlen($request->getContent()) > self::MAX_BODY_BYTES) {
            return response()->json(['success' => false], 413);
        }
        $body = $request->json()->all();
        if (!$this->notifications->isFromOto(account: $listener, kind: $type, authorization: (string) $request->header('Authorization'), body: $body)) {
            return response()->json(['success' => false], 401);
        }
        $kept = $this->notifications->keep(account: $listener, kind: $type, body: $body);

        return $kept === null ? response()->json(['success' => false], 422) : response()->json(['success' => true, 'status' => $kept]);
    }
}
