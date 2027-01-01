<?php

namespace App\Services\Payments\Fawry;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Local\ProviderReply;
use Brick\Math\BigDecimal;

/**
 * The instalments of banks a merchant has at Fawry, read and nothing more ("Bank Installments", read 1 January 2027). They cannot be paid through here: the
 * documented call wants the customer's card on our server. Whether a card belongs to a plan is for Fawry to say, for the same reason.
 */
final class FawryBankPlans
{
    public function __construct(private readonly FawryClient $fawry)
    {
    }

    /**
     * Those an order of this amount could have today. A plan that is for certain goods alone is left out, because whose goods it names is known to Fawry.
     *
     * @return list<FawryBankPlan>|null null where nothing could be read, an empty answer included; an empty list where none of its plans fits
     */
    public function of(AccountInUse $account, ExactAmount $amount): ?array
    {
        if ($amount->currency !== FawryConnector::CURRENCY || (string) $account->secret('merchant_code') === '') {
            return null;
        }

        $reply = $this->fawry->bankPlans(account: $account);

        if (!$reply->isGood()) {
            return null;
        }

        // The page speaks of plans and shows one alone.
        $listed = $reply->field('installmentPlan') !== null ? [$reply->all()] : $reply->all();
        $plans = [];

        foreach ($listed as $one) {
            $said = is_array($one) ? ProviderReply::holding(fields: $one) : null;
            $plan = $said !== null && self::isOpenTo(said: $said, amount: $amount) ? self::read(said: $said) : null;
            $plans = $plan === null ? $plans : [...$plans, $plan];
        }

        return $plans;
    }

    /** What is not said closes a plan: one shown by mistake is a promise the customer finds broken at the end. */
    private static function isOpenTo(ProviderReply $said, ExactAmount $amount): bool
    {
        $now = now()->getTimestampMs();
        $least = self::pounds(said: $said, name: 'minAmount');
        $greatest = self::pounds(said: $said, name: 'maxAmount');
        $from = $said->whole('installmentPlan.startDate');
        $until = $said->whole('installmentPlan.endDate');

        return $said->text('installmentPlan.status.code') === 'ACTIVE'
            && $said->flag('installmentPlan.online') === true
            && $said->text('applyTo') === 'ANY_PRODUCT'
            && array_filter(array_map($said->field(...), ['products', 'productsCodes', 'variants', 'categories'])) === []
            && $least !== null && $least->isLessThanOrEqualTo($amount->amount)
            && $greatest !== null && $greatest->isGreaterThanOrEqualTo($amount->amount)
            && $from !== null && $from <= $now
            && $until !== null && $until > $now;
    }

    private static function pounds(ProviderReply $said, string $name): ?BigDecimal
    {
        $written = $said->text('installmentPlan.' . $name);

        return preg_match('/^\d+(\.\d+)?$/', $written) === 1 ? BigDecimal::of($written) : null;
    }

    private static function read(ProviderReply $said): ?FawryBankPlan
    {
        $text = static fn (string $path): string => $said->text('installmentPlan.' . $path);
        $months = $said->whole('installmentPlan.noOfMonths');

        return $text('id') === '' || $text('accountType.bank.code') === '' || $months === null || $months < 1 ? null : new FawryBankPlan(
            id: $text('id'),
            bank: $text('accountType.bank.code'),
            bankInArabic: $text('accountType.bank.nameAr'),
            bankInEnglish: $text('accountType.bank.nameEn'),
            cards: $text('accountType.nameEn'),
            months: $months,
            rate: $text('rate') === '' ? null : $text('rate'),
        );
    }
}
