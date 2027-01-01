<?php

namespace App\Services\Payments\PayPlans;

use App\Enums\Bnpl\LenderDecides;
use App\Services\Localization\AmountInWords;
use App\Services\Payments\Bnpl\Plans\PlanPayment;
use App\Services\Payments\Bnpl\Plans\ProviderPlan;
use App\Services\Payments\Bnpl\Plans\ProviderWidget;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Routing\PlanMark;
use App\Services\Payments\PayPlans\Data\PlanShown;
use App\Services\Payments\PayPlans\Data\PlansShown;
use App\Services\Storefront\StorefrontCurrency;
use Brick\Math\BigDecimal;
use DateTimeImmutable;

/**
 * The plans as a page, the app and the preview show them. Every figure is given as the exact text a machine reads and as a person reads it, with all the coins
 * of its currency, so the rows a customer adds up come to the total.
 *
 * A period is named only where the dates have one, and a fee that the provider says nothing of is never called none.
 */
final readonly class PlansInWords
{
    private const DAYS_OF_A_WEEK = 7;

    public function __construct(private MarksOfTheProviders $marks, private StorefrontCurrency $currencies, private AmountInWords $money, private PlanMark $marked)
    {
    }

    /**
     * @param bool $withTheSign as the price beside it on the website; the app and the panel name the currency by its code
     * @return array<string, mixed>
     */
    public function of(PlansShown $shown, bool $withTheSign): array
    {
        $context = $shown->asked->context;
        $marks = $this->marks->of(gateways: $shown->order);

        return [
            'market' => $context->market,
            'currency' => $context->currency,
            'amount' => $this->amount(amount: (string) $context->amount, currency: $context->currency, withTheSign: $withTheSign),
            'place' => $shown->asked->place,
            'version' => $shown->version,
            'valid_until' => $this->validUntil(plans: $shown->plans)?->format(DATE_ATOM),
            'order' => $shown->order,
            'waiting' => $shown->waiting,
            'providers' => array_map(fn (PlanShown $one): array => [
                'key' => $one->who->key,
                'kind' => $one->who->isABank() ? 'bank' : 'lender',
                'name' => $one->name,
                'logo' => $marks[$one->who->key] ?? null,
                'plans' => array_map(fn (ProviderPlan $plan): array => $this->plan(plan: $plan, context: $context, withTheSign: $withTheSign), $one->plans),
                'widget' => $one->widget === null ? null : self::widget(widget: $one->widget),
                'is_seen_when_paying' => $one->isSeenOnlyWhenPaying(),
                'terms_url' => self::webAddress($one->widget?->learnMore),
            ], $shown->plans),
        ];
    }

    /** @return array<string, mixed> */
    private function plan(ProviderPlan $plan, PaymentContext $context, bool $withTheSign): array
    {
        $price = (string) $context->amount;
        $write = fn (string $amount): array => $this->amount(amount: $amount, currency: $plan->currency, withTheSign: $withTheSign);
        $amounts = array_map(static fn (PlanPayment $one): BigDecimal => BigDecimal::of($one->amount), [$plan->first, ...$plan->later]);
        $laterAreAlike = count($amounts) > 1 && collect($amounts)->skip(1)->every(static fn (BigDecimal $one): bool => $one->isEqualTo($amounts[1]));
        $gap = $this->gapOf(plan: $plan);
        $more = BigDecimal::of($plan->moreThan(price: $price));
        $onlyTheLastDiffers = !$laterAreAlike && count($plan->later) > 2 && collect($amounts)->slice(1, -1)->every(static fn (BigDecimal $one): bool => $one->isEqualTo($amounts[1]));

        $first = $write($plan->first->amount);
        $isAlike = $laterAreAlike && $amounts[0]->isEqualTo($amounts[1]);

        return [
            'product' => $plan->product,
            'chosen_by' => $this->markOf(plan: $plan, context: $context),
            'promise' => self::promiseOf(plan: $plan),
            'line' => $this->line(plan: $plan, first: $first['text'], each: $laterAreAlike || $onlyTheLastDiffers ? $write($plan->later[0]->amount)['text'] : null, last: $onlyTheLastDiffers ? $write($plan->later[array_key_last($plan->later)]->amount)['text'] : null, isAlike: $isAlike, period: $gap === null ? null : self::periodInWords(gap: $gap)),
            'payments' => $plan->numberOfPayments(),
            'payments_words' => countOf(of: 'payment', count: $plan->numberOfPayments()),
            'later_words' => $plan->later === [] ? null : countOf(of: 'payment', count: count($plan->later)),
            'are_alike' => $isAlike,
            'later_are_alike' => $laterAreAlike,
            'first' => $first + $this->day(date: $plan->first->dueOn),
            'later' => array_map(fn (PlanPayment $one): array => $write($one->amount) + $this->day(date: $one->dueOn), $plan->later),
            'every' => $gap === null ? null : ['unit' => $gap['unit'], 'count' => $gap['count'], 'words' => self::periodInWords(gap: $gap)],
            'lasts_words' => $gap === null ? null : $this->lengthInWords(gap: $gap, later: count($plan->later)),
            'total' => $write($plan->total),
            'fees' => $plan->fees === null ? null : $write($plan->fees),
            'fees_words' => match (true) {
                $plan->fees === null => translate('pay_plan_the_provider_says_nothing_of_fees'),
                BigDecimal::of($plan->fees)->isZero() => translate('pay_plan_no_fees'),
                default => $write($plan->fees)['text'],
            },
            'fees_line' => match (true) {
                $plan->fees === null && $more->isPositive() => strtr(translate('pay_plan_more_than_the_price'), [':amount' => self::apart($write((string) $more)['text'])]),
                $plan->fees === null => translate('pay_plan_the_provider_says_nothing_of_fees'),
                BigDecimal::of($plan->fees)->isZero() => translate('pay_plan_no_fees'),
                default => strtr(translate('pay_plan_with_fees_of'), [':amount' => self::apart($write($plan->fees)['text'])]),
            },
            'more_than_the_price' => $more->isPositive() ? $write((string) $more) : null,
            'valid_until' => $plan->validUntil?->format(DATE_ATOM),
            'valid_until_words' => $plan->validUntil === null ? null : dateForItsReaders(date: $plan->validUntil, format: 'j F Y'),
            'decides_words' => $plan->decides === LenderDecides::AFTER_THE_ORDER ? translate('pay_plan_the_company_decides_after_the_order') : null,
            'terms_url' => self::webAddress($plan->termsUrl),
        ];
    }

    /** The provider's own number of the plan, good for this account and this amount alone; null where the provider numbers none. */
    private function markOf(ProviderPlan $plan, PaymentContext $context): ?string
    {
        return blank($plan->way?->plan) || $plan->accountId === null ? null : $this->marked->onto(plan: $plan->way->plan, accountId: $plan->accountId, context: $context, way: $plan->way);
    }

    /** Its number of payments, and a sign that is the same for two plans that ask the same money. So a page finds the plan that was looked at, and can tell when it is another now. */
    private static function promiseOf(ProviderPlan $plan): string
    {
        $exact = static fn (string $amount): string => (string) BigDecimal::of($amount)->strippedOfTrailingZeros();

        return $plan->numberOfPayments() . '-' . substr(hash('sha256', implode('|', [$plan->currency, $exact($plan->total), $exact($plan->first->amount), ...array_map(static fn (PlanPayment $one): string => $exact($one->amount), $plan->later)])), 0, 16);
    }

    /** One sentence, the same on the website and in the app. An unequal first payment is named first, as it is paid. */
    private function line(ProviderPlan $plan, string $first, ?string $each, ?string $last, bool $isAlike, ?string $period): string
    {
        $line = match (true) {
            $isAlike => strtr(translate('pay_plan_line_alike'), [':payments' => countOf(of: 'payment', count: $plan->numberOfPayments()), ':amount' => self::apart((string) $each)]),
            $plan->later === [] => strtr(translate('pay_plan_line_only_today'), [':amount' => self::apart($first)]),
            $last !== null => strtr(translate('pay_plan_line_first_then_alike_and_a_last'), [
                ':first' => self::apart($first), ':payments' => countOf(of: 'payment', count: count($plan->later) - 1), ':amount' => self::apart((string) $each), ':last' => self::apart($last),
            ]),
            $each === null => strtr(translate('pay_plan_line_first_then_others'), [':first' => self::apart($first), ':payments' => countOf(of: 'payment', count: count($plan->later))]),
            default => strtr(translate('pay_plan_line_first_then_alike'), [
                ':first' => self::apart($first), ':payments' => countOf(of: 'payment', count: count($plan->later)), ':amount' => self::apart($each),
            ]),
        };

        $isBegunToday = $isAlike && ($plan->first->dueOn === null || $plan->first->dueOn->format('Y-m-d') === now()->toDateString());

        return sideBySide(array_filter([$line, $period, $isBegunToday ? lcfirst(translate('pay_plan_the_first_today')) : null]));
    }

    /** An amount keeps its own direction inside a sentence of another. */
    private static function apart(string $amount): string
    {
        return "\u{2068}{$amount}\u{2069}";
    }

    /** @return array{value: string, text: string} */
    private function amount(string $amount, string $currency, bool $withTheSign): array
    {
        $places = $this->currencies->decimalsOf($currency);
        $value = BigDecimal::of($amount)->strippedOfTrailingZeros();
        $value = (string) $value->toScale(max($places, $value->getScale()));
        $figure = amountInFigures(amount: $value, decimals: $places, currencyCode: $currency);
        if (!$withTheSign) {
            return ['value' => $value, 'text' => besideItsCode(written: $figure, currencyCode: $currency)];
        }

        $sign = (string) getCurrencySymbol(currencyCode: $currency, type: 'web');

        return ['value' => $value, 'text' => $this->money->besideItsSign(
            figure: $figure,
            sign: $sign,
            isSignFirst: getWebConfig(name: 'currency_symbol_position') === 'left',
            gap: spaceBesideCurrencySymbol(symbol: $sign),
        )];
    }

    /** @return array{on: ?string, on_words: ?string} */
    private function day(?DateTimeImmutable $date): array
    {
        return ['on' => $date?->format('Y-m-d'), 'on_words' => $date === null ? null : dateForItsReaders(date: $date, format: 'j F Y')];
    }

    /**
     * The one step all payments are apart, as the provider says it or as its days have it. Without a date for each of them, or with unequal steps, there is none to name.
     *
     * @return array{unit: string, count: int}|null
     */
    private function gapOf(ProviderPlan $plan): ?array
    {
        if ($plan->every !== null) {
            return $plan->later === [] ? null : ['unit' => $plan->every->unit->value, 'count' => $plan->every->count];
        }

        $dates = array_map(static fn (PlanPayment $one): ?DateTimeImmutable => $one->dueOn?->setTime(0, 0), $plan->later);
        if ($dates === [] || in_array(null, $dates, true)) {
            return null;
        }

        $start = ($plan->first->dueOn ?? now()->toDateTimeImmutable())->setTime(0, 0);
        $first = now()->setDateTimeFrom($start);
        if (collect($dates)->every(static fn (DateTimeImmutable $date, int $index): bool => $first->copy()->addMonthsNoOverflow($index + 1)->toDateString() === $date->format('Y-m-d'))) {
            return ['unit' => 'month', 'count' => 1];
        }

        $steps = [];
        foreach ($dates as $date) {
            $steps[] = (int) $start->diff($date)->days;
            $start = $date;
        }
        if (count(array_unique($steps)) !== 1) {
            return null;
        }

        return $steps[0] % self::DAYS_OF_A_WEEK === 0 ? ['unit' => 'week', 'count' => intdiv($steps[0], self::DAYS_OF_A_WEEK)] : ['unit' => 'day', 'count' => $steps[0]];
    }

    /** @param array{unit: string, count: int} $gap */
    public static function periodInWords(array $gap): string
    {
        return $gap['count'] === 1
            ? lcfirst(translate(['month' => 'pay_plan_every_month', 'week' => 'pay_plan_every_week', 'day' => 'pay_plan_every_day'][$gap['unit']]))
            : lcfirst(translate('pay_plan_every')) . ' ' . countOf(of: $gap['unit'], count: $gap['count']);
    }

    /** @param array{unit: string, count: int} $gap */
    private function lengthInWords(array $gap, int $later): string
    {
        return countOf(of: $gap['unit'], count: $gap['count'] * $later);
    }

    /** @return array<string, mixed> everything in it is public */
    private static function widget(ProviderWidget $widget): array
    {
        return [
            'mount' => $widget->mount->value,
            'script' => $widget->script,
            'name' => $widget->name,
            'inputs' => (object) $widget->inputs,
            'config_name' => $widget->configName,
            'config' => (object) $widget->config,
            'place_input' => $widget->placeInput,
            'place_is_an_id' => $widget->placeIsAnId,
            'is_module' => $widget->isModule,
            'integrity' => $widget->integrity,
        ];
    }

    private static function webAddress(?string $address): ?string
    {
        return $address !== null && preg_match('~^https://~i', $address) === 1 ? $address : null;
    }

    /** @param list<PlanShown> $plans */
    private function validUntil(array $plans): ?DateTimeImmutable
    {
        return collect($plans)->flatMap(static fn (PlanShown $one): array => $one->plans)->map(static fn (ProviderPlan $plan): ?DateTimeImmutable => $plan->validUntil)->filter()->min();
    }
}
