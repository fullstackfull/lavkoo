<?php

namespace App\Http\Controllers\RestAPI\v3\member;

use App\Http\Requests\Member\OwnLinkRequest;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\Profiles\Commission\CommissionStage;
use App\Services\Profiles\Credit\CreditFigures;
use App\Services\Profiles\Credit\ProfileLinks;
use App\Services\Profiles\Members\MemberPrincipal;
use App\Services\Profiles\ProfileRefusedException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\AI\app\Services\CreatorAdvice\CreatorAdvice;

/** What a member shares, what came of it and what it earns. A part the shop has not turned on is not there. */
class OwnFiguresController extends MemberApiController
{
    #[ApiDoc(
        summary: 'The own links and coupons and what they brought in 30, 90 or 365 days',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function links(Request $request, ProfileLinks $links): JsonResponse
    {
        abort_unless($links->areSeen(), 404);

        return response()->json($this->told->links(MemberPrincipal::of($request), CreditFigures::period(requestString('days'))));
    }

    #[ApiDoc(
        summary: 'Makes a link to one of the pages that were offered; asked again it answers the same link',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function makeLink(OwnLinkRequest $request, ProfileLinks $links): JsonResponse
    {
        abort_unless($links->areMadeByThem(), 404);

        return $this->kept(
            $request,
            static fn (MemberPrincipal $member) => $links->make($member->profile, $request->validated('opens')),
            translate('the_link_is_ready'),
            fn (MemberPrincipal $member): array => $this->told->links($member, CreditFigures::period(requestString('days'))),
        );
    }

    #[ApiDoc(
        summary: 'The address of one of the own pages, at the moment it is sent to somebody: a link of theirs where the shop lets them have one',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function share(OwnLinkRequest $request, ProfileLinks $links): JsonResponse
    {
        try {
            return response()->json(['address' => $links->send(MemberPrincipal::of($request)->profile, $request->validated('opens'))]);
        } catch (ProfileRefusedException $refused) {
            return self::refused($refused->getMessage());
        }
    }

    #[ApiDoc(
        summary: 'What is expected, approved and paid, by currency, and the products it came from',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function earnings(Request $request, CommissionStage $stage): JsonResponse
    {
        abort_unless($stage->isSeen(), 404);

        return response()->json($this->told->earnings(MemberPrincipal::of($request)));
    }

    #[ApiDoc(
        summary: 'What the own figures suggest, each with the figures it rests on and the page it is accepted in',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function advice(Request $request, CreatorAdvice $advice): JsonResponse
    {
        abort_unless($advice->isSeen(), 404);

        return response()->json($this->told->advice(MemberPrincipal::of($request)));
    }
}
