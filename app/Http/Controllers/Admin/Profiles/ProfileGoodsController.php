<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Profiles\ProfileGoodsRequest;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\ProfileGoods;
use App\Services\Staff\StaffCountryScope;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The lists of goods a profile recommends. */
class ProfileGoodsController extends Controller
{
    public function __construct(private readonly ProfileGoods $goods, private readonly StaffCountryScope $countries)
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

    public function find(Request $request): JsonResponse
    {
        $this->countries->readAsTheEmployee(request: $request, admin: auth('admin')->user(), subjects: []);

        return response()->json(['goods' => $this->goods->toPickFrom(words: requestString('q'), category: (int) requestString('category'), brand: (int) requestString('brand'))]);
    }

    private function saved(ProfileCollection $list): RedirectResponse
    {
        ToastMagic::success(translate('the_list_is_saved'));

        return redirect()->to(url()->previous() . '#list-' . $list->id);
    }
}
