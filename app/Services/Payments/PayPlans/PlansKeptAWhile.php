<?php

namespace App\Services\Payments\PayPlans;

use App\Enums\Bnpl\LenderDecides;
use App\Enums\Bnpl\PlanUnit;
use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Bnpl\Plans\PlanPayment;
use App\Services\Payments\Bnpl\Plans\PlanRhythm;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Bnpl\Plans\ProviderPlan;
use App\Services\Payments\Bnpl\Plans\ProviderWidget;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\PayPlans\Data\PriceAsked;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asks what a provider says of a price at one account. What came over the network is kept for a minute, apart by account, price, currency, market, place,
 * language and the settings in force; what a provider says of itself is not kept at all.
 */
final readonly class PlansKeptAWhile
{
    private const KEPT_FOR_SECONDS = 60;

    private const SILENCE_KEPT_FOR_SECONDS = 20;

    public function __construct(private MerchantAccounts $accounts)
    {
    }

    /**
     * @param string $name whose plans are asked for: a gateway, or a way inside one
     * @param string $rules the settings by which the account was chosen
     * @param Closure(PriceShown): (list<ProviderPlan>|ProviderWidget|null) $ask an empty list is a provider whose plans are seen only when paying
     * @return list<ProviderPlan>|ProviderWidget|null
     */
    public function of(string $name, PaymentGatewayAccount $account, PriceAsked $asked, string $rules, bool $isOverTheNetwork, Closure $ask): array|ProviderWidget|null
    {
        if (!$isOverTheNetwork) {
            return $this->ask(name: $name, account: $account, asked: $asked, ask: $ask);
        }

        $context = $asked->context;
        $key = 'pay-plan:' . hash('sha256', implode('|', [
            $name, $account->id, $account->credentials_version, $account->updated_at?->getTimestamp(), $context->market, $asked->orderCountry, $context->currency,
            $context->amount, $context->channel->value, $asked->language, $asked->place, $rules,
        ]));
        $kept = Cache::get($key);
        if (is_array($kept)) {
            return $kept['plans'] === null ? null : array_map(self::planFrom(...), $kept['plans']);
        }

        $answer = $this->ask(name: $name, account: $account, asked: $asked, ask: $ask);
        if (!$answer instanceof ProviderWidget) {
            Cache::put($key, ['plans' => $answer === null ? null : array_map(self::kept(...), $answer)], $answer === null ? self::SILENCE_KEPT_FOR_SECONDS : self::KEPT_FOR_SECONDS);
        }

        return $answer;
    }

    /**
     * One provider that breaks leaves the page and the others as they are. Its message is not written down: it may repeat what was sent.
     *
     * @return list<ProviderPlan>|ProviderWidget|null
     */
    private function ask(string $name, PaymentGatewayAccount $account, PriceAsked $asked, Closure $ask): array|ProviderWidget|null
    {
        try {
            return $ask(new PriceShown(
                account: $this->accounts->open(account: $account),
                market: $asked->context->market,
                orderCountry: $asked->orderCountry,
                currency: $asked->context->currency,
                amount: (string) $asked->context->amount,
                language: $asked->language,
                place: $asked->place,
            ));
        } catch (Throwable $failure) {
            Log::warning('A provider gave no plan for a price.', ['gateway' => $account->gateway, 'of' => $name, 'failure' => $failure::class]);

            return null;
        }
    }

    /** @return array<string, mixed> */
    private static function kept(ProviderPlan $plan): array
    {
        $row = static fn (PlanPayment $one): array => [$one->amount, $one->dueOn?->format(DATE_ATOM)];

        return [
            ...get_object_vars($plan),
            'first' => $row($plan->first),
            'later' => array_map($row, $plan->later),
            'validUntil' => $plan->validUntil?->format(DATE_ATOM),
            'way' => $plan->way === null ? null : [$plan->way->kind->value, $plan->way->programme, $plan->way->plan, $plan->way->integration],
            'every' => $plan->every === null ? null : [$plan->every->unit->value, $plan->every->count],
            'decides' => $plan->decides?->value,
        ];
    }

    /** @param array<string, mixed> $kept */
    private static function planFrom(array $kept): ProviderPlan
    {
        $date = static fn (?string $written): ?DateTimeImmutable => $written === null ? null : new DateTimeImmutable($written);
        $row = static fn (array $one): PlanPayment => new PlanPayment(amount: $one[0], dueOn: $date($one[1]));

        return new ProviderPlan(...[
            ...$kept,
            'first' => $row($kept['first']),
            'later' => array_map($row, $kept['later']),
            'validUntil' => $date($kept['validUntil']),
            'way' => $kept['way'] === null ? null : new ChosenWay(PaymentMethodKind::from($kept['way'][0]), ...array_slice($kept['way'], 1)),
            'every' => $kept['every'] === null ? null : new PlanRhythm(unit: PlanUnit::from($kept['every'][0]), count: $kept['every'][1]),
            'decides' => $kept['decides'] === null ? null : LenderDecides::from($kept['decides']),
        ]);
    }
}
