<?php

namespace App\Services\Fulfillment\Decision;

use App\Enums\Fulfillment\HowItIsBooked;
use App\Enums\Fulfillment\HowTheOwnerRanks;
use App\Enums\Fulfillment\ParcelJob;
use App\Enums\Fulfillment\RuleFact;
use App\Enums\Fulfillment\RuleKind;
use App\Enums\Fulfillment\WhereABookingStands;
use App\Enums\Fulfillment\WhoShipsOutcome;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Decision\Contracts\DecidesWhoShips;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\Candidate;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Decision\Data\WhoShips;
use App\Services\Fulfillment\Decision\Rules\BanOnAParcel;
use App\Services\Fulfillment\Decision\Rules\CompanyOfARule;
use App\Services\Fulfillment\Decision\Rules\ConditionsOfARule;
use App\Services\Fulfillment\Decision\Rules\OwnersRule;
use App\Services\Fulfillment\Decision\Rules\OwnersRules;
use App\Services\Fulfillment\Decision\Rules\VersionOfTheRules;

/**
 * Who ships a parcel by the rules the owner saved.
 *
 * What is not allowed is put aside first: accounts that may not, roads that are shut, bans. Only then is the owner's order followed, the smallest priority
 * first and within a rule the places given there. A rule that may speak of the parcel and cannot be told is not skipped, for the one after it was written for
 * the rest.
 */
final readonly class WhoShipsByTheOwnersRules implements DecidesWhoShips
{
    public function __construct(private OwnersRules $rules, private StandingOfAccounts $standing, private WhoMayCarry $who)
    {
    }

    public function decide(ParcelAsked $parcel): WhoShips
    {
        return OwnersRules::areOn() ? $this->decideBy($this->rules->current(), $parcel) : WhoShips::asBefore();
    }

    /** By these very rules, saved or not, and whether or not the switch is on: for trying them out. */
    public function decideBy(?VersionOfTheRules $version, ParcelAsked $parcel): WhoShips
    {
        if ($parcel->booking !== WhereABookingStands::NotBooked) {
            return new WhoShips(
                outcome: WhoShipsOutcome::AlreadyBooked, version: $version?->number,
                reasons: $parcel->booking === WhereABookingStands::Unknown ? [new Reason(key: 'it_is_not_known_whether_this_parcel_was_booked', repairKey: 'look_the_booking_up_first')] : [],
            );
        }

        [$speaking, $unsure, $bans] = self::whatSpeaksOf($version, $parcel);

        return match (true) {
            $parcel->suppliedByHolder && $parcel->job === ParcelJob::Deliver => $this->ofTheSupplier($parcel, $bans, $version?->number),
            $parcel->choice !== null => $this->ofThePerson($parcel, $bans, $version?->number),
            default => $this->ofTheRules($parcel, $speaking, $unsure, $bans, $version?->number),
        };
    }

    /**
     * Whether the owner forbids one company this parcel, for a parcel that goes the way it always went and is about to go with that company.
     *
     * @return list<Reason>
     */
    public function whyForbidden(AccountOfACompany $account, ParcelAsked $parcel): array
    {
        $bans = OwnersRules::areOn() ? self::whatSpeaksOf($this->rules->current(), $parcel)[2] : [];

        return array_values(array_map(
            static fn (BanOnAParcel $ban): Reason => $ban->reason(),
            array_filter($bans, static fn (BanOnAParcel $ban): bool => $ban->isOn($account) && !$ban->isPassedBy($parcel->choice)),
        ));
    }

    /** @return array{0: list<OwnersRule>, 1: list<array{0: OwnersRule, 1: list<RuleFact>}>, 2: list<BanOnAParcel>} the rules that speak of it, those nobody can tell of, and the bans */
    private static function whatSpeaksOf(?VersionOfTheRules $version, ParcelAsked $parcel): array
    {
        $bans = [];
        $speaking = [];
        $unsure = [];
        foreach ($version?->rules ?? [] as $rule) {
            [$answer, $missing] = $rule->isOn ? ConditionsOfARule::speaksOf($rule, $parcel) : [false, []];
            if ($answer === false) {
                continue;
            }
            if ($rule->kind === RuleKind::Ban) {
                $bans[] = new BanOnAParcel($rule, $missing);
            } elseif ($answer === true) {
                $speaking[] = $rule;
            } else {
                $unsure[] = [$rule, $missing];
            }
        }

        return [$speaking, $unsure, $bans];
    }

    /** @param list<BanOnAParcel> $bans */
    private function ofTheSupplier(ParcelAsked $parcel, array $bans, ?int $version): WhoShips
    {
        $holder = $parcel->heldBy;
        if ($holder === null) {
            return self::nobody([new Reason(key: 'it_is_not_known_who_supplies_these_goods', repairKey: 'write_down_where_the_goods_lie')], [], $version);
        }
        $sends = new CompanyOfARule(account: $parcel->choice?->account ?? $holder, service: $parcel->choice?->service, booking: HowItIsBooked::ByItself);
        $standing = $this->standing->ofMany([$sends->account, $holder]);
        $candidate = $this->who->look($sends, $parcel, $standing, $bans, rule: null);

        // A supplier that stood before is asked by what stood before, except for what the owner has said here since.
        $supplier = $standing[$holder->key()];
        $road = $supplier->road($parcel->from, $parcel->to->country, $sends->service);
        $isAsBefore = $supplier->stoodBefore && $road->isAsBefore && $sends->account->is($holder) && array_filter($bans, static fn (BanOnAParcel $ban): bool => $ban->isOn($holder)) === []
            && $supplier->whyNotInRole($candidate->role, $sends->service) === [];

        return $isAsBefore ? WhoShips::asBefore($version) : self::theOne($candidate, $version);
    }

    /** @param list<BanOnAParcel> $bans */
    private function ofThePerson(ParcelAsked $parcel, array $bans, ?int $version): WhoShips
    {
        $choice = $parcel->choice;
        // Goods in a company's store that go out with somebody else are prepared there, if its documents and the account allow it.
        $preparedBy = $parcel->job === ParcelJob::Deliver && $parcel->heldBy !== null && !$choice->account->is($parcel->heldBy) ? $parcel->heldBy : null;
        $standing = $this->standing->ofMany(array_values(array_filter([$choice->account, $preparedBy])));
        $preparing = $preparedBy === null ? null : self::serviceThatHandsOver($standing[$preparedBy->key()]);
        $one = new CompanyOfARule(account: $choice->account, service: $choice->service, booking: HowItIsBooked::ByItself, preparedBy: $preparedBy, preparedByService: $preparing);

        return self::theOne($this->who->look($one, $parcel, $standing, $bans, rule: null), $version);
    }

    /**
     * @param list<OwnersRule> $speaking
     * @param list<array{0: OwnersRule, 1: list<RuleFact>}> $unsure
     * @param list<BanOnAParcel> $bans
     */
    private function ofTheRules(ParcelAsked $parcel, array $speaking, array $unsure, array $bans, ?int $version): WhoShips
    {
        if ($speaking === [] && $unsure === [] && $parcel->job !== ParcelJob::Deliver) {
            return $this->ofWhoBroughtIt($parcel, $bans, $version);
        }
        if ($speaking === [] && $unsure === []) {
            // Goods in a company's store would go with that company, so a ban on it alone stops them as well.
            $stopping = array_values(array_filter($bans, static fn (BanOnAParcel $ban): bool => $ban->isOnEverybody() || ($parcel->heldBy !== null && $ban->isOn($parcel->heldBy))));

            return match (true) {
                $stopping !== [] => self::nobody(array_map(static fn (BanOnAParcel $ban): Reason => $ban->reason(), $stopping), [], $version),
                // Nobody ever sent goods out of the store of a new account, so there is no "as before" for them.
                $parcel->heldBy !== null && !$this->standing->of($parcel->heldBy)->stoodBefore => self::nobody([new Reason(key: 'no_rule_gives_this_parcel_to_a_company', repairKey: 'write_a_rule_or_choose_by_hand')], [], $version),
                default => WhoShips::asBefore($version),
            };
        }

        $accounts = [];
        foreach ($speaking as $rule) {
            foreach ($rule->companies as $one) {
                $accounts = [...$accounts, $one->account, ...($one->preparedBy === null ? [] : [$one->preparedBy])];
            }
        }
        $standing = $accounts === [] ? [] : $this->standing->ofMany($accounts);
        $byPriority = [];
        foreach ($speaking as $rule) {
            $byPriority[$rule->priority][] = $rule;
        }
        foreach ($unsure as [$rule]) {
            $byPriority[$rule->priority] ??= [];
        }
        ksort($byPriority);

        $may = [];
        $leftOut = [];
        $decided = null;
        foreach ($byPriority as $priority => $rules) {
            $here = [];
            foreach ($rules as $rule) {
                foreach ($rule->companies as $one) {
                    $candidate = $this->who->look($one, $parcel, $standing, $bans, $rule);
                    if ($candidate->reasons === []) {
                        $here[$rule->id][] = $candidate;
                    } else {
                        $leftOut[] = $candidate;
                    }
                }
            }
            $may = [...$may, ...array_merge(...array_values($here) ?: [[]])];
            $open = array_values(array_filter($unsure, static fn (array $one): bool => $one[0]->priority === $priority));
            // What comes after is still looked at, so the page can show everybody, and no longer decides.
            $decided ??= match (true) {
                $open !== [] => array_map(static fn (array $one): Reason => new Reason(
                    key: 'a_rule_may_speak_of_this_parcel_and_something_is_not_known', with: ['rule' => $one[0]->title, 'facts' => BanOnAParcel::named($one[1])], repairKey: 'fill_in_what_is_missing',
                ), $open),
                $here === [] => null,
                default => $this->choose($here, $rules, $parcel),
            };
        }

        return match (true) {
            $decided instanceof Candidate => new WhoShips(outcome: WhoShipsOutcome::Chosen, chosen: $decided, candidates: $may, leftOut: $leftOut, version: $version),
            $decided !== null => new WhoShips(outcome: WhoShipsOutcome::Undecided, reasons: $decided, candidates: $may, leftOut: $leftOut, version: $version),
            default => self::nobody([new Reason(key: 'nobody_you_named_may_carry_this_parcel', repairKey: 'repair_one_of_the_reasons_or_name_another_company')], $leftOut, $version),
        };
    }

    /** Without a rule goods go back with whoever brought them, and wait for a person where that account may not take them. @param list<BanOnAParcel> $bans */
    private function ofWhoBroughtIt(ParcelAsked $parcel, array $bans, ?int $version): WhoShips
    {
        if ($parcel->broughtBy === null) {
            return self::nobody([new Reason(key: 'it_is_not_known_who_brought_this_parcel', repairKey: 'write_a_rule_or_choose_by_hand')], [], $version);
        }
        $one = new CompanyOfARule(account: $parcel->broughtBy, service: $parcel->broughtByService, booking: HowItIsBooked::ByItself);
        $standing = $this->standing->ofMany([$parcel->broughtBy]);
        $candidate = $this->who->look($one, $parcel, $standing, $bans, rule: null);
        $account = $standing[$parcel->broughtBy->key()];
        $isAsBefore = $account->stoodBefore && $account->whyNotInRole($candidate->role, $one->service) === [] && $account->road($parcel->to->country, $parcel->from, $one->service)->isAsBefore
            && array_filter($bans, static fn (BanOnAParcel $ban): bool => $ban->isOn($parcel->broughtBy)) === [];

        return $isAsBefore ? WhoShips::asBefore($version) : self::theOne($candidate, $version);
    }

    /**
     * @param non-empty-array<int, non-empty-list<Candidate>> $byRule who may, by the rule that names them
     * @param list<OwnersRule> $rules
     * @return Candidate|list<Reason> the one, or why nothing tells them apart
     */
    private function choose(array $byRule, array $rules, ParcelAsked $parcel): Candidate|array
    {
        $chosen = [];
        foreach ($rules as $rule) {
            if (isset($byRule[$rule->id])) {
                $one = $this->chooseWithin($byRule[$rule->id], $rule, $parcel);
                if (!$one instanceof Candidate) {
                    return $one;
                }
                $chosen[implode('|', [$one->account->key(), $one->service, $one->preparedBy?->key(), $one->preparedByService, $one->booking?->value])] ??= $one;
            }
        }

        return count($chosen) === 1 ? reset($chosen) : [new Reason(
            key: 'rules_of_one_priority_name_different_companies',
            with: ['rules' => implode(', ', array_map(static fn (Candidate $one): string => (string) $one->ruleTitle, array_values($chosen)))],
            repairKey: 'give_one_of_the_rules_another_priority',
        )];
    }

    /** @param non-empty-list<Candidate> $may @return Candidate|list<Reason> */
    private function chooseWithin(array $may, OwnersRule $rule, ParcelAsked $parcel): Candidate|array
    {
        if (count($may) === 1) {
            return $may[0];
        }
        if ($rule->ranks !== HowTheOwnerRanks::OwnPlaces) {
            $may = array_map(fn (Candidate $one): Candidate => $one->priced($this->who->priceOf($one, $parcel)), $may);
            // One that carries only is not set against one that prepares the goods too, while nobody knows what the preparing costs.
            $isPreparingCompared = count(array_unique(array_map(static fn (Candidate $one): string => (string) $one->preparedBy?->key(), $may))) > 1;
            $isUnknown = static fn (Candidate $one): bool => match ($rule->ranks) {
                HowTheOwnerRanks::Fastest => $one->price?->days === null,
                default => $one->price?->whole() === null || ($isPreparingCompared && $one->preparedBy !== null && $one->price->preparing === null),
            };
            $unknown = array_filter($may, $isUnknown);
            if ($unknown !== []) {
                return [new Reason(
                    key: $rule->ranks === HowTheOwnerRanks::Cheapest ? 'the_price_of_a_company_is_not_known' : 'the_days_of_a_company_are_not_known',
                    with: ['rule' => $rule->title, 'account' => implode(', ', array_map(static fn (Candidate $one): string => $one->name, $unknown))], repairKey: 'enter_its_prices_or_rank_by_your_own_order',
                )];
            }
            if ($rule->ranks === HowTheOwnerRanks::Cheapest && count(array_unique(array_map(static fn (Candidate $one): string => $one->price->currency, $may))) > 1) {
                return [new Reason(key: 'the_prices_are_in_different_currencies', with: ['rule' => $rule->title], repairKey: 'enter_its_prices_or_rank_by_your_own_order')];
            }
            $measure = static fn (Candidate $one): int => $rule->ranks === HowTheOwnerRanks::Cheapest ? (int) round((float) $one->price->whole() * 1000) : $one->price->days;
            $may = self::smallestOf($may, $measure);
        }
        // Among equals of a price or a speed the place the owner gave still speaks.
        $may = self::smallestOf($may, static fn (Candidate $one): int => $one->place);

        return count($may) === 1 ? $may[0] : [new Reason(
            key: 'several_companies_are_equal_and_nothing_tells_them_apart',
            with: ['rule' => $rule->title, 'accounts' => implode(', ', array_map(static fn (Candidate $one): string => $one->name, $may))], repairKey: 'give_them_different_places',
        )];
    }

    /** @param non-empty-list<Candidate> $may @param callable(Candidate): int $measure @return non-empty-list<Candidate> */
    private static function smallestOf(array $may, callable $measure): array
    {
        $smallest = min(array_map($measure, $may));

        return array_values(array_filter($may, static fn (Candidate $one): bool => $measure($one) === $smallest));
    }

    /** The one service of a store whose documents say that goods leave it with another company; null where none or several do. */
    private static function serviceThatHandsOver(StandingOfAnAccount $store): ?string
    {
        $services = array_values(array_filter($store->describes?->services ?? [], static fn ($service): bool => $service->takesAWaybillOfAnother === true));

        return count($services) === 1 ? $services[0]->code : null;
    }

    private static function theOne(Candidate $one, ?int $version): WhoShips
    {
        return $one->reasons === [] ? new WhoShips(outcome: WhoShipsOutcome::Chosen, chosen: $one, candidates: [$one], version: $version) : self::nobody([], [$one], $version);
    }

    /** @param list<Reason> $reasons @param list<Candidate> $leftOut */
    private static function nobody(array $reasons, array $leftOut, ?int $version): WhoShips
    {
        return new WhoShips(outcome: WhoShipsOutcome::NobodyMay, reasons: $reasons, leftOut: $leftOut, version: $version);
    }
}
