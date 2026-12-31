<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\ProfileController as PagesOfTheProfiles;
use App\Http\Requests\Admin\Profiles\ProfileMemberRequest;
use App\Models\Profile\ProfileChangeRequest;
use App\Models\Profile\ProfileMember;
use App\Models\Profile\PublicProfile;
use App\Models\Seller;
use App\Services\Profiles\Members\MemberAccounts;
use App\Services\Profiles\Members\MemberApproval;
use App\Services\Profiles\Members\MemberDoor;
use App\Services\Profiles\Members\PageApplications;
use App\Services\Profiles\Members\PageAsItWouldBe;
use App\Services\Profiles\Members\PageChanges;
use App\Services\Profiles\Members\PeopleOfTheReader;
use App\Services\Profiles\ProfileAddresses;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\SettingsChangedMeanwhileException;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Who looks after which page, and the word of the shop on what they want to change there. */
class ProfileMemberController extends Controller
{
    private const ON_A_PAGE = 20;

    public function __construct(private readonly MemberAccounts $accounts, private readonly MemberApproval $approval, private readonly PeopleOfTheReader $people)
    {
    }

    /** A person of another country is answered like one who is not there. */
    public function callAction($method, $parameters): mixed
    {
        foreach ($parameters as $one) {
            abort_if(($one instanceof ProfileMember || $one instanceof ProfileChangeRequest) && !$this->people->includes(accountId: $one->seller_id), 404);
        }

        return parent::callAction($method, $parameters);
    }

    public function index(MemberDoor $door, ProfileSettings $settings, PageApplications $applications): View
    {
        $isTaking = $settings->get('door.applications');

        return view('admin-views.profiles.members', [
            'waiting' => $this->people->narrow(rows: ProfileChangeRequest::query()->waiting(), column: 'seller_id')->with(['profile.shop', 'profile.translations', 'account'])->orderBy('sent_at')->get(),
            'members' => $this->people->narrow(rows: ProfileMember::query(), column: 'seller_id')->with(['account', 'profile.shop', 'profile.translations'])->latest('id')->paginate(self::ON_A_PAGE),
            'pages' => PublicProfile::query()->with('translations')->whereNull('shop_id')->whereNull('seller_id')->orderBy('name')->get(),
            'applicants' => $isTaking ? $this->people->narrow(rows: Seller::query()->where('status', 'pending'), column: 'id')->with('shop')->latest('id')->limit(100)->get() : collect(),
            'isTaking' => $isTaking,
            'asking' => $applications->areTaken() ? $applications->waiting() : null,
            'isOpen' => $door->isOpen(),
        ]);
    }

    public function invite(ProfileMemberRequest $request): RedirectResponse
    {
        return $this->withTheLink(fn (): string => $this->accounts->invite(
            profile: $this->people->narrow(rows: PublicProfile::query(), column: 'seller_id')->findOrFail($request->validated('profile_id')),
            person: $request->safe(['f_name', 'l_name', 'email']),
            abilities: $request->validated('abilities', []),
            by: auth('admin')->id(),
        ));
    }

    public function takeFromTheApplications(ProfileMemberRequest $request): RedirectResponse
    {
        return $this->done(fn () => $this->accounts->takeFromTheApplications(
            applicant: $this->people->narrow(rows: Seller::query(), column: 'id')->findOrFail($request->validated('seller_id')),
            profile: $this->people->narrow(rows: PublicProfile::query(), column: 'seller_id')->findOrFail($request->validated('profile_id')),
            abilities: $request->validated('abilities', []),
            by: auth('admin')->id(),
        ), translate('this_person_may_sign_in_now'));
    }

    public function accept(int $asking, PageApplications $applications): RedirectResponse
    {
        return $this->withTheLink(fn (): string => $applications->accept(id: $asking, by: auth('admin')->id()));
    }

    public function refuse(int $asking, PageApplications $applications): RedirectResponse
    {
        return $this->done(fn () => $applications->refuse($asking), translate('what_this_person_wrote_is_gone'));
    }

    public function newLink(ProfileMember $member): RedirectResponse
    {
        return $this->withTheLink(fn (): string => $this->accounts->newLink($member));
    }

    public function allow(ProfileMemberRequest $request, ProfileMember $member): RedirectResponse
    {
        return $this->done(fn () => $this->accounts->allow($member, $request->validated('abilities', [])), translate('saved_successfully'));
    }

    public function stop(ProfileMember $member): RedirectResponse
    {
        return $this->done(fn () => $this->accounts->stop($member), translate('this_person_is_out_and_the_page_stays'));
    }

    public function letInAgain(ProfileMember $member): RedirectResponse
    {
        return $this->done(fn () => $this->accounts->letInAgain($member), translate('this_person_may_sign_in_now'));
    }

    public function compare(ProfileChangeRequest $change, PageAsItWouldBe $would, PageChanges $changes): View
    {
        $content = $this->approval->contentOf($change);

        return view('admin-views.profiles.compare', [
            'change' => $change->load(['account', 'profile.type', 'profile.shop', 'profile.translations']),
            'profile' => $change->profile,
            'changes' => $changes->of($change->profile, $content),
            'left' => array_diff(array_keys($change->content), array_keys($content)),
            'seen' => $would->mark($change),
        ]);
    }

    public function approve(Request $request, ProfileChangeRequest $change): RedirectResponse
    {
        $seen = $request->validate(['seen' => ['required', 'string', 'size:64']])['seen'];

        return $this->decided($change, fn () => $this->approval->approve(request: $change, seen: $seen, by: auth('admin')->id()), translate('the_changes_are_on_the_page'));
    }

    public function sendBack(Request $request, ProfileChangeRequest $change): RedirectResponse
    {
        $sent = $request->validate(['seen' => ['required', 'string', 'size:64'], 'reason' => ['required', 'string', 'max:500']], ['reason.required' => translate('say_what_has_to_be_different')]);

        return $this->decided($change, fn () => $this->approval->sendBack(request: $change, seen: $sent['seen'], reason: strip_tags($sent['reason']), by: auth('admin')->id()), translate('sent_back_with_your_words'));
    }

    public function look(ProfileChangeRequest $change, ProfileAddresses $addresses): RedirectResponse
    {
        return redirect()->to(url($addresses->path($change->profile->load('type'))) . '?' . PagesOfTheProfiles::PREVIEW . '=' . PageAsItWouldBe::token($change));
    }

    private function decided(ProfileChangeRequest $change, Closure $act, string $said): RedirectResponse
    {
        try {
            $act();
        } catch (SettingsChangedMeanwhileException) {
            ToastMagic::error(translate('this_page_or_its_changes_are_different_now_so_look_again'));

            return redirect()->route('admin.profiles.members.compare', $change);
        }
        ToastMagic::success($said);

        return redirect()->route('admin.profiles.members.index');
    }

    /** @param Closure(): string $act the word of a link, shown to the administrator once */
    private function withTheLink(Closure $act): RedirectResponse
    {
        try {
            return redirect()->route('admin.profiles.members.index')->with('link_of_the_member', route('member.invited', $act()));
        } catch (ProfileRefusedException $refused) {
            return $this->refused($refused);
        }
    }

    private function done(Closure $act, string $said): RedirectResponse
    {
        try {
            $act();
        } catch (ProfileRefusedException $refused) {
            return $this->refused($refused);
        }
        ToastMagic::success($said);

        return back();
    }

    private function refused(ProfileRefusedException $refused): RedirectResponse
    {
        ToastMagic::error($refused->getMessage());

        return back()->withInput();
    }
}
