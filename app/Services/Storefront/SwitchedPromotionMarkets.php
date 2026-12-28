<?php

namespace App\Services\Storefront;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The markets of a promotion that one column of its row switches on and off (a:234): a banner by `published`, a deal by `status`.
 *
 * A storefront shows ONE live promotion of some kinds -- a flash deal, a featured deal, the welcome popup -- so one that goes live switches
 * off the live ones of its kind. Those are the ones that are ever shown BESIDE it: a Kuwaiti deal going live does not end the Saudi one, and
 * while no promotion can name a market every one of them shares every storefront, so all of them go off as they always did.
 *
 * One that also runs in a market this employee does not work with is not theirs to switch off, and going live beside it would leave which of
 * the two a storefront shows to the order of their rows. That is refused, before anything is written.
 */
abstract class SwitchedPromotionMarkets extends PromotionMarkets
{
    /** @var array<string, Collection<int, covariant Model>> by kind, only in a copy {@see forTheList()} made */
    private array $liveOnesRead = [];

    /** The column that says whether a promotion of this kind is live. */
    abstract protected function switchColumn(): string;

    /**
     * The live promotions of this one's kind, where a storefront shows one of the kind at a time; none for a kind it shows side by side.
     *
     * @return Collection<int, covariant Model>
     */
    abstract protected function liveOnesOfTheKindOf(Model $promotion): Collection;

    /** What two promotions have in common that a storefront shows one of at a time. */
    abstract protected function kindOf(Model $promotion): string;

    /** Writes the switch through the repository of the kind, so that what the row's own events do -- the caches, the audit trail -- is done. */
    abstract protected function write(Model $promotion, bool $isLive): void;

    /**
     * Switches a promotion on or off. Going live switches off the ones it stands in for; going off touches no other.
     *
     * @return bool false, with nothing written, when one that would go off is not this employee's to change
     */
    public function switchTo(Model $promotion, bool $isLive): bool
    {
        $standingDown = $isLive ? $this->standingDownFor(promotion: $promotion, markets: $this->of($promotion)) : collect();

        if ($standingDown === null) {
            return false;
        }

        $this->switchOff(promotions: $standingDown);
        $this->write(promotion: $promotion, isLive: $isLive);

        return true;
    }

    /**
     * The live ones that would go off if this one went live now, so that a list can name them before anything is switched. Empty as well when
     * going live would be refused.
     *
     * @return Collection<int, covariant Model>
     */
    public function wouldGoOffFor(Model $promotion): Collection
    {
        return $this->standingDownFor(promotion: $promotion, markets: $this->of($promotion)) ?? collect();
    }

    /**
     * Whether a stored promotion may run in these markets. One that is not live may run anywhere the form was allowed to say.
     *
     * @param list<string> $markets empty for every market
     */
    public function mayRunIn(Model $promotion, array $markets): bool
    {
        return !$this->isLive($promotion) || $this->standingDownFor(promotion: $promotion, markets: $markets) !== null;
    }

    /**
     * Runs a stored promotion in these markets; the live ones it is shown beside there go off when it is live. Ask {@see mayRunIn()} first,
     * before anything of the promotion is written.
     *
     * @param list<string> $markets empty for every market
     */
    public function runIn(Model $promotion, array $markets): void
    {
        if ($this->isLive($promotion)) {
            $this->switchOff(promotions: $this->standingDownFor(promotion: $promotion, markets: $markets) ?? collect());
        }

        $this->apply($promotion, $markets);
    }

    private function isLive(Model $promotion): bool
    {
        return (int) $promotion->getAttribute($this->switchColumn()) === 1;
    }

    /** @param Collection<int, covariant Model> $promotions */
    private function switchOff(Collection $promotions): void
    {
        $promotions->each(fn (Model $promotion) => $this->write(promotion: $promotion, isLive: false));
    }

    /**
     * The live ones that go off when this one is live in these markets, or null when one of them is not this employee's to change.
     *
     * @param list<string> $markets
     * @return Collection<int, covariant Model>|null
     */
    private function standingDownFor(Model $promotion, array $markets): ?Collection
    {
        $standingDown = $this->liveOnesBeside($promotion)
            ->reject(static fn (Model $other): bool => $other->is($promotion))
            ->filter(fn (Model $other): bool => $this->shareAMarket(markets: $this->of($other), others: $markets));

        return $standingDown->every(fn (Model $other): bool => $this->mayChange($other)) ? $standingDown : null;
    }

    /** @return Collection<int, covariant Model> */
    private function liveOnesBeside(Model $promotion): Collection
    {
        if (!$this->isForAList()) {
            return $this->liveOnesOfTheKindOf($promotion);
        }

        $kind = $this->kindOf($promotion);
        if (!isset($this->liveOnesRead[$kind])) {
            $this->liveOnesRead[$kind] = $this->liveOnesOfTheKindOf($promotion);
            $this->read(promotions: $this->liveOnesRead[$kind]);
        }

        return $this->liveOnesRead[$kind];
    }
}
