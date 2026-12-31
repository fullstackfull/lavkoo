<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Profiles\ProfileGoodsRequest;
use App\Models\Product;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\ProfileGoods;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/** The lists of goods a profile recommends. */
class ProfileGoodsController extends Controller
{
    public function __construct(private readonly ProfileGoods $goods)
    {
    }

    public function store(ProfileGoodsRequest $request, PublicProfile $profile): RedirectResponse
    {
        return $this->saved($this->goods->write(profile: $profile, sent: $request->validated()));
    }

    public function update(ProfileGoodsRequest $request, PublicProfile $profile, int $list): RedirectResponse
    {
        return $this->saved($this->goods->write(profile: $profile, sent: $request->validated(), list: $profile->collections()->findOrFail($list)));
    }

    public function delete(PublicProfile $profile, int $list): RedirectResponse
    {
        $this->goods->remove($profile->collections()->findOrFail($list));
        ToastMagic::success(translate('the_list_is_taken_away'));

        return back();
    }

    public function find(): JsonResponse
    {
        $words = mb_substr(trim(requestString('q')), 0, 80);

        return response()->json(['goods' => $words === '' ? [] : $this->goods->find($words)->map(fn (Product $product): array => [
            'id' => $product->id,
            'name' => $this->goods->labelOf(product: $product),
            'picture' => getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product'),
        ])->all()]);
    }

    private function saved(ProfileCollection $list): RedirectResponse
    {
        ToastMagic::success(translate('the_list_is_saved'));

        return redirect()->to(url()->previous() . '#list-' . $list->id);
    }
}
