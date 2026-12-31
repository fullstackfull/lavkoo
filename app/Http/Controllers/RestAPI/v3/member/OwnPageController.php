<?php

namespace App\Http\Controllers\RestAPI\v3\member;

use App\Http\Requests\Member\OwnNetworksRequest;
use App\Http\Requests\Member\OwnPageLookRequest;
use App\Http\Requests\Member\OwnPageRequest;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\Profiles\Members\MemberDoor;
use App\Services\Profiles\Members\MemberPrincipal;
use App\Services\Profiles\SocialNetworks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The page itself: what it says, how it looks, and the way of a change to the shop. */
class OwnPageController extends MemberApiController
{
    #[ApiDoc(
        summary: 'The own page, where its changes are, and which parts of the app are on for this person',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function page(Request $request): JsonResponse
    {
        return response()->json($this->told->page(MemberPrincipal::of($request)));
    }

    #[ApiDoc(
        summary: 'Keeps the words and pictures this person may change; customers see them once the shop approved them',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function savePage(OwnPageRequest $request): JsonResponse
    {
        return $this->kept($request, fn (MemberPrincipal $member) => $this->draft->writePage($member, $request->validated()), translate('kept_and_nobody_sees_it_before_you_send_it'));
    }

    #[ApiDoc(
        summary: 'Keeps the accounts on social networks, each as an address or a name there; `networks.waits` of the page says whether the shop approves them first',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function saveNetworks(OwnNetworksRequest $request, SocialNetworks $networks): JsonResponse
    {
        return $this->kept($request, fn (MemberPrincipal $member) => $this->draft->writeNetworks($member, $request->validated('networks')),
            $networks->waitForTheShop() ? translate('kept_and_nobody_sees_it_before_you_send_it') : translate('your_accounts_are_on_your_page'));
    }

    #[ApiDoc(
        summary: 'What is written and not on the page yet, beside what stands there now',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function changes(Request $request): JsonResponse
    {
        return response()->json($this->told->changes(MemberPrincipal::of($request)));
    }

    #[ApiDoc(
        summary: 'The address of the page as it would be, good for an hour',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function preview(Request $request): JsonResponse
    {
        $address = $this->draft->addressToLookAt(MemberPrincipal::of($request));

        return $address === null ? self::refused(translate('there_is_nothing_to_send_yet')) : response()->json(['address' => $address]);
    }

    #[ApiDoc(
        summary: 'How the page looks and what may be chosen',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function look(Request $request): JsonResponse
    {
        return response()->json($this->told->look(MemberPrincipal::of($request)));
    }

    #[ApiDoc(
        summary: 'Keeps the look; a setting sent empty is as the shop has it',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function saveLook(OwnPageLookRequest $request): JsonResponse
    {
        return $this->kept($request, fn (MemberPrincipal $member) => $this->draft->writeLook($member, $request->validated('settings')), translate('kept_and_nobody_sees_it_before_you_send_it'));
    }

    #[ApiDoc(
        summary: 'Sends the changes to the shop',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function send(Request $request): JsonResponse
    {
        return $this->kept($request, $this->draft->send(...), translate('your_changes_are_with_the_shop'));
    }

    #[ApiDoc(
        summary: 'Takes the changes back while the shop has not decided',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function takeBack(Request $request): JsonResponse
    {
        return $this->kept($request, $this->draft->takeBack(...), translate('you_have_your_changes_back'));
    }

    #[ApiDoc(
        summary: 'Throws away what was written and not sent',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function throwAway(Request $request): JsonResponse
    {
        return $this->kept($request, $this->draft->throwAway(...), translate('your_page_stays_as_it_is'));
    }

    #[ApiDoc(
        summary: 'Ends the sign-in of this phone',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function signOut(Request $request, MemberDoor $door): JsonResponse
    {
        $door->signOutOfTheApp($request->user('member'));

        return response()->json(['signed_out' => true]);
    }
}
