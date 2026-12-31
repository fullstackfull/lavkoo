<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Http\Controllers\Controller;
use App\Models\Profile\ProfileSettingFile;
use App\Services\AdminService;
use App\Services\AuditLogger;
use App\Services\Profiles\Carry\BringSettingsIn;
use App\Services\Profiles\Carry\CarriedAgreements;
use App\Services\Profiles\Carry\ChangeInWords;
use App\Services\Profiles\Carry\SettingsFile;
use App\Services\Profiles\Commission\CommissionStage;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\SettingsChangedMeanwhileException;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Takes the settings of the profiles out into a file and brings those of another shop in. For the main administrator alone, and nowhere while the shop has it off. */
class ProfileSettingFileController extends Controller
{
    private const LARGEST_KB = 512;

    public function __construct(private readonly BringSettingsIn $carry, private readonly CommissionStage $commission)
    {
    }

    public function callAction($method, $parameters): mixed
    {
        abort_unless($this->carry->isOn(), 404);
        abort_unless(app(AdminService::class)->isMasterAdmin(admin: auth('admin')->user()), 403);

        return parent::callAction($method, $parameters);
    }

    public function index(): View
    {
        return view('admin-views.profiles.settings-file', [
            'files' => ProfileSettingFile::query()->latest('id')->paginate(15),
            'withAgreements' => $this->commission->isOn(),
        ]);
    }

    public function takeOut(Request $request, SettingsFile $file, AuditLogger $audit): StreamedResponse
    {
        $withAgreements = $request->boolean('agreements') && $this->commission->isOn();
        $content = $file->write(withAgreements: $withAgreements);
        $audit->record(action: 'profile.settings_taken_out', context: ['with_agreements' => $withAgreements]);

        return response()->streamDownload(static function () use ($content): void {
            echo $content;
        }, 'profiles-' . now()->format('Y-m-d') . '.json', ['Content-Type' => 'application/json']);
    }

    public function bringIn(Request $request): RedirectResponse
    {
        $request->validate(['settings_file' => ['required', 'file', 'mimetypes:application/json,text/plain', 'max:' . self::LARGEST_KB]]);
        $sent = $request->file('settings_file');

        try {
            $file = $this->carry->keep(file: (string) $sent->get(), called: $sent->getClientOriginalName(), by: auth('admin')->id());
        } catch (ProfileRefusedException $refused) {
            ToastMagic::error($refused->getMessage());

            return back();
        }

        return redirect()->route('admin.profiles.settings-file.show', $file->id);
    }

    public function show(ProfileSettingFile $file, CarriedAgreements $agreements, ChangeInWords $words): View
    {
        abort_unless($file->isWaiting(), 404);
        $changes = $this->carry->changes($file);
        $places = collect($changes)->map($words->of(...))->groupBy('where');

        return view('admin-views.profiles.settings-file-shown', [
            'file' => $file,
            'places' => $places->map(static fn ($of) => $of->where('is_switch', false))->filter->isNotEmpty(),
            'switches' => $places->flatten(1)->where('is_switch', true),
            'agreements' => $this->commission->isOn() ? $agreements->here($file->content['agreements']) : collect(),
            'agreementsAreOff' => !$this->commission->isOn() && $file->content['agreements'] !== [],
            'seal' => BringSettingsIn::seal($changes),
        ]);
    }

    public function agree(Request $request, ProfileSettingFile $file): RedirectResponse
    {
        $sent = $request->validate(['seen' => ['required', 'string', 'size:64']]);

        try {
            $asked = $this->carry->agree(
                file: $file, seen: $sent['seen'], withSwitches: $request->boolean('switches'),
                withAgreements: $request->boolean('agreements') && $this->commission->isOn(), by: (int) auth('admin')->id(),
            );
        } catch (SettingsChangedMeanwhileException) {
            ToastMagic::error(translate('somebody_changed_these_settings_after_you_opened_them_so_look_again'));

            return back();
        }
        ToastMagic::success($asked === 0 ? translate('the_settings_are_in_force') : translate('the_settings_are_in_force_and_what_people_earn_waits_for_a_second_person'));

        return redirect()->route('admin.profiles.settings-file.index');
    }

    public function throwAway(ProfileSettingFile $file): RedirectResponse
    {
        abort_unless($file->isWaiting(), 404);
        $file->delete();
        ToastMagic::success(translate('the_file_is_thrown_away_and_nothing_changed'));

        return redirect()->route('admin.profiles.settings-file.index');
    }

    public function takeBack(ProfileSettingFile $file): RedirectResponse
    {
        try {
            $stay = $this->carry->takeBack(file: $file, by: (int) auth('admin')->id());
        } catch (SettingsChangedMeanwhileException) {
            ToastMagic::error(translate('this_file_is_not_in_force'));

            return back();
        }
        ToastMagic::success($stay === 0 ? translate('everything_is_as_it_was_before_the_file') : translate('what_was_changed_after_the_file_stayed_as_it_is') . ': ' . $stay);

        return back();
    }
}
