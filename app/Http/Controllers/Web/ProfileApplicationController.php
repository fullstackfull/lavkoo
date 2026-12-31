<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\ProfileApplicationRequest;
use App\Services\Profiles\Members\PageApplications;
use App\Services\Profiles\SocialNetworks;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** The form for whoever wants a page of their own here. While the shop takes nobody it is not there. */
class ProfileApplicationController extends Controller
{
    /** A form nobody has yet asked for is short: these many networks are asked about. */
    private const NETWORKS_ASKED = 4;

    public function __construct(private readonly PageApplications $applications)
    {
    }

    public function show(SocialNetworks $networks): View
    {
        abort_unless($this->applications->areTaken() && ($kinds = $this->applications->kinds())->isNotEmpty(), 404);

        return view('web-views.profiles.apply', ['kinds' => $kinds, 'networks' => array_slice($networks->allowed(), 0, self::NETWORKS_ASKED), 'isSent' => session('asked_for_a_page', false)]);
    }

    public function send(ProfileApplicationRequest $request): RedirectResponse
    {
        // A field no person sees: a machine that fills it is thanked and nothing is kept.
        $request->filled('website') || $this->applications->take($request->validated());

        return redirect()->route('profile.apply')->with('asked_for_a_page', true);
    }
}
