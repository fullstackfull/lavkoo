<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Profiles\ProfileGoodsRequest;
use App\Http\Requests\Member\OwnLinkRequest;
use App\Http\Requests\Member\OwnNetworksRequest;
use App\Http\Requests\Member\OwnPageRequest;
use App\Http\Requests\Vendor\VendorPasswordRequest;
use App\Models\Profile\ProfileChangeRequest;
use App\Services\Profiles\Commission\CommissionFigures;
use App\Services\Profiles\Commission\CommissionStage;
use App\Services\Profiles\Credit\CreditFigures;
use App\Services\Profiles\Credit\ProfileLinks;
use App\Services\Profiles\Members\MemberAccounts;
use App\Services\Profiles\Members\MemberDoor;
use App\Services\Profiles\Members\MemberDraft;
use App\Services\Profiles\Members\MemberPrincipal;
use App\Services\Profiles\Members\OwnAdvice;
use App\Services\Profiles\Members\PageAsItWouldBe;
use App\Services\Profiles\ProfileCard;
use App\Services\Profiles\ProfileForm;
use App\Services\Profiles\ProfileGoods;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfileSettings;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Modules\AI\app\Services\CreatorAdvice\CreatorAdvice;
use Modules\AI\app\Services\CreatorAdvice\Finding;

/** What a member does with the own page. Every act is on the page of whoever is signed in, and none of them reaches customers before the shop approves it. */
class OwnPageController extends Controller
{
    public function __construct(private readonly MemberDraft $draft, private readonly PageAsItWouldBe $would)
    {
    }

    public function page(Request $request): View
    {
        return $this->show($request, 'page');
    }

    public function savePage(OwnPageRequest $request): RedirectResponse
    {
        return $this->kept(fn () => $this->draft->writePage(MemberPrincipal::of($request), $request->validated()));
    }

    public function saveNetworks(OwnNetworksRequest $request): RedirectResponse
    {
        try {
            $isShown = $this->draft->writeNetworks(MemberPrincipal::of($request), $request->validated('networks'));
        } catch (ProfileRefusedException $refused) {
            ToastMagic::error($refused->getMessage());

            return back()->withInput();
        }

        return $this->done($isShown ? translate('your_accounts_are_on_your_page') : translate('kept_and_nobody_sees_it_before_you_send_it'));
    }

    public function look(Request $request, ProfileSettings $settings): View
    {
        $member = MemberPrincipal::of($request);

        return $this->show($request, 'look', [
            'keys' => $this->draft->keysOfTheLook(),
            'values' => $this->draft->contentOf($member)['look'] ?? $this->would->lookOf($member->profile),
            'above' => static fn (string $key): array => $settings->explain(key: $key, typeId: $member->profile->type_id),
            'allowed' => $settings->get('limits.cards'),
        ]);
    }

    public function saveLook(Request $request): RedirectResponse
    {
        $sent = $request->validate(['settings' => ['required', 'array']]);

        return $this->kept(fn () => $this->draft->writeLook(MemberPrincipal::of($request), $sent['settings']));
    }

    public function goods(Request $request, ProfileLinks $links, ProfileGoods $goods): View
    {
        $member = MemberPrincipal::of($request);

        return $this->show($request, 'goods', ['lists' => $this->would->listsOf($member->profile, $this->draft->contentOf($member)), 'shared' => $links->allToShare($member->profile), 'begun' => $goods->toBeginWith(requestString('add'))]);
    }

    public function findGoods(ProfileGoods $goods): JsonResponse
    {
        return response()->json(['goods' => $goods->toPickFrom(words: requestString('q'), category: (int) requestString('category'), brand: (int) requestString('brand'))]);
    }

    public function saveList(ProfileGoodsRequest $request, ?string $list = null): RedirectResponse
    {
        return $this->kept(fn () => $this->draft->writeList(MemberPrincipal::of($request), $request->validated(), $list === null ? null : (int) $list));
    }

    public function removeList(Request $request, string $list): RedirectResponse
    {
        return $this->kept(fn () => $this->draft->removeList(MemberPrincipal::of($request), (int) $list));
    }

    /** What this person shares and what came of it. It waits for no approval, because no page changes by it. */
    public function links(Request $request, ProfileLinks $links, CreditFigures $figures): View
    {
        abort_unless($links->areSeen(), 404);
        $profile = MemberPrincipal::of($request)->profile;
        $days = CreditFigures::period(requestString('days'));

        return $this->show($request, 'links', [
            'days' => $days,
            'figures' => $figures->shownTo($profile, $days),
            'links' => $profile->links()->get(),
            'coupons' => $profile->coupons()->with('coupon')->get(),
            'choices' => $links->areMadeByThem() ? $links->choicesOf($profile) : [],
        ]);
    }

    /** What the own figures suggest. Nothing of another person stands on it, and each suggestion opens a page of this room. */
    public function advice(Request $request, CreatorAdvice $advice, OwnAdvice $own): View
    {
        abort_unless($advice->isSeen(), 404);
        $member = MemberPrincipal::of($request);

        return $this->show($request, 'advice', [
            'findings' => $own->of($member),
            'leads' => static fn (Finding $one): ?string => match ($one->to) {
                Finding::TO_PAGE => route('member.page'),
                Finding::TO_GOODS => route('member.goods', $one->asked()) . ($one->products === [] ? '' : '#list-new'),
                Finding::TO_LINKS => route('member.links'),
                default => null,
            },
        ]);
    }

    /** The address of one of the own pages, at the moment it is sent to somebody. */
    public function share(OwnLinkRequest $request, ProfileLinks $links): JsonResponse
    {
        try {
            return response()->json(['address' => $links->send(MemberPrincipal::of($request)->profile, $request->validated('opens'))]);
        } catch (ProfileRefusedException $refused) {
            return response()->json(['message' => $refused->getMessage()], 422);
        }
    }

    /** What this person earns: expected, approved and paid, each apart. No customer and no number of an order stands on it. */
    public function earnings(Request $request, CommissionStage $stage, CommissionFigures $figures): View
    {
        abort_unless($stage->isSeen(), 404);
        $profile = MemberPrincipal::of($request)->profile;

        return $this->show($request, 'earnings', [
            'isTrial' => $figures->speaksOfATrial(),
            'sums' => CommissionFigures::byCurrency($figures->each($profile->id)),
            'lines' => $figures->linesOf($profile->id),
            'statements' => $figures->paymentsTo($profile->id),
        ]);
    }

    public function makeLink(Request $request, ProfileLinks $links): RedirectResponse
    {
        abort_unless($links->areMadeByThem(), 404);
        $sent = $request->validate(['opens' => ['required', 'string', 'max:40']]);

        return $this->kept(fn () => $links->make(MemberPrincipal::of($request)->profile, $sent['opens']), translate('the_link_is_ready'));
    }

    /** The page as customers would see it with these changes, for an hour and for whoever has the link. */
    public function lookAt(Request $request): RedirectResponse
    {
        $address = $this->draft->addressToLookAt(MemberPrincipal::of($request));
        if ($address === null) {
            ToastMagic::error(translate('there_is_nothing_to_send_yet'));

            return redirect()->route('member.page');
        }

        return redirect()->to($address);
    }

    public function send(Request $request): RedirectResponse
    {
        return $this->kept(fn () => $this->draft->send(MemberPrincipal::of($request)), translate('your_changes_are_with_the_shop'));
    }

    public function takeBack(Request $request): RedirectResponse
    {
        return $this->kept(fn () => $this->draft->takeBack(MemberPrincipal::of($request)), translate('you_have_your_changes_back'));
    }

    public function throwAway(Request $request): RedirectResponse
    {
        return $this->kept(fn () => $this->draft->throwAway(MemberPrincipal::of($request)), translate('your_page_stays_as_it_is'));
    }

    public function password(Request $request): View
    {
        return $this->show($request, 'password');
    }

    public function changePassword(VendorPasswordRequest $request, MemberAccounts $accounts): RedirectResponse
    {
        $account = $request->user('member');
        if (!is_string($request->input('current_password')) || !Hash::check($request->input('current_password'), $account->password)) {
            return back()->withErrors(['current_password' => translate('this_is_not_your_password_now')]);
        }
        $accounts->choosePassword($account, $request->validated('password'));

        return $this->done(translate('your_new_password_is_kept'));
    }

    public function signOut(MemberDoor $door): RedirectResponse
    {
        $door->signOut();

        return redirect()->route('member.login');
    }

    /** @param array<string, mixed> $data */
    private function show(Request $request, string $view, array $data = []): View
    {
        $member = MemberPrincipal::of($request);
        $page = $this->would->of($member->profile, $content = $this->draft->contentOf($member));
        $last = $this->draft->lastOf($member);

        return view('web-views.member.' . $view, $data + [
            'member' => $member,
            'profile' => $page,
            'card' => app(ProfileCard::class)->of(profile: $page),
            'last' => $last,
            'isLocked' => !in_array($view, ['password', 'links', 'earnings', 'advice'], true) && $last?->state === ProfileChangeRequest::WAITING,
            'at' => $view,
            'parts' => array_values(array_intersect(MemberPrincipal::ABILITIES, array_keys($content))),
            'languages' => ProfileForm::languages(),
        ]);
    }

    private function kept(Closure $act, ?string $said = null): RedirectResponse
    {
        try {
            $act();
        } catch (ProfileRefusedException $refused) {
            ToastMagic::error($refused->getMessage());

            return back()->withInput();
        }

        return $this->done($said ?? translate('kept_and_nobody_sees_it_before_you_send_it'));
    }

    private function done(string $said): RedirectResponse
    {
        ToastMagic::success($said);

        return back();
    }
}
