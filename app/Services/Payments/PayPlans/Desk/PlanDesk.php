<?php

namespace App\Services\Payments\PayPlans\Desk;

use App\Contracts\Repositories\PayPlanSettingsRepositoryInterface;
use App\Models\PayPlanVersion;
use App\Services\AuditLogger;
use App\Services\Payments\Panel\Data\MarketCard;
use App\Services\Payments\PayPlans\Data\PlanChange;
use App\Services\Payments\PayPlans\Data\PlanDraft;
use App\Services\Payments\PayPlans\Data\PlanRefusal;
use App\Services\Payments\PayPlans\Data\PlanSettings;
use App\Services\Payments\PayPlans\Data\PublishedPlanSettings;
use App\Services\Payments\PayPlans\PlansInForce;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Where the plans of a market are written before they count: one draft of each employee, published whole as a version of its own, and every version kept. */
final readonly class PlanDesk
{
    private const VERSIONS_SHOWN = 20;

    public function __construct(
        private PayPlanSettingsRepositoryInterface $settings,
        private PlansInForce $inForce,
        private PlanDifference $difference,
        private PlanGuard $guard,
        private AuditLogger $audit,
    ) {
    }

    public function isReady(): bool
    {
        return $this->settings->areThere();
    }

    public function draft(MarketCard $market): PlanDraft
    {
        $inForce = $this->inForce->of(market: $market->key);
        $kept = $this->settings->draftOf(adminId: $this->adminId(), market: $market->key);
        if ($kept === null) {
            return new PlanDraft(content: $inForce->content, base: $inForce->content, inForce: $inForce, basedOn: $inForce->number, isBegun: false, changes: []);
        }

        $base = $this->contentOf(market: $market, number: (int) $kept->based_on);
        $content = PlanSettings::fromArray($kept->content);

        return new PlanDraft(
            content: $content,
            base: $base,
            inForce: $inForce,
            basedOn: (int) $kept->based_on,
            isBegun: true,
            changes: $this->difference->between(before: $base, after: $content),
        );
    }

    /** @param callable(PlanSettings): PlanSettings $edit */
    public function write(MarketCard $market, callable $edit): PlanDraft
    {
        $draft = $this->draft(market: $market);
        $this->keep(market: $market, content: $edit($draft->content), base: $draft->base, basedOn: $draft->basedOn);

        return $this->draft(market: $market);
    }

    public function discard(MarketCard $market): void
    {
        $this->settings->forgetDraft(adminId: $this->adminId(), market: $market->key);
    }

    /** @return list<PlanChange> what both sides changed, which stays as it is in force */
    public function bringOver(MarketCard $market): array
    {
        $draft = $this->draft(market: $market);
        $merged = $this->difference->bringOver(base: $draft->base, theirs: $draft->inForce->content, mine: $draft->content);
        $this->keep(market: $market, content: $merged['content'], base: $draft->inForce->content, basedOn: $draft->inForce->number);

        return $merged['conflicts'];
    }

    /** Writes an older version into the draft. It counts when it is published like any other. */
    public function backTo(MarketCard $market, int $number): bool
    {
        $old = $this->settings->version(market: $market->key, number: $number);
        if ($old === null) {
            return false;
        }

        $inForce = $this->inForce->of(market: $market->key);
        $this->keep(market: $market, content: PlanSettings::fromArray($old->content), base: $inForce->content, basedOn: $inForce->number);

        return true;
    }

    /** @return list<PlanRefusal> */
    public function refusalsOf(PlanDraft $draft, MarketCard $market): array
    {
        return $this->guard->newRefusals(before: $draft->inForce->content, after: $draft->content, market: $market);
    }

    /** @throws PlansNotPublished */
    public function publish(MarketCard $market, string $seen, ?string $words): PublishedPlanSettings
    {
        $draft = $this->draft(market: $market);
        match (true) {
            $draft->isOvertaken() => throw new PlansNotPublished(PlansNotPublished::MOVED_ON),
            !$draft->isBegun || !hash_equals($draft->fingerprint(), $seen) => throw new PlansNotPublished(PlansNotPublished::NOT_WHAT_WAS_SEEN),
            $this->refusalsOf(draft: $draft, market: $market) !== [] => throw new PlansNotPublished(PlansNotPublished::REFUSED),
            default => null,
        };

        $published = AuditLogger::whileLinesAreRequired(fn (): PayPlanVersion => DB::transaction(function () use ($market, $draft, $words): PayPlanVersion {
            $version = $this->settings->publish(market: $market->key, after: $draft->inForce->number, content: $draft->content->toArray(), words: $words, adminId: $this->adminId())
                ?? throw new PlansNotPublished(PlansNotPublished::MOVED_ON);
            $this->audit->record(
                action: 'payments.pay_plans_published',
                subject: ['type' => 'pay_plan_version', 'id' => $version->id],
                before: ['version' => $draft->inForce->number] + self::valuesOf(changes: $draft->changes, side: 'from'),
                after: ['version' => $version->number] + self::valuesOf(changes: $draft->changes, side: 'to'),
                context: ['words' => $words],
                country: $market->key,
            );
            $this->discard(market: $market);

            return $version;
        }));

        return new PublishedPlanSettings(number: $published->number, content: PlanSettings::fromArray($published->content));
    }

    /** @return Collection<int, PayPlanVersion> the newest first */
    public function versions(MarketCard $market): Collection
    {
        return $this->settings->versions(market: $market->key, limit: self::VERSIONS_SHOWN);
    }

    /** @return list<PlanChange> what a version changed of the one before it */
    public function changesOf(MarketCard $market, int $number): array
    {
        return $this->difference->between(before: $this->contentOf(market: $market, number: $number - 1), after: $this->contentOf(market: $market, number: $number));
    }

    private function contentOf(MarketCard $market, int $number): PlanSettings
    {
        return PlanSettings::fromArray($number < 1 ? null : $this->settings->version(market: $market->key, number: $number)?->content);
    }

    private function keep(MarketCard $market, PlanSettings $content, PlanSettings $base, int $basedOn): void
    {
        $content->equals(other: $base)
            ? $this->discard(market: $market)
            : $this->settings->keepDraft(adminId: $this->adminId(), market: $market->key, basedOn: $basedOn, content: $content->toArray());
    }

    /**
     * @param list<PlanChange> $changes
     * @return array<string, mixed>
     */
    private static function valuesOf(array $changes, string $side): array
    {
        $values = [];
        foreach ($changes as $change) {
            $values[trim("{$change->gateway}.{$change->field}", '.')] = $change->{$side};
        }

        return $values;
    }

    private function adminId(): int
    {
        return (int) auth('admin')->id();
    }
}
