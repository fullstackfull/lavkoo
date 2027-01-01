<?php

namespace App\Services\Odoo\Taxes;

use App\Enums\Odoo\TaxDirection;
use App\Enums\Odoo\TaxGap;
use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxMethod;
use App\Enums\Odoo\TaxRegistrationState;
use App\Enums\Odoo\TaxRounding;
use App\Enums\Odoo\TaxRuleState;
use App\Enums\Odoo\TaxTreatment;
use App\Models\OdooTaxRegistration;
use App\Models\OdooTaxRule;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Odoo\Taxes\Data\TaxAnswer;
use App\Services\Odoo\Taxes\Data\TaxQuestion;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * Decides the taxes of the lines of one document. It reads rules and registrations, writes nothing and calls nobody. Whatever is not known makes the
 * line "not decided" with the one thing that is missing; no path leads from a missing thing to zero.
 */
class TaxDecider
{
    /** The order the answers of one line are given in, whichever of them was settled first. */
    private const ORDER = [
        TaxKind::Customs->value => null,
        TaxKind::Consumption->value => null,
        TaxKind::Excise->value => null,
        TaxKind::Withholding->value => null,
    ];

    public function __construct(private readonly TaxRuleBook $book, private readonly TaxCalculator $calculator)
    {
    }

    /** @return list<TaxAnswer> */
    public function decide(TaxQuestion $question): array
    {
        return $this->decideAll([$question])[0];
    }

    /**
     * The lines of ONE document together, because a rule may round the tax of the whole document and share the rounding out over its lines.
     *
     * @param list<TaxQuestion> $questions
     * @return list<list<TaxAnswer>> in the order of the questions
     */
    public function decideAll(array $questions): array
    {
        $rules = [];
        $worked = [];
        foreach ($questions as $index => $question) {
            $gap = $this->gapOfTheQuestion($question);
            if ($gap !== null) {
                $worked[$index] = ['answers' => [TaxKind::Consumption->value => $this->undecided(kind: TaxKind::Consumption, gap: $gap)], 'exact' => null, 'rules' => []];
                continue;
            }
            $key = $question->legalEntityId . '|' . $question->country;
            $rules[$key] ??= $this->book->rulesOf(legalEntityId: $question->legalEntityId, country: $question->country);
            $worked[$index] = $this->workOut(question: $question, rules: $rules[$key]);
        }

        $rounded = $this->rounded(questions: $questions, worked: $worked);

        $answers = [];
        foreach ($questions as $index => $question) {
            $answers[] = array_values($this->answersOf(question: $question, worked: $worked[$index], rounded: $rounded[$index] ?? []));
        }

        return $answers;
    }

    private function gapOfTheQuestion(TaxQuestion $question): ?TaxGap
    {
        return match (true) {
            $question->legalEntityId === null => TaxGap::NoCompany,
            $question->gap !== null => $question->gap,
            $question->country === null || $question->country === '' => TaxGap::NoCountry,
            $question->taxDate === null || $question->taxDate === '' => TaxGap::NoTaxDate,
            $question->currency === null || $question->currency === '' || $question->decimals === null => TaxGap::NoCurrency,
            default => null,
        };
    }

    /**
     * @param Collection<int, OdooTaxRule> $rules
     * @return array{answers: array<string, TaxAnswer>, exact: array{net: BigDecimal, taxes: array<string, BigDecimal>}|null, rules: array<string, OdooTaxRule>, registrations: array<string, OdooTaxRegistration|null>}
     */
    private function workOut(TaxQuestion $question, Collection $rules): array
    {
        $settled = [];
        $chosen = [];
        $registrations = [];

        foreach ($this->book->kindsAskedOf(rules: $rules, question: $question) as $kind) {
            $choice = $this->book->choose(rules: $rules, kind: $kind, question: $question);
            $others = $kind === TaxKind::Consumption && $question->direction === TaxDirection::Sale ? $this->ofWhoeverElseOwesIt(question: $question, rule: $choice->rule, gap: $choice->gap) : null;
            if ($others !== null) {
                $settled[$kind->value] = $others;
                continue;
            }
            $registration = $this->book->registrationOn(legalEntityId: $question->legalEntityId, country: $question->country, kind: $kind, day: $question->taxDate);
            $registrations[$kind->value] = $registration;
            $answer = $this->ofTheRegistration(kind: $kind, question: $question, rule: $choice->rule, registration: $registration, gap: $choice->gap);
            if ($answer === null && $choice->rule === null) {
                $answer = $this->undecided(kind: $kind, gap: $choice->gap, gapOf: $choice->gapOf);
            }
            $answer ??= $this->gapOfTheRule(rule: $choice->rule, question: $question, registration: $registration);
            $answer === null ? $chosen[$kind->value] = $choice->rule : $settled[$kind->value] = $answer;
        }

        // The price cannot be opened while one of the taxes inside it, or under it, is unknown.
        $isOpen = array_filter($settled, static fn (TaxAnswer $answer): bool => !$answer->treatment->isDecided() && $answer->kind !== TaxKind::Withholding);
        if ($isOpen !== [] && $chosen !== []) {
            foreach ($chosen as $kind => $rule) {
                $settled[$kind] = $this->undecided(kind: $rule->tax_kind, gap: TaxGap::OtherTaxNotDecided, gapOf: (string) array_key_first($isOpen));
            }
            $chosen = [];
        }

        return [
            'answers' => $settled,
            'exact' => $chosen === [] ? null : $this->calculator->exact(
                amount: $question->amount,
                priceIncludesTax: (bool) $question->priceIncludesTax,
                rules: $chosen,
                quantity: $question->quantity,
            ),
            'rules' => $chosen,
            'registrations' => $registrations,
        ];
    }

    /** The tax of a sale may be a marketplace's or a seller's to pay; only an answer with the amount settles which. */
    private function ofWhoeverElseOwesIt(TaxQuestion $question, ?OdooTaxRule $rule, ?TaxGap $gap): ?TaxAnswer
    {
        $isOwnShop = $question->channel === '';
        $ruleSettlesIt = $question->collectedBy === TaxQuestion::UNSETTLED && isset($rule?->conditions['role']);
        if ($ruleSettlesIt || $question->collectedBy === TaxQuestion::BY_THE_COMPANY || ($isOwnShop && $question->collectedBy === null)) {
            return null;
        }
        $treatment = match ($question->collectedBy) {
            TaxQuestion::BY_THE_PLATFORM => TaxTreatment::CollectedByPlatform,
            TaxQuestion::BY_THE_SELLER => TaxTreatment::OwedBySeller,
            default => null,
        };
        if ($treatment === null) {
            return $this->undecided(kind: TaxKind::Consumption, gap: TaxGap::CollectorUnknown);
        }
        $taken = $question->collectedTax ?? ($treatment === TaxTreatment::OwedBySeller ? $question->chargedTax : null);
        if ($taken === null && $treatment === TaxTreatment::OwedBySeller) {
            return $this->ofASellerByTheRule(question: $question, rule: $rule, gap: $gap);
        }
        if ($taken === null) {
            return $this->undecided(kind: TaxKind::Consumption, gap: TaxGap::CollectedTaxUnknown);
        }
        $collected = Money::of($taken);
        if ($question->priceIncludesTax === null && !$collected->isZero()) {
            return $this->undecided(kind: TaxKind::Consumption, gap: TaxGap::PriceSideUnknown);
        }

        return new TaxAnswer(
            kind: TaxKind::Consumption,
            treatment: $treatment,
            net: ($question->priceIncludesTax ? Money::of($question->amount)->minus($collected) : Money::of($question->amount))->toStorage(),
            tax: Money::zero()->toStorage(),
        );
    }

    /** Our shop keeps no amount for a tax inside the price of a seller's goods, so the rule of the country says what of the price is not tax. The line is not tied to the rule: no tax of ours goes into a document for it. */
    private function ofASellerByTheRule(TaxQuestion $question, ?OdooTaxRule $rule, ?TaxGap $gap): TaxAnswer
    {
        $open = $rule === null ? $this->undecided(kind: TaxKind::Consumption, gap: $gap ?? TaxGap::NoRule) : $this->gapOfTheRule(rule: $rule, question: $question, registration: null);
        if ($open !== null) {
            return $open;
        }
        $exact = $this->calculator->exact(amount: $question->amount, priceIncludesTax: (bool) $question->priceIncludesTax, rules: [TaxKind::Consumption->value => $rule], quantity: $question->quantity);
        $tax = Money::of((string) $exact['taxes'][TaxKind::Consumption->value])->toScale($question->decimals);

        return new TaxAnswer(
            kind: TaxKind::Consumption,
            treatment: TaxTreatment::OwedBySeller,
            net: ($question->priceIncludesTax ? Money::of($question->amount)->minus($tax) : Money::of($question->amount))->toStorage(),
            tax: Money::zero()->toStorage(),
            rule: $rule->frozen(),
        );
    }

    /** Null when the registration does not settle the matter. A company that is not registered charges nothing, and takes back nothing of what it paid. */
    private function ofTheRegistration(TaxKind $kind, TaxQuestion $question, ?OdooTaxRule $rule, ?OdooTaxRegistration $registration, ?TaxGap $gap): ?TaxAnswer
    {
        $isAsked = $kind === TaxKind::Consumption && ($rule === null || ($rule->needs_registration && $rule->state !== TaxRuleState::DoesNotApply));
        if (!$isAsked) {
            return null;
        }
        if ($registration === null || $registration->state === TaxRegistrationState::BeingChecked) {
            return $rule === null ? null : $this->undecided(kind: $kind, gap: TaxGap::RegistrationUnknown);
        }
        $isOwed = $question->direction === TaxDirection::Sale || $rule?->treatment === TaxTreatment::ReverseCharge;
        $rulesAgree = $rule !== null || $gap === TaxGap::NoRule || $gap === TaxGap::RuleOnlyProposed;
        if ($registration->state !== TaxRegistrationState::NotRegistered || !$isOwed || !$rulesAgree) {
            return null;
        }

        return new TaxAnswer(
            kind: $kind,
            treatment: TaxTreatment::NotRegistered,
            registrationId: $registration->id,
            net: Money::of($question->amount)->toStorage(),
            tax: Money::zero()->toStorage(),
        );
    }

    private function gapOfTheRule(OdooTaxRule $rule, TaxQuestion $question, ?OdooTaxRegistration $registration): ?TaxAnswer
    {
        if (!$rule->treatment->hasARate()) {
            return null;
        }
        $isRegistered = $registration?->state === TaxRegistrationState::Registered;
        $gap = match (true) {
            $question->priceIncludesTax === null && $this->calculator->isInsideThePrice($rule) => TaxGap::PriceSideUnknown,
            $rule->method === TaxMethod::Fixed && $question->quantity === null => TaxGap::QuantityUnknown,
            $rule->method === TaxMethod::Fixed && $rule->rate_currency !== $question->currency => TaxGap::AnotherCurrency,
            $rule->tax_kind === TaxKind::Consumption && $question->direction->isInput() && $isRegistered && $rule->deductible_percent === null => TaxGap::DeductionUnknown,
            default => null,
        };

        return $gap === null ? null : $this->undecided(kind: $rule->tax_kind, gap: $gap);
    }

    /**
     * @param list<TaxQuestion> $questions
     * @param array<int, array<string, mixed>> $worked
     * @return array<int, array<string, Money>> the tax by line and kind
     */
    private function rounded(array $questions, array $worked): array
    {
        $rounded = [];
        $together = [];
        foreach ($worked as $index => $line) {
            foreach ($line['exact']['taxes'] ?? [] as $kind => $tax) {
                $rule = $line['rules'][$kind];
                if ($rule->rounding === TaxRounding::Document) {
                    $together[$rule->id . '|' . $questions[$index]->decimals . '|' . $questions[$index]->currency][$index . '|' . $kind] = $tax;
                    continue;
                }
                $rounded[$index][$kind] = Money::of($tax)->round($questions[$index]->decimals);
            }
        }
        foreach ($together as $group => $taxes) {
            $decimals = (int) explode('|', $group)[1];
            foreach (Money::sum(array_map(static fn (BigDecimal $tax): Money => Money::of($tax), $taxes))->round($decimals)->acrossParts($taxes, $decimals) as $place => $tax) {
                [$index, $kind] = explode('|', (string) $place);
                $rounded[(int) $index][$kind] = $tax;
            }
        }

        return $rounded;
    }

    /**
     * @param array<string, mixed> $worked
     * @param array<string, Money> $rounded
     * @return array<string, TaxAnswer>
     */
    private function answersOf(TaxQuestion $question, array $worked, array $rounded): array
    {
        $answers = $worked['answers'];
        $net = Money::of($question->amount);
        if ($question->priceIncludesTax) {
            foreach ($worked['rules'] as $kind => $rule) {
                $net = $this->calculator->isInsideThePrice($rule) ? $net->minus($rounded[$kind]) : $net;
            }
        }

        foreach ($worked['rules'] as $kind => $rule) {
            $registration = $worked['registrations'][$kind] ?? null;
            $deductible = $this->deductible(rule: $rule, question: $question, tax: $rounded[$kind], registration: $registration);
            $answers[$kind] = new TaxAnswer(
                kind: $rule->tax_kind,
                treatment: $rule->treatment,
                ruleId: $rule->id,
                rule: $rule->frozen(),
                registrationId: $registration?->id,
                net: $net->toStorage(),
                tax: $rounded[$kind]->toStorage(),
                deductible: $deductible?->toStorage(),
                notDeductible: $deductible === null ? null : $rounded[$kind]->minus($deductible)->toStorage(),
            );
        }

        return array_filter(array_replace(self::ORDER, $answers));
    }

    /** Null where the question does not arise: the tax of a sale, and what is kept back from a payment. */
    private function deductible(OdooTaxRule $rule, TaxQuestion $question, Money $tax, ?OdooTaxRegistration $registration): ?Money
    {
        if (!$question->direction->isInput() || $rule->tax_kind === TaxKind::Withholding) {
            return null;
        }
        if ($rule->tax_kind !== TaxKind::Consumption || $registration?->state !== TaxRegistrationState::Registered || $rule->deductible_percent === null) {
            return Money::zero();
        }

        return $tax->percent((string) $rule->deductible_percent)->round($question->decimals);
    }

    private function undecided(TaxKind $kind, TaxGap $gap, ?string $gapOf = null): TaxAnswer
    {
        return new TaxAnswer(kind: $kind, treatment: TaxTreatment::NotDecided, gap: $gap, gapOf: $gapOf);
    }
}
