<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Http\Requests\Admin\Profiles\CommissionRuleRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileCommissionRule;
use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\Commission\CommissionRules;
use App\Services\Profiles\Commission\CommissionStage;
use App\Services\Profiles\Commission\CommissionWords;
use App\Services\Profiles\Commission\SecondPerson;
use App\Services\Profiles\ProfileNames;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** Who earns what. An agreement is never changed; another version of it takes its place when a second person approves it. */
class CommissionRuleController extends CommissionPages
{
    public function __construct(private readonly CommissionRules $rules, private readonly SecondPerson $second)
    {
    }

    public function index(CommissionWords $words, ProfileNames $names): View
    {
        $versions = ProfileCommissionRule::query()->orderByDesc('version')->get()->groupBy('root_id');
        $inForce = $this->rules->inForceAt(now())->keyBy('root_id');
        $all = $versions->flatten(1);
        $change = $all->firstWhere('id', (int) requestString('change'));

        return view('admin-views.creator-commissions.rules', [
            'versions' => $versions->sortBy(static fn ($of, int $root): array => [$of->first()->isWaiting() ? 0 : ($inForce->has($root) ? 1 : 2), -$root]),
            'inForce' => $inForce,
            'whatFor' => $words->whatFor($versions->map->first()->values()),
            'people' => CommissionWords::people($all->pluck('profile_id')),
            'asked' => $this->second->waiting(CommissionRules::WORKFLOW),
            'me' => $this->me(),
            'somebodyElse' => $this->second->isThere(auth('admin')->user()),
            'change' => $change === null ? null : ($inForce->get($change->root_id) ?? $change),
            'everybody' => CommissionWords::people(PublicProfile::query()->pluck('id')),
            'types' => ProfileType::query()->where('is_active', true)->get()->mapWithKeys(static fn (ProfileType $type): array => [$type->id => $names->of($type, 'many')])->all(),
            'lists' => ProfileCollection::query()->with('translations')->get()->groupBy('profile_id'),
            'brands' => Brand::query()->orderBy('name')->pluck('name', 'id')->all(),
            'categories' => Category::query()->orderBy('position')->orderBy('name')->pluck('name', 'id')->all(),
            'currencies' => Currency::query()->where('status', 1)->orderBy('code')->pluck('code')->all(),
            'isTrial' => !app(CommissionStage::class)->isReal(),
            'countries' => StorefrontResolver::fromConfig()->isEnabled() ? StorefrontCountry::served() : [],
        ]);
    }

    public function propose(CommissionRuleRequest $request): RedirectResponse
    {
        return $this->done(fn () => $this->rules->propose($request->asAnAgreement(), $this->me()), translate('it_waits_for_a_second_person_and_nobody_earns_by_it_yet'));
    }

    public function change(CommissionRuleRequest $request, ProfileCommissionRule $rule): RedirectResponse
    {
        $answer = $this->done(fn () => $this->rules->propose($request->asAnAgreement(), $this->me(), insteadOf: $rule), translate('the_change_waits_for_a_second_person_and_the_old_agreement_holds_until_then'));

        return session()->hasOldInput() ? $answer : redirect()->route('admin.creator-commissions.rules.index');
    }
}
