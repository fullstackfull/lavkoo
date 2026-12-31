<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\API\v1\SecondLookRequest;
use App\Models\RefundRequest;
use App\Services\Refund\SecondLookAtARefusal;
use Illuminate\Http\JsonResponse;

/** The customer's app asks the platform to look again at a return that was refused or not answered. */
class SecondLookController extends Controller
{
    public function ask(SecondLookRequest $request, SecondLookAtARefusal $secondLook): JsonResponse
    {
        $refund = RefundRequest::query()->where('customer_id', $request->user()->id)->find($request['refund_request_id']);
        if ($refund === null) {
            return response()->json(['errors' => [['code' => 'refund', 'message' => translate('refund_request_not_found')]]], 404);
        }

        return $secondLook->ask(refund: $refund, message: $request['message'], images: $request->file('images') ?? []) === null
            ? response()->json(['errors' => [['code' => 'refund', 'message' => translate('this_return_cannot_be_looked_at_again')]]], 403)
            : response()->json(['message' => translate('the_platform_looks_at_your_return_again')]);
    }
}
