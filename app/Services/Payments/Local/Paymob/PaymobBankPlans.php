<?php

namespace App\Services\Payments\Local\Paymob;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Local\ProviderReply;
use Illuminate\Support\Str;

/**
 * The instalments of banks at one account of Paymob in Egypt: what its widget needs, and the same plans asked for by the server.
 *
 * The widget is documented ("Affordability widget", 23 August 2026, read 1 January 2027). The address the server asks is not: it is the one the published
 * widget itself asks (npm `paymob-widget` 1.0.5, `main.js`). Where it does not answer as it did there, no plan is confirmed and none is sent on.
 */
final class PaymobBankPlans
{
    /** One version and its fingerprint, never `latest`: this runs on the pages of the shop. */
    private const SCRIPT = 'https://cdn.jsdelivr.net/npm/paymob-widget@1.0.5/main.js';

    private const INTEGRITY = 'sha384-bsa03AH2+lAd0DShf+V7MD3Yj6Kf81iBmnHmc2riOG1sQjH9syGE5H+tAsUsk1SZ';

    /** Nobody answered, which is not a no. */
    public const NOT_CONFIRMED = 'plan_not_confirmed';

    public function __construct(private readonly PaymobClient $paymob)
    {
    }

    /**
     * What a page gives `new PaymobWidget()`, all of it public. Null where this account has no number for bank instalments in this currency: the widget
     * would otherwise take the newest number of the merchant by itself.
     *
     * @return array{script: string, integrity: string, type: string, name: string, options: array{publicKey: string, integrationId: int, amount: int, currency: string, customerCanSelect: bool}}|null
     */
    public function widget(AccountInUse $account, ExactAmount $amount, bool $customerCanSelect): ?array
    {
        $number = $this->numberOn(account: $account, currency: $amount->currency);
        $publicKey = (string) $account->secret('public_key');

        return $number === null || $publicKey === '' || $amount->units < 1 ? null : [
            'script' => self::SCRIPT,
            'integrity' => self::INTEGRITY,
            'type' => 'module',
            'name' => 'PaymobWidget',
            'options' => ['publicKey' => $publicKey, 'integrationId' => $number, 'amount' => $amount->units, 'currency' => $amount->currency, 'customerCanSelect' => $customerCanSelect],
        ];
    }

    /** @return list<PaymobBankPlan>|null null where Paymob was not asked or did not answer, which is not the same as having none */
    public function of(AccountInUse $account, ExactAmount $amount): ?array
    {
        $number = $this->numberOn(account: $account, currency: $amount->currency);

        if ($number === null || $amount->units < 1) {
            return null;
        }

        $reply = $this->paymob->bankPlans(
            region: PaymobRegion::EGYPT,
            publicKey: (string) $account->secret('public_key'),
            integration: $number,
            units: $amount->units,
            currency: $amount->currency,
        );
        $banks = $reply->field('data') ?? $reply->all();

        return $reply->isGood() && is_array($banks) ? self::read(banks: $banks) : null;
    }

    /** In one word why this plan cannot be sent on with this amount, null where the account gives it out now and at the bank it was chosen of. */
    public function whyNot(AccountInUse $account, ExactAmount $amount, string $plan, ?string $bank): ?string
    {
        $plans = $this->of(account: $account, amount: $amount);
        $found = array_filter($plans ?? [], static fn (PaymobBankPlan $one): bool => $one->id === $plan && in_array($bank, [null, $one->bank], true));

        return match (true) {
            $plans === null => self::NOT_CONFIRMED,
            $found === [] => 'plan_not_given_for_this_amount',
            default => null,
        };
    }

    private function numberOn(AccountInUse $account, string $currency): ?int
    {
        return $account->region === PaymobRegion::EGYPT->value ? PaymobNumbers::of(account: $account, way: PaymobWay::BANK_INSTALMENTS, currency: $currency) : null;
    }

    /**
     * @param array<array-key, mixed> $banks
     *
     * @return list<PaymobBankPlan>
     */
    private static function read(array $banks): array
    {
        $plans = [];

        foreach ($banks as $bank) {
            $name = is_array($bank) && is_string($bank['bank_name'] ?? null) ? Str::slug($bank['bank_name'], '_') : '';

            foreach ($name !== '' && is_array($bank['installment_plans'] ?? null) ? $bank['installment_plans'] : [] as $plan) {
                $said = ProviderReply::holding(fields: is_array($plan) ? $plan : []);
                // The number goes to Paymob as a whole number, and a plan without its months or its payment is none that anybody could have chosen.
                if ($said->whole('id') !== null && $said->whole('tenure') !== null && $said->whole('installment_amount') !== null) {
                    $plans[] = new PaymobBankPlan(
                        id: $said->text('id'),
                        bank: $name,
                        months: $said->whole('tenure'),
                        monthly: $said->whole('installment_amount'),
                        interestRate: $said->text('interest_rate') === '' ? null : $said->text('interest_rate'),
                        fees: self::feesOf(said: $said),
                    );
                }
            }
        }

        return $plans;
    }

    private static function feesOf(ProviderReply $said): ?int
    {
        $fees = array_filter([$said->whole('purchase_fees'), $said->whole('convenience_fees')], is_int(...));

        return $fees === [] ? null : array_sum($fees);
    }
}
