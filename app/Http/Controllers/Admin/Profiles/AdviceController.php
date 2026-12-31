<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Http\Controllers\Controller;
use App\Models\Profile\PublicProfile;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Profiles\Credit\ProfileLinks;
use App\Services\Profiles\ProfileCard;
use App\Services\Staff\StaffCountryScope;
use App\Utils\Helpers;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Modules\AI\app\Exceptions\ApiException;
use Modules\AI\app\Services\CreatorAdvice\AdviceInAFewWords;
use Modules\AI\app\Services\CreatorAdvice\CreatorAdvice;
use Modules\AI\app\Services\CreatorAdvice\Finding;
use Throwable;

/** What the figures of one person suggest, for the administration. It writes nothing: each suggestion opens the form in which somebody may do it. */
class AdviceController extends Controller
{
    private const TO_CHOOSE_FROM = 200;

    public function __construct(private readonly CreatorAdvice $advice, private readonly AdviceInAFewWords $words, private readonly StaffCountryScope $countries)
    {
    }

    public function callAction($method, $parameters): mixed
    {
        // It is counted from the orders of every country at once.
        abort_if($this->countries->enabled() && $this->countries->countriesOf(auth('admin')->user()) !== null, 403);
        abort_unless($this->advice->isOn(), 404);

        return parent::callAction($method, $parameters);
    }

    public function index(ProfileCard $cards, ProfileLinks $links): View
    {
        $people = PublicProfile::query()->with(['type', 'shop', 'translations'])->where('status', PublicProfile::ACTIVE)
            ->orderByDesc(static fn (Builder $brought) => $brought->selectRaw('count(*)')->from('profile_order_credits')->whereColumn('profile_order_credits.profile_id', 'public_profiles.id')->where('profile_order_credits.created_at', '>=', now()->subDays(CreatorAdvice::DAYS)))
            ->orderBy('sort')->orderBy('id')->limit(self::TO_CHOOSE_FROM)->get();
        $profile = $people->firstWhere('id', (int) requestString('person')) ?? PublicProfile::query()->with(['type', 'shop', 'translations'])->find((int) requestString('person')) ?? $people->first();

        return view('admin-views.creator-advice.index', [
            'people' => $people->mapWithKeys(static fn (PublicProfile $one): array => [$one->id => $one->displayName() ?: $one->slug])->all(),
            'profile' => $profile,
            'card' => $profile === null ? null : $cards->of(profile: $profile),
            'findings' => $profile === null ? [] : $this->advice->of($profile),
            'canBeWorded' => $this->words->canBeAskedFor(),
            'leads' => $profile === null ? null : fn (Finding $one): ?string => $this->leadsTo($one, $profile, $links->areOn()),
        ]);
    }

    /** The findings in a few sentences, asked for by a person each time. Where it fails the findings stand as they are. */
    public function words(PublicProfile $profile): RedirectResponse
    {
        abort_unless($this->words->canBeAskedFor(), 404);
        $findings = $this->advice->of($profile);
        if ($findings !== []) {
            try {
                session()->flash('advice_in_words', ['profile' => $profile->id, 'text' => $this->words->of($findings, LanguageOfAFolder::of(str_replace('_', '-', app()->getLocale())))]);
            } catch (ApiException $refusal) {
                ToastMagic::error($refusal->getMessage());
            } catch (Throwable $failure) {
                report($failure);
                ToastMagic::error(translate('something_went_wrong'));
            }
        }

        return redirect()->route('admin.creator-advice.index', ['person' => $profile->id]);
    }

    /** The form a suggestion is accepted in, for whoever may open it. */
    private function leadsTo(Finding $one, PublicProfile $profile, bool $areLinksOn): ?string
    {
        if (!Helpers::module_permission_check('marketing')) {
            return null;
        }

        return match ($one->to) {
            Finding::TO_PAGE => route('admin.profiles.edit', $profile),
            Finding::TO_GOODS => route('admin.profiles.edit', ['profile' => $profile] + $one->asked()) . ($one->products === [] ? '#lists' : '#list-new'),
            Finding::TO_LINKS => $areLinksOn ? route('admin.profiles.links.show', $profile) : null,
            Finding::TO_COUPON => route('admin.coupon.update', $one->id),
            default => null,
        };
    }
}
