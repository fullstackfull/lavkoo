<?php

namespace App\Services\Odoo\Matching;

use App\Enums\Odoo\Matching\Aspect;
use App\Enums\Odoo\Matching\ReadState;
use App\Enums\Odoo\MatchState;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Matching\Data\AspectVerdict;
use App\Services\Odoo\Matching\Data\SideRead;
use App\Services\Odoo\Matching\Data\Verdict;

/**
 * Compares the records of ONE event. It reads nothing and writes nothing: the same rows give the same answer, whenever and however often.
 *
 * Each event is judged alone, so five too much here and five too little there are two differences. What was not read is said to be not read.
 */
class EventComparison
{
    public const SHOP = 'shop';
    public const BANK = 'bank';
    public const ODOO = 'odoo';
    /** Those who settle with the shop, in the order in which one of them speaks for the money that is expected. */
    public const PARTNERS = ['channel', 'gateway', 'carrier', 'supplier'];
    public const SIDES = [self::SHOP, ...self::PARTNERS, self::BANK, self::ODOO];

    /** What two documents have to say alike before an amount means anything. No limit of rounding covers any of them. */
    private const IDENTITY = ['company', 'party', 'document'];
    public const MONEY_PARTS = ['net', 'discount', 'shipping', 'fee', 'withheld'];
    public const QUANTITIES = ['quantity', 'delivered', 'returned'];
    public const TAXES = ['tax', 'fee_tax'];

    /** What a record says the exchange made of it on its way, in the money of the record: it was counted as settled, and is still a difference. */
    private const EXCHANGE = 'exchange';

    /** The worst first. */
    private const SEVERITY = [
        MatchState::Duplicate, MatchState::Differs, MatchState::MissingHere, MatchState::MissingInOdoo, MatchState::Partial, MatchState::AwaitingTransfer,
        MatchState::NoEvidence, MatchState::MatchedWithinRounding, MatchState::Matched, MatchState::NotApplicable,
    ];

    /**
     * @param list<MatchingRow> $rows every row of one event, at least one
     * @param list<string> $needs the sides without which the kind is never called matched
     * @param array<string, SideRead> $reads by side
     * @param array<string, array{id: int, amount: string}> $limits the approved limits of rounding of this kind, by currency
     * @param array<string, string> $overused record keys whose shares are more than the whole of the record, with the whole
     */
    public function of(array $rows, array $needs, array $reads, string $today, ?string $companyCurrency = null, array $limits = [], array $overused = []): Verdict
    {
        [$records, $conflict] = $this->once($rows);
        $final = array_values(array_filter($records, static fn (MatchingRow $row): bool => $row->isFinal));
        $context = new ComparisonContext(
            bySide: $this->bySide($final), draftSides: $this->sidesOf(array_filter($records, static fn (MatchingRow $row): bool => !$row->isFinal)), needs: $needs, reads: $reads,
            day: $this->dayOf($records), dueOn: $this->dueOn($records), today: $today, companyCurrency: $companyCurrency, limits: $limits,
        );
        $isPending = $final === [];
        $aspects = $isPending ? $this->pending() : [
            Aspect::Document->value => $this->document($context),
            Aspect::Stock->value => $this->stock($context),
            Aspect::Settlement->value => $this->settlement($context),
            Aspect::Bank->value => $this->bank($context),
            Aspect::Tax->value => $this->tax($context),
        ];
        $aspects = $this->withWhatIsWrongInItself(aspects: $aspects, context: $context, conflict: $conflict, final: $final, overused: $overused);
        $headline = $this->worst($aspects);
        $state = $headline->state === MatchState::NotApplicable ? MatchState::NoEvidence : $headline->state;
        $reason = $headline->state === MatchState::NotApplicable ? ($isPending ? 'nothing_is_final_yet' : 'nothing_to_compare_with') : $headline->reason;
        $shown = $headline->amount === null && $headline->other === null ? $this->plain($context, $records, $headline) : $headline;
        $evidence = array_map($this->evidence(...), $records);

        return new Verdict(
            event: $rows[0]->event, happenedOn: $context->day, dueOn: $context->dueOn, state: $state, reason: $reason, aspects: $aspects, headline: $shown,
            currency: $shown->currency ?? $records[0]->currency, companyCurrency: $companyCurrency, evidence: $evidence, isPending: $isPending,
            mark: $this->mark(state: $state, reason: $reason, aspects: $aspects, evidence: $evidence),
        );
    }

    /** Every record of this event was agreed to belong to another one, so nothing of it is left to answer for. @param list<MatchingRow> $rows */
    public function tiedElsewhere(array $rows, ?string $companyCurrency): Verdict
    {
        $aspects = array_map(static fn (): AspectVerdict => AspectVerdict::notApplicable('tied_to_another_event'), array_flip(array_column(Aspect::cases(), 'value')));
        $evidence = array_map($this->evidence(...), $rows);

        return new Verdict(
            event: $rows[0]->event, happenedOn: $this->dayOf($rows), dueOn: null, state: MatchState::NotApplicable, reason: 'tied_to_another_event', aspects: $aspects, headline: AspectVerdict::notApplicable('tied_to_another_event'),
            currency: $rows[0]->currency, companyCurrency: $companyCurrency, evidence: $evidence, isPending: false,
            mark: $this->mark(state: MatchState::NotApplicable, reason: 'tied_to_another_event', aspects: $aspects, evidence: $evidence),
        );
    }

    /** The one name of a record on its side, by which it is counted once however many ways it came. */
    public static function recordOf(MatchingRow $row): string
    {
        return $row->side . '|' . match (true) {
            $row->remote !== null => 'r|' . $row->remote->model . '|' . $row->remote->id,
            $row->local !== null => 'l|' . $row->local->type . '|' . $row->local->id . '|' . $row->local->line,
            default => 'n|' . $row->reference,
        };
    }

    /**
     * A record read twice (from an answer and from a file) is one record. One that says two different things is not chosen between.
     *
     * @param list<MatchingRow> $rows
     * @return array{0: list<MatchingRow>, 1: string|null} the records and the side of one that contradicts itself
     */
    private function once(array $rows): array
    {
        $records = [];
        $conflict = null;
        foreach ($rows as $row) {
            $key = self::recordOf($row);
            $known = $records[$key] ?? null;
            if ($known === null) {
                $records[$key] = $row;
                continue;
            }
            if ($known->isFinal !== $row->isFinal) {
                $records[$key] = $row->isFinal ? $row : $known;
                continue;
            }
            if ($known->currency !== $row->currency || !Money::of($known->amount)->equals($row->amount)) {
                $conflict = $row->side;
                continue;
            }
            $records[$key] = $this->togetherWith($known, $row);
        }
        usort($records, static fn (MatchingRow $first, MatchingRow $second): int => [array_search($first->side, self::SIDES, true), $first->happenedOn, $first->reference, self::recordOf($first)]
            <=> [array_search($second->side, self::SIDES, true), $second->happenedOn, $second->reference, self::recordOf($second)]);

        return [$records, $conflict];
    }

    /** One way of reading a record may know what another does not say. */
    private function togetherWith(MatchingRow $known, MatchingRow $also): MatchingRow
    {
        return new MatchingRow(
            side: $known->side, event: $known->event, reference: $known->reference, currency: $known->currency, amount: $known->amount, happenedOn: min($known->happenedOn, $also->happenedOn),
            figures: $known->figures + $also->figures, local: $known->local ?? $also->local, remote: $known->remote ?? $also->remote, isFinal: $known->isFinal,
        );
    }

    private function document(ComparisonContext $context): AspectVerdict
    {
        if (!$context->isAskedOf(self::ODOO)) {
            return AspectVerdict::notApplicable('no_document_is_expected');
        }
        $here = $context->sideOfTheShop();
        if (($cut = $context->cutShort([$here, self::ODOO])) !== null) {
            return $this->unread($context, $cut, $here, self::ODOO);
        }
        if (!$context->has($here)) {
            return $context->wouldShow($here)
                ? $this->alone($context, self::ODOO, MatchState::MissingHere, in_array($here, $context->draftSides, true) ? 'not_final_here' : 'there_and_not_here', isOther: true)
                : $this->unread($context, $here, $here, self::ODOO);
        }
        if (!$context->has(self::ODOO)) {
            if (in_array(self::ODOO, $context->draftSides, true)) {
                return $this->alone($context, $here, MatchState::MissingInOdoo, 'only_a_draft_there');
            }

            return $context->wouldShow(self::ODOO) ? $this->alone($context, $here, MatchState::MissingInOdoo, 'here_and_not_there') : $this->unread($context, self::ODOO, $here, self::ODOO);
        }
        foreach (self::IDENTITY as $name) {
            if ($this->disagreeOn($context, $name, $here, self::ODOO)) {
                return $this->figures($context, $here, self::ODOO, MatchState::Differs, "another_$name");
            }
        }

        return $this->amounts(context: $context, here: $here, there: self::ODOO, mayUseAnotherCurrency: false, less: MatchState::Differs, withParts: true);
    }

    private function settlement(ComparisonContext $context): AspectVerdict
    {
        $partners = array_values(array_filter(self::PARTNERS, $context->isAskedOf(...)));
        if ($partners === [] || !$context->isAskedOf(self::SHOP)) {
            return AspectVerdict::notApplicable($partners === [] ? 'nobody_settles_it' : 'only_one_side_settles_it');
        }

        return $this->worst(array_map(fn (string $partner): AspectVerdict => $this->settledWith($context, $partner), $partners));
    }

    private function settledWith(ComparisonContext $context, string $partner): AspectVerdict
    {
        if (($cut = $context->cutShort([self::SHOP, $partner])) !== null) {
            return $this->unread($context, $cut, self::SHOP, $partner);
        }
        if (!$context->has(self::SHOP)) {
            return $context->wouldShow(self::SHOP) ? $this->alone($context, $partner, MatchState::MissingHere, 'settled_and_not_known_here', isOther: true) : $this->unread($context, self::SHOP, self::SHOP, $partner);
        }
        if (!$context->has($partner)) {
            return $context->wouldShow($partner) ? $this->alone($context, self::SHOP, MatchState::AwaitingTransfer, $context->isOverdue() ? 'overdue' : 'not_settled_yet') : $this->unread($context, $partner, self::SHOP, $partner);
        }
        if ($this->disagreeOn($context, 'party', self::SHOP, $partner)) {
            return $this->figures($context, self::SHOP, $partner, MatchState::Differs, 'another_party');
        }

        return $this->amounts(context: $context, here: self::SHOP, there: $partner, mayUseAnotherCurrency: true, less: MatchState::Partial, withParts: true);
    }

    private function bank(ComparisonContext $context): AspectVerdict
    {
        if (!$context->isAskedOf(self::BANK)) {
            return AspectVerdict::notApplicable('no_transfer_is_expected');
        }
        $expects = $context->sideThatExpectsMoney();
        if (($cut = $context->cutShort(array_filter([$expects, self::BANK]))) !== null) {
            return $this->unread($context, $cut, $expects, self::BANK);
        }
        if ($expects === null) {
            return $this->alone($context, self::BANK, MatchState::MissingHere, 'money_nobody_expected', isOther: true);
        }
        if ($context->total($expects)?->isZero() === true && !$context->has(self::BANK)) {
            return AspectVerdict::notApplicable('nothing_to_transfer');
        }
        if (!$context->has(self::BANK)) {
            return $context->wouldShow(self::BANK) ? $this->alone($context, $expects, MatchState::AwaitingTransfer, $context->isOverdue() ? 'overdue' : 'not_transferred_yet') : $this->unread($context, self::BANK, $expects, self::BANK);
        }

        return $this->amounts(context: $context, here: $expects, there: self::BANK, mayUseAnotherCurrency: true, less: MatchState::Partial);
    }

    /** Pieces are counted, so nothing about them is ever rounded away. */
    private function stock(ComparisonContext $context): AspectVerdict
    {
        $here = $this->byThing($context, self::SHOP, self::QUANTITIES, ['product', 'unit']);
        $there = $this->byThing($context, self::ODOO, self::QUANTITIES, ['product', 'unit']);
        if ($here === [] && $there === []) {
            return AspectVerdict::notApplicable('nobody_names_a_quantity');
        }
        if (($cut = $context->cutShort([self::SHOP, self::ODOO])) !== null) {
            return new AspectVerdict(state: MatchState::NoEvidence, reason: 'read_is_not_complete', parts: ['side' => $cut]);
        }
        if ($here === [] || $there === []) {
            return new AspectVerdict(state: MatchState::NoEvidence, reason: 'only_one_side_names_a_quantity', parts: ['here' => $here, 'there' => $there]);
        }
        $parts = ['here' => $here, 'there' => $there, 'differs' => $this->whatDiffers($here, $there)];
        [$state, $reason] = match (true) {
            $this->namesAnother($here, $there) => [MatchState::Differs, 'another_product'],
            $parts['differs'] !== [] => [MatchState::Differs, 'quantity_differs'],
            $this->oneIsSilent($here, $there) => [MatchState::NoEvidence, 'only_one_side_names_a_part'],
            default => [MatchState::Matched, 'agrees'],
        };

        return new AspectVerdict(state: $state, reason: $reason, parts: $parts);
    }

    private function tax(ComparisonContext $context): AspectVerdict
    {
        // Between a payer and the bank no document is laid beside, so there is nobody who could name the tax a second time.
        if (!$context->isAskedOf(self::ODOO)) {
            return AspectVerdict::notApplicable('no_document_is_expected');
        }
        $side = $context->sideOfTheShop();
        $here = $this->byThing($context, $side, self::TAXES, ['tax_class']);
        $there = $this->byThing($context, self::ODOO, self::TAXES, ['tax_class']);
        if ($here === [] && $there === []) {
            return AspectVerdict::notApplicable('nobody_names_a_tax');
        }
        if (($cut = $context->cutShort([$side, self::ODOO])) !== null) {
            return new AspectVerdict(state: MatchState::NoEvidence, reason: 'read_is_not_complete', parts: ['side' => $cut]);
        }
        if ($here === [] || $there === []) {
            return new AspectVerdict(state: MatchState::NoEvidence, reason: 'only_one_side_names_a_tax', parts: ['here' => $here, 'there' => $there]);
        }
        $currency = $context->currency($side);
        if ($currency === null || $currency !== $context->currency(self::ODOO)) {
            return new AspectVerdict(state: MatchState::NoEvidence, reason: 'another_currency', parts: ['here' => $here, 'there' => $there]);
        }
        $ours = Money::sum(array_merge(...array_map(array_values(...), array_values($here))));
        $theirs = Money::sum(array_merge(...array_map(array_values(...), array_values($there))));
        $said = ['currency' => $currency, 'amount' => $ours->toStorage(), 'other' => $theirs->toStorage(), 'difference' => $theirs->minus($ours)->toStorage()];
        $differing = $this->whatDiffers($here, $there);
        $limit = $context->limits[$currency] ?? null;
        $isRounding = $limit !== null && array_filter($differing, static fn (string $by): bool => Money::of($by)->abs()->compareTo($limit['amount']) > 0) === [];
        [$state, $reason] = match (true) {
            $this->namesAnother($here, $there) => [MatchState::Differs, 'another_tax_class'],
            $differing !== [] && !$isRounding, $this->isBeyond($theirs->minus($ours), $limit) => [MatchState::Differs, 'tax_differs'],
            $this->oneIsSilent($here, $there) => [MatchState::NoEvidence, 'only_one_side_names_a_part'],
            $differing !== [] => [MatchState::MatchedWithinRounding, 'within_the_approved_rounding'],
            default => [MatchState::Matched, 'agrees'],
        };

        return new AspectVerdict(...$said, state: $state, reason: $reason, parts: ['here' => $here, 'there' => $there, 'differs' => $differing], limitId: $state === MatchState::MatchedWithinRounding ? $limit['id'] : null);
    }

    /** Two sides that both speak, on amounts. */
    private function amounts(ComparisonContext $context, string $here, string $there, bool $mayUseAnotherCurrency, MatchState $less, bool $withParts = false): AspectVerdict
    {
        $ours = $context->total($here);
        $theirs = $context->total($there);
        if ($ours === null || $theirs === null || $context->currency($here) !== $context->currency($there)) {
            return $mayUseAnotherCurrency ? $this->inTheMoneyOfTheCompany($context, $here, $there, $less) : $this->figures($context, $here, $there, MatchState::Differs, 'another_currency');
        }
        $limit = $context->limits[$context->currency($here)] ?? null;
        $within = static fn (Money $by): bool => $limit !== null && $by->abs()->compareTo($limit['amount']) <= 0;
        $difference = $theirs->minus($ours);
        $parts = $withParts ? $this->partsThatDiffer($context, $here, $there) : [];
        $partsBeyond = array_filter($parts, static fn (string $by): bool => !$within(Money::of($by)));
        $exchange = $this->exchangeDifference($context, $here, $there);
        if (!$difference->isZero() && !$within($difference)) {
            $isLess = $this->isLess($ours, $theirs);

            return $this->figures($context, $here, $there, $isLess ? $less : MatchState::Differs, $less !== MatchState::Partial ? 'amount_differs' : ($isLess ? 'less_than_expected' : 'more_than_expected'), ['differs' => $parts]);
        }
        if ($partsBeyond !== []) {
            return $this->figures($context, $here, $there, MatchState::Differs, 'divided_in_another_way', ['differs' => $parts]);
        }
        $onTheWay = $context->figure($there, self::EXCHANGE) ?? Money::zero();
        if (!$within($onTheWay) && !$onTheWay->isZero()) {
            return $this->figures($context, $here, $there, MatchState::Differs, 'exchange_difference', ['exchange_difference' => $onTheWay->toStorage()]);
        }
        if ($exchange !== null && !$exchange->isZero()) {
            $ofCompany = $context->limits[$context->companyCurrency] ?? null;
            if ($ofCompany === null || $exchange->abs()->compareTo($ofCompany['amount']) > 0) {
                return $this->figures($context, $here, $there, MatchState::Differs, 'exchange_difference', ['exchange_difference' => $exchange->toStorage()]);
            }
            $limit = $ofCompany;
        }
        $isExact = $difference->isZero() && $parts === [] && $onTheWay->isZero() && ($exchange === null || $exchange->isZero());

        return $this->figures($context, $here, $there, $isExact ? MatchState::Matched : MatchState::MatchedWithinRounding, $isExact ? 'agrees' : 'within_the_approved_rounding', ['differs' => $parts], $isExact ? null : $limit['id']);
    }

    /** Money that was exchanged on its way is compared by the rate each record itself names, and by no other. */
    private function inTheMoneyOfTheCompany(ComparisonContext $context, string $here, string $there, MatchState $less): AspectVerdict
    {
        $ours = $context->companyTotal($here);
        $theirs = $context->companyTotal($there);
        if ($ours === null || $theirs === null) {
            return $this->figures($context, $here, $there, MatchState::NoEvidence, 'no_documented_rate');
        }
        $difference = $theirs->minus($ours);
        $limit = $context->limits[$context->companyCurrency] ?? null;
        [$state, $reason, $limitId] = match (true) {
            $difference->isZero() => [MatchState::Matched, 'agrees', null],
            $limit !== null && $difference->abs()->compareTo($limit['amount']) <= 0 => [MatchState::MatchedWithinRounding, 'within_the_approved_rounding', $limit['id']],
            $this->isLess($ours, $theirs) => [$less, 'less_than_expected', null],
            default => [MatchState::Differs, 'more_than_expected', null],
        };

        return new AspectVerdict(state: $state, reason: $reason, currency: $context->companyCurrency, amount: $ours->toStorage(), other: $theirs->toStorage(), difference: $difference->toStorage(),
            companyAmount: $ours->toStorage(), companyDifference: $difference->toStorage(), parts: $this->shownParts($context, $here, $there) + ['exchanged' => true], limitId: $limitId);
    }

    private function isLess(Money $expected, Money $came): bool
    {
        return !$came->isZero() && $came->isNegative() === $expected->isNegative() && $came->abs()->compareTo($expected->abs()) < 0;
    }

    private function exchangeDifference(ComparisonContext $context, string $here, string $there): ?Money
    {
        if ($context->currency($here) === $context->companyCurrency) {
            return null;
        }
        $ours = $context->companyTotal($here);
        $theirs = $context->companyTotal($there);

        return $ours === null || $theirs === null ? null : $theirs->minus($ours);
    }

    /** @return array<string, string> the named parts of an amount that both sides name and that are not alike */
    private function partsThatDiffer(ComparisonContext $context, string $here, string $there): array
    {
        $differing = [];
        foreach (self::MONEY_PARTS as $name) {
            $ours = $context->figure($here, $name);
            $theirs = $context->figure($there, $name);
            if ($ours !== null && $theirs !== null && !$ours->equals($theirs)) {
                $differing[$name] = $theirs->minus($ours)->toStorage();
            }
        }

        return $differing;
    }

    private function disagreeOn(ComparisonContext $context, string $name, string $here, string $there): bool
    {
        $ours = $context->names($here, $name);
        $theirs = $context->names($there, $name);

        return $ours !== [] && $theirs !== [] && $ours !== $theirs;
    }

    /**
     * @param list<string> $names
     * @param list<string> $by
     * @return array<string, array<string, string>> sums of the named figures for each thing they are of; nothing where one record of the side is silent
     */
    private function byThing(ComparisonContext $context, string $side, array $names, array $by): array
    {
        $sums = [];
        foreach ($context->bySide[$side] ?? [] as $row) {
            $said = array_intersect_key($row->figures, array_flip($names));
            if ($said === []) {
                return [];
            }
            $thing = implode(' / ', array_filter(array_map(static fn (string $name): string => (string) ($row->figures[$name] ?? ''), $by), static fn (string $word): bool => $word !== ''));
            foreach ($said as $name => $amount) {
                $sums[$thing][$name] = Money::of($sums[$thing][$name] ?? '0')->plus((string) $amount)->toStorage();
            }
        }
        ksort($sums);

        return $sums;
    }

    /**
     * The figures that both sides name and that are not alike.
     *
     * @param array<string, array<string, string>> $here
     * @param array<string, array<string, string>> $there
     * @return array<string, string>
     */
    private function whatDiffers(array $here, array $there): array
    {
        $differing = [];
        foreach (array_intersect_key($here, $there) as $thing => $figures) {
            foreach (array_intersect_key($figures, $there[$thing]) as $name => $ours) {
                $by = Money::of($there[$thing][$name])->minus($ours);
                if (!$by->isZero()) {
                    $differing[trim("$thing $name")] = $by->toStorage();
                }
            }
        }

        return $differing;
    }

    /** A whole that differs is a difference, also where one side does not say what its parts are of. @param array{id: int, amount: string}|null $limit */
    private function isBeyond(Money $by, ?array $limit): bool
    {
        return !$by->isZero() && ($limit === null || $by->abs()->compareTo($limit['amount']) > 0);
    }

    /** Both name what their figures are of, and it is not the same. @param array<string, array<string, string>> $here @param array<string, array<string, string>> $there */
    private function namesAnother(array $here, array $there): bool
    {
        return !isset($here['']) && !isset($there['']) && array_keys($here) !== array_keys($there);
    }

    /** One says what the other does not mention: that is neither nothing nor agreement. @param array<string, array<string, string>> $here @param array<string, array<string, string>> $there */
    private function oneIsSilent(array $here, array $there): bool
    {
        foreach (array_unique([...array_keys($here), ...array_keys($there)]) as $thing) {
            if (array_diff_key($here[$thing] ?? [], $there[$thing] ?? []) !== [] || array_diff_key($there[$thing] ?? [], $here[$thing] ?? []) !== []) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $parts */
    private function figures(ComparisonContext $context, string $here, string $there, MatchState $state, string $reason, array $parts = [], ?int $limitId = null): AspectVerdict
    {
        $ours = $context->total($here);
        $theirs = $context->total($there);
        $oneCurrency = $ours !== null && $theirs !== null && $context->currency($here) === $context->currency($there);
        $companyOurs = $context->companyTotal($here);
        $companyTheirs = $context->companyTotal($there);
        $parts = array_filter($parts, static fn (mixed $part): bool => $part !== []) + $this->shownParts($context, $here, $there);
        if (!$oneCurrency && $theirs !== null) {
            $parts += ['there' => ['currency' => $context->currency($there), 'amount' => $theirs->toStorage()]];
        }

        return new AspectVerdict(
            state: $state, reason: $reason, currency: $context->currency($here) ?? $context->currency($there), amount: $ours?->toStorage(), other: $oneCurrency ? $theirs->toStorage() : null,
            difference: $oneCurrency ? $theirs->minus($ours)->toStorage() : null, companyAmount: $companyOurs?->toStorage(),
            companyDifference: $companyOurs === null || $companyTheirs === null ? null : $companyTheirs->minus($companyOurs)->toStorage(), parts: $parts, limitId: $limitId,
        );
    }

    /** What is held back for a while is neither a fee nor lost, so it is shown by its own name. @return array<string, string> */
    private function shownParts(ComparisonContext $context, string $here, string $there): array
    {
        $held = $context->figure($there, 'held') ?? $context->figure($here, 'held');

        return $held === null || $held->isZero() ? [] : ['held' => $held->toStorage()];
    }

    /** Only one side speaks, and the other was read far enough to say that it is not there. */
    private function alone(ComparisonContext $context, string $side, MatchState $state, string $reason, bool $isOther = false): AspectVerdict
    {
        $amount = $context->total($side);
        $company = $context->companyTotal($side);

        return new AspectVerdict(
            state: $state, reason: $reason, currency: $context->currency($side), amount: $isOther ? null : $amount?->toStorage(), other: $isOther ? $amount?->toStorage() : null,
            difference: ($isOther ? $amount : $amount?->negated())?->toStorage(), companyAmount: $isOther ? null : $company?->toStorage(),
            companyDifference: ($isOther ? $company : $company?->negated())?->toStorage(), parts: $this->shownParts($context, $side, $side),
        );
    }

    private function unread(ComparisonContext $context, string $unread, ?string $here, string $there): AspectVerdict
    {
        $read = $context->reads[$unread] ?? null;
        $ours = $here === null ? null : $context->total($here);
        $theirs = $context->total($there);

        return new AspectVerdict(
            state: MatchState::NoEvidence,
            reason: match ($read?->state) {
                ReadState::NotConnected => 'side_is_not_connected',
                ReadState::NotToTheEnd => 'read_is_not_complete',
                ReadState::UntilADay => 'not_read_up_to_this_day',
                default => 'side_was_not_read',
            },
            currency: ($here === null ? null : $context->currency($here)) ?? $context->currency($there), amount: $ours?->toStorage(), other: $theirs?->toStorage(),
            companyAmount: $here === null ? null : $context->companyTotal($here)?->toStorage(), parts: ['side' => $unread],
        );
    }

    /** @return array<string, AspectVerdict> */
    private function pending(): array
    {
        return array_map(static fn (): AspectVerdict => AspectVerdict::notApplicable('nothing_is_final_yet'), array_flip(array_column(Aspect::cases(), 'value')));
    }

    /**
     * What is wrong before any two sides are compared: a record that says two things, one that is there twice, one that was used for more than it is.
     *
     * @param array<string, AspectVerdict> $aspects
     * @param list<MatchingRow> $final
     * @param array<string, string> $overused
     * @return array<string, AspectVerdict>
     */
    private function withWhatIsWrongInItself(array $aspects, ComparisonContext $context, ?string $conflict, array $final, array $overused): array
    {
        if ($conflict !== null) {
            $aspects = $this->overruled($aspects, $conflict, MatchState::Differs, 'one_record_says_two_things', []);
        }
        foreach ($final as $row) {
            $whole = $overused[self::recordOf($row)] ?? null;
            if ($whole !== null) {
                $aspects = $this->overruled($aspects, $row->side, MatchState::Duplicate, 'used_for_more_than_it_is', ['whole' => $whole, 'reference' => $row->reference]);
            }
        }
        foreach ($context->bySide as $side => $rows) {
            $twice = $this->thereTwice($context, $side, $rows);
            if ($twice !== null) {
                $aspects = $this->overruled($aspects, $side, MatchState::Duplicate, 'there_twice', ['reference' => $twice]);
            }
        }

        return $aspects;
    }

    /**
     * Two records of one number, or as many whole amounts too many as there are equal records.
     *
     * @param list<MatchingRow> $rows
     */
    private function thereTwice(ComparisonContext $context, string $side, array $rows): ?string
    {
        $seen = [];
        $equal = [];
        foreach ($rows as $row) {
            $amount = Money::of($row->amount);
            if ($row->reference !== '') {
                $name = implode('|', [$row->remote?->model ?? $row->local?->type, $row->local?->line, $row->reference, $amount->isNegative() ? '-' : '+']);
                if (isset($seen[$name])) {
                    return $row->reference;
                }
                $seen[$name] = true;
            }
            $equal[$amount->toStorage() . $row->currency][] = $row;
        }
        $expected = $side === $context->sideOfTheShop() ? null : $context->total($side === self::BANK ? ($context->sideThatExpectsMoney() ?? '') : $context->sideOfTheShop());
        $came = $context->total($side);
        if ($expected === null || $came === null || $came->equals($expected)) {
            return null;
        }
        $excess = $came->minus($expected);
        foreach ($equal as $alike) {
            $one = Money::of($alike[0]->amount);
            for ($times = 1; $times < count($alike) && !$one->isZero(); $times++) {
                if ($one->times($times)->equals($excess)) {
                    return $alike[1]->reference;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, AspectVerdict> $aspects
     * @param array<string, mixed> $parts
     * @return array<string, AspectVerdict>
     */
    private function overruled(array $aspects, string $side, MatchState $state, string $reason, array $parts): array
    {
        $aspect = match (true) {
            $side === self::BANK => Aspect::Bank,
            in_array($side, self::PARTNERS, true) && $aspects[Aspect::Settlement->value]->state !== MatchState::NotApplicable => Aspect::Settlement,
            default => Aspect::Document,
        };
        $was = $aspects[$aspect->value];
        if (array_search($was->state, self::SEVERITY, true) <= array_search($state, self::SEVERITY, true) && $was->state !== $state) {
            return $aspects;
        }
        $aspects[$aspect->value] = new AspectVerdict(state: $state, reason: $reason, currency: $was->currency, amount: $was->amount, other: $was->other, difference: $was->difference,
            companyAmount: $was->companyAmount, companyDifference: $was->companyDifference, parts: ['side' => $side] + $parts + $was->parts);

        return $aspects;
    }

    /** @param array<array-key, AspectVerdict> $aspects */
    private function worst(array $aspects): AspectVerdict
    {
        $order = array_flip(array_map(static fn (MatchState $state): string => $state->value, self::SEVERITY));
        $worst = null;
        foreach ($aspects as $aspect) {
            if ($worst === null || $order[$aspect->state->value] < $order[$worst->state->value] || ($aspect->state === $worst->state && $worst->amount === null && $worst->other === null && $aspect->amount !== null)) {
                $worst = $aspect;
            }
        }

        return $worst;
    }

    /** @param list<MatchingRow> $records */
    private function plain(ComparisonContext $context, array $records, AspectVerdict $headline): AspectVerdict
    {
        $side = array_key_first($context->bySide);
        $amount = $side === null ? Money::of($records[0]->amount) : $context->total($side);

        return new AspectVerdict(state: $headline->state, reason: $headline->reason, currency: $side === null ? $records[0]->currency : $context->currency($side), amount: $amount?->toStorage(),
            companyAmount: $side === null ? null : $context->companyTotal($side)?->toStorage(), parts: $headline->parts, limitId: $headline->limitId);
    }

    /** @param list<MatchingRow> $rows @return array<string, list<MatchingRow>> */
    private function bySide(array $rows): array
    {
        $sides = [];
        foreach ($rows as $row) {
            $sides[$row->side][] = $row;
        }

        return $sides;
    }

    /** @param array<MatchingRow> $rows @return list<string> */
    private function sidesOf(array $rows): array
    {
        return array_values(array_unique(array_map(static fn (MatchingRow $row): string => $row->side, $rows)));
    }

    /** The day of the shop, where the shop knows the event; otherwise the first day anybody names. @param list<MatchingRow> $records */
    private function dayOf(array $records): string
    {
        $ofTheFirstSide = array_filter($records, static fn (MatchingRow $row): bool => $row->side === $records[0]->side);

        return min(array_map(static fn (MatchingRow $row): string => substr($row->happenedOn, 0, 10), $ofTheFirstSide));
    }

    /** @param list<MatchingRow> $records */
    private function dueOn(array $records): ?string
    {
        $days = array_filter(array_map(static fn (MatchingRow $row): string => (string) ($row->figures['due_on'] ?? ''), $records));

        return $days === [] ? null : max($days);
    }

    /** @return array<string, mixed> */
    private function evidence(MatchingRow $row): array
    {
        return array_filter([
            'side' => $row->side, 'reference' => $row->reference, 'currency' => $row->currency, 'amount' => Money::of($row->amount)->toStorage(), 'on' => substr($row->happenedOn, 0, 10),
            'final' => $row->isFinal, 'figures' => array_map(strval(...), $row->figures),
            'local' => $row->local === null ? null : ['type' => $row->local->type, 'id' => $row->local->id, 'line' => $row->local->line],
            'remote' => $row->remote === null ? null : ['model' => $row->remote->model, 'id' => $row->remote->id],
        ], static fn (mixed $value): bool => $value !== null && $value !== []);
    }

    /**
     * What a person agreed to, in one word: it changes when, and only when, something of it does.
     *
     * @param array<string, AspectVerdict> $aspects
     * @param list<array<string, mixed>> $evidence
     */
    private function mark(MatchState $state, string $reason, array $aspects, array $evidence): string
    {
        $records = array_map(static fn (array $record): array => [$record['side'], $record['reference'], $record['currency'], $record['amount'], $record['final'], $record['local'] ?? null, $record['remote'] ?? null], $evidence);

        return hash('sha256', json_encode([$state->value, $reason, array_map(static fn (AspectVerdict $aspect): array => $aspect->toArray(), $aspects), $records], JSON_THROW_ON_ERROR));
    }
}
