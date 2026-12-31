<?php

namespace App\Services\Profiles\Commission;

use App\Models\Profile\ProfileCommissionLine;
use App\Models\Profile\ProfileCommissionRule;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfileSettings;
use App\Services\Storefront\StorefrontCountry;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The agreements: which one holds for a line of an order at a moment, and how a new one is written. Where none holds nobody earns anything. */
class CommissionRules
{
    /** What the second person is asked under. */
    public const WORKFLOW = 'creator_rule';

    public function __construct(private readonly ProfileSettings $settings, private readonly SecondPerson $second)
    {
    }

    public function anyHoldsNow(): bool
    {
        return $this->inForceAt(now())->isNotEmpty();
    }

    /**
     * Every agreement that held at a moment: approved by then, the newest version of itself by then, and inside its own days.
     *
     * @return Collection<int, ProfileCommissionRule>
     */
    public function inForceAt(CarbonInterface $moment): Collection
    {
        return ProfileCommissionRule::query()->where('approved_at', '<=', $moment)->get()
            ->groupBy('root_id')->map(static fn (Collection $versions): ProfileCommissionRule => $versions->sortBy('version')->last())
            ->filter(static fn (ProfileCommissionRule $rule): bool => ($rule->starts_at === null || $rule->starts_at->lte($moment)) && ($rule->ends_at === null || $rule->ends_at->gt($moment)))
            ->values();
    }

    /**
     * The one agreement for a line: what is agreed with this person before what holds for all, then the narrowest, then the one approved last.
     *
     * @param Collection<int, ProfileCommissionRule> $inForce {@see inForceAt()}
     * @param object{product_id: int, brand_id: int, categories: list<int>} $line
     * @param list<int> $lists the lists of this person that hold the product
     * @param string|null $storefront the shop the line was sold in; an agreement names the country it stands in
     */
    public function of(Collection $inForce, PublicProfile $profile, object $line, array $lists, ?string $storefront): ?ProfileCommissionRule
    {
        $country = $storefront === null ? null : StorefrontCountry::of($storefront);

        return $inForce
            ->filter(static fn (ProfileCommissionRule $rule): bool => in_array($rule->profile_id, [null, $profile->id], true) && in_array($rule->storefront_country, ['', $country], true) && match ($rule->scope) {
                'product' => $rule->scope_id === $line->product_id,
                'list' => in_array($rule->scope_id, $lists, true),
                'brand' => $line->brand_id > 0 && $rule->scope_id === $line->brand_id,
                'category' => in_array($rule->scope_id, $line->categories, true),
                'type' => $rule->scope_id === $profile->type_id,
                'profile' => $rule->profile_id === $profile->id,
                default => true,
            })
            ->sort(static fn (ProfileCommissionRule $one, ProfileCommissionRule $other): int => self::rank($one, $line) <=> self::rank($other, $line))
            ->first();
    }

    /** @return array<int, int|string> the smallest wins */
    private static function rank(ProfileCommissionRule $rule, object $line): array
    {
        return [
            $rule->profile_id === null ? 1 : 0, array_search($rule->scope, ProfileCommissionRule::SCOPES, true),
            $rule->scope === 'category' ? array_search($rule->scope_id, $line->categories, true) : 0,
            -$rule->approved_at->getTimestamp(), -$rule->id,
        ];
    }

    /** @return array<int, list<int>> product => the lists of this person it is in */
    public function listsWith(PublicProfile $profile, array $productIds): array
    {
        return DB::table('profile_collection_products as inside')->join('profile_collections as list', 'list.id', '=', 'inside.collection_id')
            ->where('list.profile_id', $profile->id)->whereIn('inside.product_id', $productIds)->get(['inside.product_id', 'list.id'])
            ->groupBy('product_id')->map(static fn (Collection $of): array => $of->pluck('id')->map(intval(...))->all())->all();
    }

    /**
     * The agreement as a line keeps it.
     *
     * @return array<string, mixed>
     */
    public function termsOf(ProfileCommissionRule $rule, PublicProfile $profile, CarbonInterface $moment, string $currency, bool $isTrial): array
    {
        return [
            'kind' => $rule->kind, 'percent' => $rule->kind === ProfileCommissionRule::STEPS ? $this->stepReached($rule, $profile, $moment, $currency, $isTrial) : $rule->percent,
            'fixed' => $rule->fixed_amount, 'min' => $rule->min_amount, 'max' => $rule->max_amount, 'base' => $rule->base, 'currency' => $rule->namesAnAmount() ? $rule->currency : null,
            'less_invitation' => $this->settings->get('commission.less_invitation'),
        ];
    }

    /** The step this person had reached with what was approved in the month of the order. An order of before keeps the step it was written with. */
    private function stepReached(ProfileCommissionRule $rule, PublicProfile $profile, CarbonInterface $moment, string $currency, bool $isTrial): float
    {
        // Nobody approves a trial, so what is ready stands for it there.
        $sold = (float) ProfileCommissionLine::query()->where(['profile_id' => $profile->id, 'currency' => $currency, 'is_trial' => $isTrial])
            ->when($isTrial, static fn ($lines) => $lines->where('status', ProfileCommissionLine::READY))
            ->whereBetween($isTrial ? 'available_at' : 'approved_at', [$moment->copy()->startOfMonth(), $moment])
            ->selectRaw('sum((base_amount - base_reversed) * share_percent / 100) as sold')->value('sold');

        return (float) collect($rule->steps)->sortBy('from')->last(static fn (array $step): bool => $sold >= $step['from'], ['percent' => 0])['percent'];
    }

    /**
     * Writes an agreement, or a new version of one, and asks a second person for it. Until they agree nothing changes.
     *
     * @param array<string, mixed> $values
     *
     * @throws ProfileRefusedException
     */
    public function propose(array $values, int $by, ?ProfileCommissionRule $insteadOf = null): ProfileCommissionRule
    {
        return DB::transaction(function () use ($values, $by, $insteadOf): ProfileCommissionRule {
            if ($insteadOf !== null) {
                ProfileCommissionRule::query()->where('root_id', $insteadOf->root_id)->lockForUpdate()->get()->contains(static fn (ProfileCommissionRule $rule): bool => $rule->isWaiting())
                    && throw new ProfileRefusedException(translate('a_change_of_this_agreement_already_waits_for_a_second_person'));
                $values = ['scope' => $insteadOf->scope, 'scope_id' => $insteadOf->scope_id, 'profile_id' => $insteadOf->profile_id, 'root_id' => $insteadOf->root_id] + $values;
            }
            $rule = ProfileCommissionRule::query()->create($values + [
                'version' => $insteadOf === null ? 1 : ProfileCommissionRule::query()->where('root_id', $insteadOf->root_id)->max('version') + 1,
                'created_by' => $by,
            ]);
            $rule->root_id > 0 || $rule->update(['root_id' => $rule->id]);
            $this->second->ask(workflow: self::WORKFLOW, subject: $rule, by: $by, note: $rule->note);

            return $rule;
        });
    }

    public function decided(int $ruleId, bool $agreed, ?int $by): void
    {
        $rule = ProfileCommissionRule::query()->lockForUpdate()->find($ruleId);
        $rule?->isWaiting() && $rule->update($agreed ? ['approved_at' => now(), 'approved_by' => $by] : ['refused_at' => now()]);
    }
}
