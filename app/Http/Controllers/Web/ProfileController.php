<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Profile\ProfileType;
use App\Services\Profiles\ProfileCard;
use App\Services\Profiles\ProfileDirectory;
use App\Services\Profiles\ProfileFollowing;
use App\Services\Profiles\ProfileNames;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileStorefront;
use App\Services\Profiles\ProfileSystem;
use App\Traits\ShowsAProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The lists of the people and shops of this shop, and the page of each. While the shop shows no profiles, none of these addresses is there.
 * What it asks is handed to each action and not kept, so that the draft one request looks at is not the answer of the next.
 */
class ProfileController extends Controller
{
    use ShowsAProfile;

    /** Asked with this, an address is read with the settings of a draft (`ProfileSheets::previewToken()`). */
    public const PREVIEW = 'profile_preview';

    public function index(Request $request, string $kind, ProfileSystem $system, ProfileDirectory $directory, ProfileCard $cards, ProfileNames $names, ProfileFollowing $following): Response
    {
        $isPreview = $this->open(request: $request, system: $system);
        $type = ProfileType::query()->active()->where('prefix', $kind)->firstOrFail();
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 60) : '';

        $customer = $following->isOn() ? auth('customer')->id() : null;
        $followed = $customer !== null && $request->boolean('followed');

        return $this->answer(isPreview: $isPreview, view: 'web-views.profiles.index', data: [
            'title' => $title = $names->of($type, 'list_title'),
            'text' => $text = $names->of($type, 'list_text'),
            'robotsMetaContentData' => $this->saidToSearchEngines(title: $title, description: $text),
            'cards' => $directory->page(type: $type, search: $search, followedBy: $followed ? $customer : null)->withQueryString(),
            'look' => $cards->look(type: $type),
            'search' => $search,
            'mayAskForFollowed' => $customer !== null,
            'followed' => $followed,
            'isEndless' => app(ProfileSettings::class)->get('directory.endless', typeId: $type->id),
        ]);
    }

    public function show(Request $request, string $kind, string $slug, ProfileSystem $system, ProfileStorefront $storefronts): Response|RedirectResponse
    {
        $isPreview = $this->open(request: $request, system: $system);
        $found = $this->whoIsAt(request: $request, address: "/$kind/$slug", slug: $slug, isPreview: $isPreview);
        if ($found instanceof RedirectResponse) {
            return $found;
        }
        [$profile, $written] = $found;

        return $this->answer(isPreview: $isPreview, view: 'web-views.profiles.show', data: $this->pageOf($profile, $written) + [
            'ownShop' => $storefronts->isOpen($profile) ? $storefronts->address($profile) . ($isPreview ? '?' . self::PREVIEW . '=' . $request->query(self::PREVIEW) : '') : null,
        ]);
    }
}
