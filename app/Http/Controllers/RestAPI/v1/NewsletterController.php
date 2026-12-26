<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\Marketing\NewsletterSignup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The form of the theme's newsletter section, for the customer app. */
class NewsletterController extends Controller
{
    #[ApiDoc(
        summary: 'Ask for the newsletter of the storefront being served',
        description: 'The same list, the same check for an address already on it and the same record of consent as the form on the website: a signed-in customer '
            . 'gives their consent, and an address typed by a guest is recorded as a claim. `subscribed` is false when the address was on the list already.',
        audience: ApiDoc::CUSTOMER_APP,
        visibility: ApiDoc::PARTNER_VISIBLE,
        stability: ApiDoc::STABLE,
        since: 'v1',
    )]
    public function signUp(Request $request, NewsletterSignup $newsletter): JsonResponse
    {
        $asked = $request->validate(['email' => 'required|email|max:191']);
        $customerId = auth('api')->id();
        $isNew = $newsletter->signUp(email: $asked['email'], customerId: $customerId === null ? null : (int) $customerId);

        return response()->json([
            'subscribed' => $isNew,
            'message' => translate($isNew ? 'Your_subscription_successfully_done' : 'You_already_subscribed_this_site'),
        ]);
    }
}
