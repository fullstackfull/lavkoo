<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\ProfileController as PagesOfTheProfiles;
use App\Models\Profile\ProfileSettingRevision;
use App\Models\Profile\ProfileSettingSheet;
use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Models\Theme;
use App\Services\AdminService;
use App\Services\Profiles\ProfileAddresses;
use App\Services\Profiles\ProfileNames;
use App\Services\Profiles\ProfileSettingRegistry;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileSheets;
use App\Services\Profiles\ProfileSteps;
use App\Services\Profiles\SettingsChangedMeanwhileException;
use App\Services\Storefront\StorefrontChoice;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** The settings of the profiles at one step (the shop, a country, a theme, a type, one profile): written beside those in force, looked at, then put in force. */
class ProfileSettingsController extends Controller
{
    /** The number of no theme, which asks what holds without one. */
    private const NO_THEME = 0;

    public function __construct(private readonly ProfileSheets $sheets, private readonly ProfileSettings $settings, private readonly AdminService $admins, private readonly ProfileSteps $places)
    {
    }

    public function show(ProfileNames $names, string $step = 'store', string $id = ''): View
    {
        $of = $this->subject(step: $step, id: $id);
        $sheet = $this->sheetOf(step: $step, id: $id);
        $type = $of instanceof ProfileType ? $of : ($of instanceof PublicProfile ? $of->type : null);

        return view('admin-views.profiles.settings', [
            'step' => $step,
            'id' => $id,
            'sheet' => $sheet,
            'values' => $sheet->draft ?? $sheet->live ?? [],
            'called' => match (true) {
                $of instanceof ProfileType => $names->of($of, 'many'),
                $of instanceof PublicProfile => $of->said('name') ?? (string) $of->shop?->name,
                $of instanceof Theme => $of->name,
                default => $of === null ? null : StorefrontChoice::nameOf(country: $of),
            },
            'groups' => collect($this->keysOf($step))->groupBy('group', preserveKeys: true),
            'above' => fn (string $key): array => $this->above(key: $key, step: $step, type: $type),
            'allowed' => $this->settings->get('limits.cards'),
            'withPlaces' => $this->places->isOn(),
            'maySwitch' => $this->mayTurnSwitches(),
            'history' => $sheet->exists ? $this->sheets->history($sheet) : collect(),
        ]);
    }

    public function save(Request $request, string $step = 'store', string $id = ''): RedirectResponse
    {
        $this->subject(step: $step, id: $id);
        $sent = $request->validate([
            'settings' => ['array'],
            'do' => ['required', 'in:draft,look,publish'],
            'seen' => ['required', 'integer'],
            'publish_at' => ['nullable', 'date', 'after:now'],
        ]);
        $sheet = $this->sheetOf(step: $step, id: $id);
        $plan = $sent['do'] === 'draft' && !empty($sent['publish_at']) ? Carbon::parse($sent['publish_at']) : null;

        if ($sheet->exists && $sheet->revision !== (int) $sent['seen']) {
            return $this->changedMeanwhile();
        }
        $values = $this->otherwiseThanAbove(step: $step, values: array_intersect_key($sent['settings'] ?? [], $this->keysOf($step)));
        $values = $this->mayTurnSwitches() ? $values : ProfileSettingRegistry::withTheSwitchesOf(values: $values, live: $sheet->live);
        $sheet = $this->sheets->keepDraft(sheet: $sheet, values: $values, by: auth('admin')->id(), publishAt: $plan);

        if ($sent['do'] === 'look') {
            return $this->look($sheet);
        }
        if ($sent['do'] === 'publish') {
            try {
                $this->sheets->publish(sheet: $sheet, seenRevision: (int) $sent['seen'], by: auth('admin')->id());
            } catch (SettingsChangedMeanwhileException) {
                return $this->changedMeanwhile();
            }
        }
        ToastMagic::success(match (true) {
            $sent['do'] === 'publish' => translate('the_settings_are_in_force'),
            $plan !== null => translate('the_settings_will_be_in_force_at_the_time_you_chose'),
            default => translate('kept_as_a_draft_and_nobody_sees_it_yet'),
        });

        return redirect()->route('admin.profiles.settings.show', $this->address($step, $id));
    }

    public function dropDraft(string $step = 'store', string $id = ''): RedirectResponse
    {
        $this->subject(step: $step, id: $id);
        $sheet = $this->sheetOf(step: $step, id: $id);
        if ($sheet->exists) {
            $this->sheets->dropDraft($sheet);
        }
        ToastMagic::success(translate('the_draft_is_thrown_away'));

        return redirect()->route('admin.profiles.settings.show', $this->address($step, $id));
    }

    public function goBack(int $revision): RedirectResponse
    {
        $sheet = $this->sheets->goBackTo(ProfileSettingRevision::query()->findOrFail($revision), by: auth('admin')->id(), mayTurnSwitches: $this->mayTurnSwitches());
        ToastMagic::success(translate('the_earlier_settings_are_in_force_again'));

        return redirect()->route('admin.profiles.settings.show', $this->addressOf($sheet));
    }

    /** Opens the page of one profile as it is written now, shown to customers or not. */
    public function lookAt(PublicProfile $profile): RedirectResponse
    {
        $sheet = $this->sheets->find(scope: 'profile', scopeId: $profile->id);
        if (!$sheet->exists) {
            $sheet->fill(['live' => []])->save();
        }

        return $this->look($sheet);
    }

    private function look(ProfileSettingSheet $sheet): RedirectResponse
    {
        $path = $this->pageToLookAt($sheet);
        if ($path === null) {
            ToastMagic::error(translate('choose_a_type_and_publish_a_profile_first_so_there_is_something_to_look_at'));

            return redirect()->route('admin.profiles.settings.show', $this->addressOf($sheet));
        }

        return redirect()->to(url($path) . '?' . PagesOfTheProfiles::PREVIEW . '=' . $this->sheets->previewToken($sheet));
    }

    private function pageToLookAt(ProfileSettingSheet $sheet): ?string
    {
        $addresses = app(ProfileAddresses::class);
        if ($sheet->scope === 'profile') {
            return $addresses->path(PublicProfile::query()->with('type')->findOrFail($sheet->scope_id));
        }
        $someone = PublicProfile::query()->shown()->with('type')->when($sheet->scope === 'type', static fn ($query) => $query->where('type_id', $sheet->scope_id))
            ->get()->sortBy(static fn (PublicProfile $profile): int => (int) !in_array($profile->type->prefix, ProfileAddresses::LISTED, true))->first();

        return match (true) {
            $someone === null => null,
            in_array($someone->type->prefix, ProfileAddresses::LISTED, true) => '/' . $someone->type->prefix,
            default => $addresses->path($someone),
        };
    }

    /** @return array{value: mixed, from: string, limited: bool} what holds here while this step says nothing itself */
    private function above(string $key, string $step, ?ProfileType $type): array
    {
        return match ($step) {
            'store' => ['value' => ProfileSettingRegistry::of($key)['default'], 'from' => 'shipped', 'limited' => false],
            // What the shop says to every country and under every theme.
            'country', 'theme' => $this->settings->explain(key: $key, themeId: self::NO_THEME, country: ''),
            default => $this->settings->explain(key: $key, typeId: $step === 'profile' ? $type?->id : null),
        };
    }

    /**
     * Several answers to one question are sent whole, so beneath the shop those that say the same as the step above are left to it.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function otherwiseThanAbove(string $step, array $values): array
    {
        return $step === 'store' ? $values : array_filter($values, fn (mixed $value, string $key): bool => !is_array($value)
            || array_diff($above = $this->above(key: $key, step: $step, type: null)['value'], $value) !== [] || array_diff($value, $above) !== [], ARRAY_FILTER_USE_BOTH);
    }

    /** @return array<string, array<string, mixed>> what may be said at a step, without what people earn */
    private function keysOf(string $step): array
    {
        return array_diff_key($step === 'country' ? ProfileSettingRegistry::ofACountry() : ProfileSettingRegistry::at($step), ProfileSettingRegistry::ofTheCommission());
    }

    private function sheetOf(string $step, string $id): ProfileSettingSheet
    {
        return $step === 'country' ? $this->sheets->find(scope: 'store', country: $id) : $this->sheets->find(scope: $step, scopeId: (int) $id);
    }

    private function subject(string $step, string $id): ProfileType|PublicProfile|Theme|string|null
    {
        return match ($step) {
            'store' => null,
            'country' => $this->places->isOn() && $this->places->hasCountry($id) ? $id : abort(404),
            'theme' => $this->places->isOn() ? Theme::query()->findOrFail($id) : abort(404),
            'type' => ProfileType::query()->findOrFail($id),
            'profile' => PublicProfile::query()->with(['type', 'shop', 'translations'])->findOrFail($id),
        };
    }

    /** @return array<string, string> */
    private function address(string $step, string $id): array
    {
        return $step === 'store' ? [] : ['step' => $step, 'id' => $id];
    }

    /** @return array<string, string> */
    private function addressOf(ProfileSettingSheet $sheet): array
    {
        return $sheet->storefront_country === '' ? $this->address($sheet->scope, (string) $sheet->scope_id) : $this->address('country', $sheet->storefront_country);
    }

    /** Whether the profiles are on, and whether their people may sign in, is a word of the master role alone. */
    private function mayTurnSwitches(): bool
    {
        return $this->admins->isMasterAdmin(admin: auth('admin')->user());
    }

    private function changedMeanwhile(): RedirectResponse
    {
        ToastMagic::error(translate('somebody_changed_these_settings_after_you_opened_them_so_look_again'));

        return back()->withInput();
    }
}
