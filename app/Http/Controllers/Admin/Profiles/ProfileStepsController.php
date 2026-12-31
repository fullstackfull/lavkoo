<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Http\Controllers\Controller;
use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\ProfileNames;
use App\Services\Profiles\ProfileSteps;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** The countries and the themes that say something otherwise than the shop, and why a setting is as it is where several speak. */
class ProfileStepsController extends Controller
{
    private const MOST_PEOPLE_TO_CHOOSE_FROM = 300;

    public function index(Request $request, ProfileSteps $steps, ProfileNames $names): View
    {
        abort_unless($steps->isOn(), 404);
        $asked = $request->validate(['country' => ['nullable', 'string', 'max:8'], 'theme' => ['nullable', 'integer'], 'type' => ['nullable', 'integer'], 'profile' => ['nullable', 'integer']]);
        [$countries, $themes] = [$steps->countries(), $steps->themes()];
        $country = $steps->hasCountry((string) ($asked['country'] ?? '')) ? $asked['country'] : $countries[0]['code'];
        $theme = $themes->firstWhere('theme.id', (int) ($asked['theme'] ?? 0))['theme']->id ?? $steps->themeOf($country);
        $profile = PublicProfile::query()->with(['type', 'shop'])->find($asked['profile'] ?? null);
        $type = $profile?->type_id ?? ProfileType::query()->find($asked['type'] ?? null)?->id;

        return view('admin-views.profiles.steps', [
            'countries' => $countries,
            'themes' => $themes,
            'types' => ProfileType::query()->orderBy('id')->get()->mapWithKeys(static fn (ProfileType $one): array => [$one->id => $names->of($one, 'many')]),
            'people' => PublicProfile::query()->with('shop')->latest('id')->limit(self::MOST_PEOPLE_TO_CHOOSE_FROM)->get(),
            'asked' => ['country' => $country, 'theme' => $theme, 'type' => $type, 'profile' => $profile?->id],
            'rows' => $steps->whoWins(country: $country, themeId: $theme, typeId: $type, profile: $profile),
        ]);
    }
}
