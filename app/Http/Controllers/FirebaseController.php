<?php

namespace App\Http\Controllers;

use App\Http\Requests\Request;
use App\Models\Seller;
use App\Services\Marketplace\SellerDevices;
use App\Services\Marketplace\SellerPermissionService;
use App\Utils\Helpers;
use App\Models\BusinessSetting;
use App\Models\User;
use App\Services\Notification\BrowserPushTopics;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class FirebaseController extends Controller
{
    public function __construct(
        private readonly BrowserPushTopics $browserTopics,
        private readonly SellerPermissionService $permissions,
        private readonly SellerDevices $devices,
    ) {
    }

    public function subscribeToTopic(Request $request): JsonResponse
    {
        $request->validate([
            'token' => 'required|string',
            'topic' => 'required|string',
        ]);

        $token = $request->input('token');
        $topic = $request->input('topic');

        $customer = Auth::guard('customer')->user();
        if ($customer) {
            User::where('id', $customer->id)->update(['cm_firebase_token_web' => $token]);
        }

        // The token is kept either way: it is what a message about this customer's own order is sent to.
        if (!$this->browserTopics->mayHold(topic: $topic)) {
            return response()->json(['message' => 'This browser may not join this topic'], 403);
        }

        try {
            $messaging = app('firebase.messaging');
            if ($messaging) {
                $messaging->subscribeToTopic($topic, $token);
                $this->browserTopics->leaveTheOthers(messaging: $messaging, token: $token, joined: $topic);
                return response()->json(['message' => 'Successfully subscribed to topic'], 200);
            }
            return response()->json(['message' => 'Unauthorized'], 401);
        } catch (\Exception $exception) {
            report($exception);

            return response()->json(['message' => translate('something_went_wrong')], 503);
        }
    }

    public function saveSellerWebToken(Request $request): JsonResponse
    {
        $request->validate(['token' => 'required|string']);

        $seller = Auth::guard('seller')->user();
        // A staff member is signed in as the shop, and reaches this only while they have devices of their own: the shop's row is its owner's.
        $staffId = session('seller_staff_id');
        if ($seller && !$staffId) {
            Seller::where('id', $seller->id)->update(['cm_firebase_token_web' => $request->input('token')]);
        }

        if ($seller && $this->devices->isOn()) {
            $person = $this->permissions->principalForSeller(sellerId: $seller->id, staffId: $staffId);
            $person && $this->devices->registerThisBrowser(person: $person, pushToken: $request->input('token'), language: getDefaultLanguage());
        }

        return response()->json(['message' => 'Token saved'], 200);
    }
}
