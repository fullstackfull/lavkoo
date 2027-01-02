<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedNotices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Where a company spoken to directly says that a parcel moved. It is kept once and answered; asking the company whether it is so follows in the background. */
class EntrustedNoticeController extends Controller
{
    private const MAX_BODY_BYTES = 65536;

    public function __construct(private readonly EntrustedNotices $notices)
    {
    }

    public function receive(Request $request, string $account): JsonResponse
    {
        $listener = config('fulfillment.enabled') ? $this->notices->listener(publicKey: $account) : null;
        if ($listener === null) {
            return response()->json(['success' => false], 404);
        }
        if (strlen($request->getContent()) > self::MAX_BODY_BYTES) {
            return response()->json(['success' => false], 413);
        }
        if (!$this->notices->mayComeFrom(account: $listener, authorization: (string) $request->header('Authorization'))) {
            return response()->json(['success' => false], 401);
        }
        $kept = $this->notices->keep(account: $listener, body: $request->json()->all());

        return $kept === null ? response()->json(['success' => false], 422) : response()->json(['success' => true, 'status' => $kept]);
    }
}
