<?php

namespace App\Http\Controllers\RestAPI\v3\member;

use App\Http\Requests\Admin\Profiles\ProfileGoodsRequest;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\Profiles\Members\MemberPrincipal;
use App\Services\Profiles\ProfileGoods;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The products a member recommends. No price and no stock is in any answer. */
class OwnGoodsController extends MemberApiController
{
    #[ApiDoc(
        summary: 'The lists of products on the own page, with the changes in them',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function lists(Request $request): JsonResponse
    {
        return response()->json($this->told->goods(MemberPrincipal::of($request)));
    }

    #[ApiDoc(
        summary: 'Products on sale by a word of their name or code, at most twelve',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function find(ProfileGoods $goods): JsonResponse
    {
        return response()->json(['goods' => $goods->toPickFrom(words: requestString('q'), category: (int) requestString('category'), brand: (int) requestString('brand'))]);
    }

    #[ApiDoc(
        summary: 'Keeps one list whole, with its products in their order; a new one where no list is named',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function save(ProfileGoodsRequest $request, ?string $list = null): JsonResponse
    {
        return $this->kept(
            $request,
            fn (MemberPrincipal $member) => $this->draft->writeList($member, $request->validated(), $list === null ? null : (int) $list),
            translate('kept_and_nobody_sees_it_before_you_send_it'),
            $this->told->goods(...),
        );
    }

    #[ApiDoc(
        summary: 'Takes one list away',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::BETA,
        since: 'v3',
        group: 'profile',
    )]
    public function remove(Request $request, string $list): JsonResponse
    {
        return $this->kept($request, fn (MemberPrincipal $member) => $this->draft->removeList($member, (int) $list), translate('kept_and_nobody_sees_it_before_you_send_it'), $this->told->goods(...));
    }
}
