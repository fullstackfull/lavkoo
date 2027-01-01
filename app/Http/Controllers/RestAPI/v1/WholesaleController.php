<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Services\Wholesale\WholesaleDoor;
use App\Services\Wholesale\WholesaleRefusedException;
use App\Services\Wholesale\WholesaleSettings;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/** A business asks for the wholesale prices from the app, and reads how it stands. */
class WholesaleController extends Controller
{
    public function __construct(private readonly WholesaleSettings $settings, private readonly WholesaleDoor $door)
    {
    }

    public function callAction($method, $parameters): mixed
    {
        return $this->settings->areOn() ? parent::callAction($method, $parameters) : response()->json(['message' => translate('not_found')], Response::HTTP_NOT_FOUND);
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->door->stands(customerId: (int) $request->user()->id));
    }

    public function ask(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), WholesaleDoor::rules());
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], Response::HTTP_FORBIDDEN);
        }
        try {
            $this->door->ask(customerId: (int) $request->user()->id, said: $validator->validated());
        } catch (WholesaleRefusedException $refused) {
            return response()->json(['message' => $refused->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json(['message' => translate('your_request_was_sent_read_the_answer_here')] + $this->door->stands(customerId: (int) $request->user()->id));
    }
}
