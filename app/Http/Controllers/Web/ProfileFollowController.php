<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Profiles\ProfileAddresses;
use App\Services\Profiles\ProfileDirectory;
use App\Services\Profiles\ProfileFollowing;
use App\Services\Profiles\ProfileSystem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** A customer follows somebody, or does so no longer. Whoever has not signed in is led to the door by the middleware of the route. */
class ProfileFollowController extends Controller
{
    public function __invoke(Request $request, int $profile, ProfileSystem $system, ProfileDirectory $directory, ProfileFollowing $following, ProfileAddresses $addresses): RedirectResponse
    {
        abort_unless($system->isShownOn('web') && $following->isOn(), 404);
        $followed = $directory->shown()->findOrFail($profile);
        $following->set(profile: $followed, customerId: (int) auth('customer')->id(), follows: $request->boolean('follow'));

        return redirect()->to($addresses->path($followed));
    }
}
