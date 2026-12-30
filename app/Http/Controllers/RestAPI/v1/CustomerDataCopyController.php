<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Services\Privacy\CopyOfACustomersData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A customer asks the app for a copy of their own data; whose it is comes from the token alone. */
class CustomerDataCopyController extends Controller
{
    public function __construct(private readonly CopyOfACustomersData $copy)
    {
    }

    public function state(Request $request): JsonResponse
    {
        return response()->json($this->copy->state(customerId: $request->user()->id));
    }

    public function ask(Request $request): JsonResponse
    {
        return response()->json($this->copy->ask(customerId: $request->user()->id), 202);
    }

    public function download(Request $request): JsonResponse|StreamedResponse
    {
        $written = $this->copy->read(customerId: $request->user()->id);
        if ($written === null) {
            return response()->json(['message' => translate('no_copy_of_your_data_is_ready')], 404);
        }

        return response()->streamDownload(static fn () => print $written, 'my-data.json', ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store, private']);
    }
}
