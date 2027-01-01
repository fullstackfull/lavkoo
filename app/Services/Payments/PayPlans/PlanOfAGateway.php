<?php

namespace App\Services\Payments\PayPlans;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Bnpl\BnplEligibility;
use App\Services\Payments\Bnpl\Plans\GivesPlans;
use App\Services\Payments\Bnpl\Plans\PlanPayment;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Bnpl\Plans\ProviderPlan;
use App\Services\Payments\Bnpl\Plans\ProviderWidget;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\PayPlans\Data\PriceAsked;
use DateTimeImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/** What one provider shows under one price, through the account that would take the money: its own calculator or widget, and else its table on paper. */
final readonly class PlanOfAGateway
{
    private const KEPT_FOR_SECONDS = 60;

    private const SILENCE_KEPT_FOR_SECONDS = 20;

    public function __construct(
        private MerchantAccounts $accounts,
        private BnplEligibility $oldWay,
        private PlansOnPaper $papers,
        private PlanThatStands $check,
    ) {
    }

    public function under(PriceAsked $asked, RoutingOffer $offer, ?GivesPlans $source, int $version): ProviderPlan|ProviderWidget|null
    {
        $context = $asked->context;
        $said = $source === null ? null : $this->saidBy(source: $source, asked: $asked, offer: $offer, version: $version);
        $what = $said ?? $this->papers->under(gateway: $offer->gateway, market: $context->market, currency: $context->currency, amount: (string) $context->amount);

        return $what instanceof ProviderPlan && !$this->check->stands(plan: $what, amount: (string) $context->amount, currency: $context->currency) ? null : $what;
    }

    private function saidBy(GivesPlans $source, PriceAsked $asked, RoutingOffer $offer, int $version): ProviderPlan|ProviderWidget|null
    {
        $account = $offer->accountId === null
            ? $this->oldWay->accountOf(gateway: $offer->gateway, country: $asked->orderCountry)
            : PaymentGatewayAccount::query()->find($offer->accountId);
        if ($account === null) {
            return null;
        }
        if (!$source->asksTheProvider()) {
            return $this->ask(source: $source, asked: $asked, account: $this->accounts->open(account: $account));
        }

        $context = $asked->context;
        $key = 'pay-plan:' . hash('sha256', implode('|', [
            $account->id, $account->credentials_version, $account->updated_at?->getTimestamp(), $context->market, $asked->orderCountry, $context->currency, $context->amount,
            $asked->language, $asked->place, $version,
        ]));
        $kept = Cache::get($key);
        if (is_array($kept)) {
            return $kept === [] ? null : self::planFrom(kept: $kept);
        }

        $answer = $this->ask(source: $source, asked: $asked, account: $this->accounts->open(account: $account));
        if (!$answer instanceof ProviderWidget) {
            Cache::put($key, $answer === null ? [] : self::kept(plan: $answer), $answer === null ? self::SILENCE_KEPT_FOR_SECONDS : self::KEPT_FOR_SECONDS);
        }

        return $answer;
    }

    /** One provider that breaks leaves the page and the others as they are. Its message is not written down: it may repeat what was sent. */
    private function ask(GivesPlans $source, PriceAsked $asked, AccountInUse $account): ProviderPlan|ProviderWidget|null
    {
        try {
            return $source->under(new PriceShown(
                account: $account,
                market: $asked->context->market,
                orderCountry: $asked->orderCountry,
                currency: $asked->context->currency,
                amount: (string) $asked->context->amount,
                language: $asked->language,
                place: $asked->place,
            ));
        } catch (Throwable $failure) {
            Log::warning('A provider gave no plan for a price.', ['gateway' => $source->gateway(), 'failure' => $failure::class]);

            return null;
        }
    }

    /** @return array<string, mixed> */
    private static function kept(ProviderPlan $plan): array
    {
        $row = static fn (PlanPayment $one): array => [$one->amount, $one->dueOn?->format(DATE_ATOM)];

        return [
            'gateway' => $plan->gateway, 'product' => $plan->product, 'currency' => $plan->currency, 'first' => $row($plan->first), 'later' => array_map($row, $plan->later),
            'total' => $plan->total, 'fees' => $plan->fees, 'validUntil' => $plan->validUntil?->format(DATE_ATOM), 'termsUrl' => $plan->termsUrl,
        ];
    }

    /** @param array<string, mixed> $kept */
    private static function planFrom(array $kept): ProviderPlan
    {
        $date = static fn (?string $written): ?DateTimeImmutable => $written === null ? null : new DateTimeImmutable($written);
        $row = static fn (array $one): PlanPayment => new PlanPayment(amount: $one[0], dueOn: $date($one[1]));

        return new ProviderPlan(...[...$kept, 'first' => $row($kept['first']), 'later' => array_map($row, $kept['later']), 'validUntil' => $date($kept['validUntil'])]);
    }
}
