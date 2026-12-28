<?php

namespace App\Services\Storefront;

use App\Services\Staff\StaffCountryScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Which markets one central promotion runs in: a campaign (I1-15, GCC-17), a banner or a deal (a:234).
 *
 * A central campaign may select one, several or all markets (`docs/gcc/DECISIONS.md`), so a promotion belongs to a SET of markets. The set is
 * kept in the one mapping table, through {@see StorefrontVisibility}, and never in a column of the promotion's own row: a column holds one
 * market, and would be a second owner of a fact the storefront's readers already ask the mapping for.
 *
 * The questions a panel screen asks about markets are answered here once, for the same reason
 * {@see \App\Services\Notification\BroadcastMarkets} answers the broadcast's: which markets an operator may choose, what is stored, which
 * promotions they are shown, and which they may change. A second copy of any of them is a promotion that is listed in Kuwait and edited from
 * Saudi Arabia. A kind of promotion is a subclass that names its entity type and, where its own screen caches or records something, says so.
 *
 * **No market chosen means EVERY market**, which is the platform of today and every row an installation already has. A market chosen means
 * that market and no other -- and for a RESTRICTED employee, nothing chosen means their OWN markets, because "every market" is a reach their
 * scope does not grant and a form value must never be able to widen it. An employee whose rows grant every configured market is not
 * restricted in this sense: a promotion that runs everywhere runs nowhere they do not work.
 */
abstract class PromotionMarkets
{
    /** The field every promotion form posts its markets in. */
    public const FIELD = 'storefront_countries';

    /** @var array<int|string, list<string>>|null by the id of the promotion, only in a copy {@see forTheList()} made */
    private ?array $readAhead = null;

    /** @var array{0: list<string>|null}|null only in such a copy */
    private ?array $scopeRead = null;

    /** The entity type of {@see StorefrontVisibility} this kind of promotion is mapped to its markets by. */
    abstract protected function entityType(): string;

    /** Whether a promotion can name markets at all: storefronts are on and the mapping migration has run. */
    public function applies(): bool
    {
        return StorefrontVisibility::isTracked();
    }

    /**
     * The markets an operator may choose from, narrowed to the employee's own.
     *
     * @return list<string>
     */
    public function choices(): array
    {
        if (!$this->applies()) {
            return [];
        }

        $configured = $this->everyMarket();
        $allowed = $this->scope();

        return $allowed === null ? $configured : array_values(array_intersect($configured, $allowed));
    }

    /** Whether this employee may run a promotion in every market: they are not restricted, or every configured market is one of theirs. */
    public function mayChooseEveryMarket(): bool
    {
        return $this->holdsEveryOneOf($this->everyMarket());
    }

    /**
     * Whether this employee may create a promotion at all.
     *
     * An employee whose scope grants NO market reaches nobody, and no market named means every market -- so without this question such an
     * employee would create the widest promotion on the platform by choosing nothing.
     */
    public function mayCreate(): bool
    {
        return !$this->applies() || $this->mayChooseEveryMarket() || $this->choices() !== [];
    }

    /**
     * The markets of the chosen value this employee may actually run in, in the order the markets are configured.
     *
     * An empty list is returned ONLY for an employee who may reach every market. For a restricted employee the result is always one or more
     * of their own markets, whatever the form carried -- nothing chosen, a market that is not theirs, or a code that is not a market at all.
     *
     * @return list<string>
     */
    public function accepted(mixed $chosen): array
    {
        if (!$this->applies()) {
            return [];
        }

        $choices = $this->choices();
        $asked = array_values(array_filter(array_map(
            static fn (mixed $code): string => is_scalar($code) ? strtoupper(trim((string) $code)) : '',
            is_array($chosen) ? $chosen : ($chosen === null || $chosen === '' ? [] : [$chosen]),
        )));
        $accepted = $asked === [] ? [] : array_values(array_intersect($choices, $asked));

        return $accepted !== [] || $this->mayChooseEveryMarket() ? $accepted : $choices;
    }

    /**
     * The markets a form chose for a promotion that is already stored, or null when it carried no such field and the promotion keeps the ones
     * it has. The chooser posts the field even when nothing in it is chosen, so "every market" is not mistaken for a form without a chooser.
     *
     * @return list<string>|null
     */
    public function chosenIn(Request $request): ?array
    {
        return $this->applies() && $request->has(self::FIELD) ? $this->accepted($request->input(self::FIELD)) : null;
    }

    /**
     * A copy of this service that answers for a list which is only shown: the markets of all its promotions are read at once, and what the copy has read once it does not
     * read again. The service itself keeps nothing and is the one to ask before anything is written.
     *
     * @param iterable<Model> $promotions
     */
    public function forTheList(iterable $promotions): static
    {
        $forTheList = clone $this;
        $forTheList->readAhead = [];
        $forTheList->read(promotions: $promotions);

        return $forTheList;
    }

    /** @param iterable<Model> $promotions */
    protected function read(iterable $promotions): void
    {
        $unread = collect($promotions)->map(static fn (Model $promotion): int|string => $promotion->getKey())->unique()
            ->reject(fn (int|string $id): bool => isset($this->readAhead[$id]))->values()->all();
        $this->readAhead += StorefrontVisibility::storefrontsOfEach(entityType: $this->entityType(), entityIds: $unread);
    }

    protected function isForAList(): bool
    {
        return $this->readAhead !== null;
    }

    /**
     * The markets a stored promotion runs in.
     *
     * @return list<string> empty for every market
     */
    public function of(Model $promotion): array
    {
        return $this->readAhead[$promotion->getKey()] ?? StorefrontVisibility::storefrontsOf(entityType: $this->entityType(), entityId: $promotion->getKey());
    }

    /**
     * Writes the markets a promotion runs in, through the one mapping writer. An empty list removes the mapping, which is what runs a
     * promotion everywhere -- so it is written only for an employee who may reach every market, and {@see accepted()} is what guarantees that.
     *
     * @param list<string> $markets
     */
    public function apply(Model $promotion, array $markets): void
    {
        if (!$this->applies()) {
            return;
        }

        $before = $this->of($promotion);
        StorefrontVisibility::set(entityType: $this->entityType(), entityId: $promotion->getKey(), countries: $markets);
        unset($this->readAhead[$promotion->getKey()]);
        $after = $this->of($promotion);

        if (array_diff($before, $after) !== [] || array_diff($after, $before) !== []) {
            $this->theMarketsChanged(promotion: $promotion, before: $before, after: $after);
        }
    }

    /**
     * Takes a promotion that is being deleted out of the mapping. The mapping is keyed by the row's id, so leaving it behind would hand the
     * next promotion to take that id somebody else's markets.
     */
    public function forget(Model $promotion): void
    {
        StorefrontVisibility::set(entityType: $this->entityType(), entityId: $promotion->getKey(), countries: []);
    }

    /**
     * The promotions this employee is shown: the ones that run in a market of theirs, which includes the ones that name no market because
     * those dress their storefront too. A promotion assigned to another market only is not listed.
     *
     * Filtered in PHP, for a screen whose list is one page of rows. A paginated list asks the same question in SQL, through
     * {@see StorefrontVisibility::offeredInAnyOf()}, which is the mapping's own rule and not a second spelling of it.
     *
     * @template TPromotion of Model
     * @param Collection<int, TPromotion> $promotions
     * @return Collection<int, TPromotion>
     */
    public function listedFor(Collection $promotions): Collection
    {
        $allowed = $this->applies() ? $this->scope() : null;

        if ($allowed === null) {
            return $promotions;
        }

        $markets = $this->isForAList() ? $this : $this->forTheList(promotions: $promotions);

        return $promotions->filter(fn (Model $promotion): bool => $allowed !== [] && $this->shareAMarket(markets: $markets->of($promotion), others: $allowed))->values();
    }

    /**
     * Whether this employee may change this promotion: every market it runs in is one of theirs.
     *
     * A promotion that names NO market runs in every market, so it needs all of them -- it is refused rather than narrowed, because silently
     * confining somebody else's platform-wide promotion to Kuwait is a bigger surprise than being told no. A promotion that names a market
     * outside their scope is refused for the same reason.
     */
    public function mayChange(Model $promotion): bool
    {
        return !$this->applies()
            || $this->holdsEveryOneOf($this->reachOf($promotion));
    }

    /**
     * Whether this employee may write a setting every market shares about its promotions, such as the order a deal shows its products in: it
     * changes all of them at once, as a promotion that names no market does.
     */
    public function mayChangeWhatEveryMarketShares(): bool
    {
        return !$this->applies() || $this->mayChooseEveryMarket();
    }

    /** Whether a promotion runs in every market this employee works with, which is every market there is for an employee who is not restricted. */
    public function runsInAllOfTheirs(Model $promotion): bool
    {
        return array_diff($this->choices(), $this->reachOf($promotion)) === [];
    }

    /** @return list<string> */
    private function reachOf(Model $promotion): array
    {
        return StorefrontVisibility::reachOfWhatIsNamed(entityType: $this->entityType(), named: $this->of($promotion));
    }

    /**
     * Whether two promotions are ever shown in one storefront together. Naming no market is running in all of them, so it shares one with
     * everything.
     *
     * @param list<string> $markets
     * @param list<string> $others
     */
    public function shareAMarket(array $markets, array $others): bool
    {
        return $markets === [] || $others === [] || array_intersect($markets, $others) !== [];
    }

    /** What this kind of promotion has to do when its markets have changed, over and above the mapping itself. */
    protected function theMarketsChanged(Model $promotion, array $before, array $after): void
    {
    }

    /** @param list<string> $markets */
    private function holdsEveryOneOf(array $markets): bool
    {
        $allowed = $this->scope();

        return $allowed === null || array_diff($markets, $allowed) === [];
    }

    /** @return list<string> */
    private function everyMarket(): array
    {
        return StorefrontResolver::fromConfig()->configuredCountries();
    }

    /** @return list<string>|null null when the employee is not restricted */
    private function scope(): ?array
    {
        if ($this->scopeRead !== null) {
            return $this->scopeRead[0];
        }

        $scope = app(StaffCountryScope::class)->countriesOf(admin: auth('admin')->user());
        $this->scopeRead = $this->isForAList() ? [$scope] : null;

        return $scope;
    }
}
