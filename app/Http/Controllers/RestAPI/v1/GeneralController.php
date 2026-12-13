<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\HelpTopic;
use App\Services\Identity\GuestIdentifier;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class GeneralController extends Controller
{
    public function faq(): JsonResponse
    {
        return response()->json(HelpTopic::orderBy('ranking')->get(), 200);
    }

    /**
     * A guest of the mobile API, and the identifier it is known by.
     *
     * The identifier is the whole of that guest's identity -- it scopes their cart, their saved addresses and their orders -- so with
     * `gcc.identity.guest_id.unguessable` on it is minted at random rather than taken from the auto-increment counter (A2-07).
     * `GuestIdentifier` is the one place that decides; the response shape is the same either way, so no app build changes.
     */
    public function get_guest_id(Request $request, GuestIdentifier $identifiers): JsonResponse
    {
        $guest = $identifiers->create([
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return response()->json(['guest_id' => $guest->id], 200);
    }

    public function contact_store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'mobile_number' => 'required',
            'subject' => 'required',
            'message' => 'required',
            'email' => 'required',
            'name' => 'required',
        ], [
            'name.required' => translate('Name is Empty!'),
            'mobile_number.required' => translate('Mobile Number is Empty!'),
            'subject.required' => translate('Subject_is_Empty'),
            'message.required' => translate('Message_is_Empty'),
            'email.required' => translate('Email is Empty!'),
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        Contact::create([
            'name' => $request['name'],
            'email' => $request['email'],
            'mobile_number' => $request['mobile_number'],
            'subject' => $request['subject'],
            'message' => $request['message']
        ]);

        return response()->json(['message' => 'your_message_send_successfully'], 200);
    }
}
