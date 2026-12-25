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
        return response()->json(HelpTopic::where(['type' => 'default', 'status' => 1])->orderBy('ranking')->orderBy('id')->get(), 200);
    }

    /**
     * A guest of the mobile API, and the identifier it is known by.
     *
     * The identifier scopes that guest's cart, their saved addresses and their orders, so with `gcc.identity.guest_id.unguessable` on it is
     * minted at random rather than taken from the auto-increment counter (A2-07). `GuestIdentifier` is the one place that decides.
     *
     * An app that can keep a secret says so with `keeps_a_secret=1` and is told one, this once, as `guest_secret`: it sends it back in the
     * `X-Guest-Secret` header, and whether anybody is asked for it is `gcc.identity.guest_id.proof`. It is given whatever that setting says,
     * so that guests are ready before they are asked. A build that does not know the parameter cannot send it, and is answered as it always
     * was. The answer that carries a secret is kept by no cache on the way.
     */
    public function get_guest_id(Request $request, GuestIdentifier $identifiers): JsonResponse
    {
        $keepsASecret = $request->boolean('keeps_a_secret');
        $secret = $keepsASecret ? $identifiers->newSecret() : null;
        $guest = $identifiers->create(attributes: ['ip_address' => $request->ip(), 'created_at' => now()], secret: $secret);

        return response()->json(
            data: ['guest_id' => $guest->id] + ($secret === null ? [] : ['guest_secret' => $secret]),
            headers: $keepsASecret ? ['Cache-Control' => 'no-store, private'] : [],
        );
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
