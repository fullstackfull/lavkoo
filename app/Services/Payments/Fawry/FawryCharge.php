<?php

namespace App\Services\Payments\Fawry;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Local\Paymob\PaymobPurchase;
use App\Services\Payments\Local\Paymob\TellsWhatIsPaidFor;
use Carbon\CarbonImmutable;

/**
 * What Fawry is told of a payment: the fields its pages require and, of the optional ones, the end and the address for its notification. The name of the
 * customer and their number in the shop are optional and are not sent.
 */
final class FawryCharge
{
    private const EGYPTIAN_MOBILE = '/^(?:0020|20)?0?(1\d{9})$/D';

    public function __construct(private readonly TellsWhatIsPaidFor $purchases, private readonly KnowsTheHold $holds)
    {
    }

    /** The purchase, or in one word why it cannot be shown to Fawry. */
    public function purchaseOf(Attempt $attempt, ExactAmount $amount): PaymobPurchase|string
    {
        $purchase = $this->purchases->of(attempt: $attempt, amount: $amount);

        return match (true) {
            is_string($purchase) => $purchase,
            $purchase->units() !== $amount->units => 'lines_do_not_add_up',
            self::mobileOf(phone: $purchase->phone) === null => 'customer_phone_not_egyptian',
            default => $purchase,
        };
    }

    /**
     * When this payment ends: after the minutes the account names, and never after the goods are let go of. Null where neither is said, and the time Fawry
     * keeps for the merchant counts.
     */
    public function endOf(AccountInUse $account, Attempt $attempt): ?CarbonImmutable
    {
        $minutes = (string) $account->secret('number_valid_minutes');
        $ends = array_filter([
            ctype_digit($minutes) && (int) $minutes > 0 ? CarbonImmutable::now()->addMinutes((int) $minutes) : null,
            $this->holds->until(attempt: $attempt),
        ]);

        return $ends === [] ? null : min($ends);
    }

    /** @return array<string, mixed> for a number, a wallet or the app */
    public function askedByTheServer(AccountInUse $account, Attempt $attempt, FawryWay $way, PaymobPurchase $purchase, ?CarbonImmutable $end, string $notifyAt): array
    {
        $merchant = (string) $account->secret('merchant_code');
        $reference = FawryReference::of(attemptId: $attempt->id);
        $amount = self::text(units: $purchase->units());
        // The example of the wallet writes figures, the two others write text.
        $written = static fn (string $figure): string|float => $way === FawryWay::WALLET ? (float) $figure : $figure;
        // With a number the wallet is asked to pay, without one Fawry answers with a picture. It goes into this one call and is kept nowhere.
        $wallet = $attempt->paysFrom === null ? [] : ['debitMobileWalletNo' => (string) self::mobileOf(phone: $attempt->paysFrom->address)];

        return [
            'merchantCode' => $merchant,
            'merchantRefNum' => $reference,
            'customerMobile' => self::mobileOf(phone: $purchase->phone),
            'customerEmail' => $purchase->email,
            'paymentMethod' => $way->value,
            'amount' => $written($amount),
            'currencyCode' => FawryConnector::CURRENCY,
            'description' => translate('payment'),
            'language' => self::language(),
            'chargeItems' => array_map(static fn (array $line): array => [...$line, 'price' => $written($line['price'])], self::linesOf(purchase: $purchase)),
            'signature' => FawrySignature::of((string) $account->secret('secure_key'), $merchant, $reference, $way->value, $amount, ...array_values($wallet)),
            ...$wallet,
            ...self::endAndNotice(end: $end, notifyAt: $notifyAt),
        ];
    }

    /** @return array<string, mixed> for a page of Fawry on which this way is the only one */
    public function paidOnItsPage(AccountInUse $account, Attempt $attempt, FawryWay $way, PaymobPurchase $purchase, ?CarbonImmutable $end, string $returnTo, string $notifyAt): array
    {
        $merchant = (string) $account->secret('merchant_code');
        $reference = FawryReference::of(attemptId: $attempt->id);
        $lines = self::linesOf(purchase: $purchase);

        return [
            'merchantCode' => $merchant,
            'merchantRefNum' => $reference,
            'customerMobile' => self::mobileOf(phone: $purchase->phone),
            'customerEmail' => $purchase->email,
            'language' => self::language(),
            'chargeItems' => array_map(static fn (array $line): array => [...$line, 'price' => (float) $line['price'], 'quantity' => (int) $line['quantity']], $lines),
            'paymentMethod' => $way->value,
            'returnUrl' => $returnTo,
            // Kept by Fawry, a card would be one this shop answers for; held by the bank, its money would wait for a step the engine does not take.
            'saveCardInfo' => false,
            'authCaptureModePayment' => false,
            'signature' => FawrySignature::ofAPage((string) $account->secret('secure_key'), merchant: $merchant, reference: $reference, returnTo: $returnTo, lines: $lines),
            ...self::endAndNotice(end: $end, notifyAt: $notifyAt),
        ];
    }

    public static function language(): string
    {
        return getLanguageCode(country_code: app()->getLocale()) === 'ar' ? 'ar-eg' : 'en-gb';
    }

    /** Pounds with two places, the only form Fawry signs. */
    public static function text(int $units): string
    {
        return sprintf('%d.%02d', intdiv($units, 100), $units % 100);
    }

    /** @return list<array{itemId: string, description: string, price: string, quantity: string}> */
    private static function linesOf(PaymobPurchase $purchase): array
    {
        return array_map(static fn (array $line, int $position): array => [
            // Numbered with the same length, so that sorted as text they stay in this order.
            'itemId' => sprintf('%04d', $position + 1),
            'description' => $line['name'],
            'price' => self::text(units: $line['amount']),
            'quantity' => (string) $line['quantity'],
        ], $purchase->lines, array_keys($purchase->lines));
    }

    /** @return array<string, string> */
    private static function endAndNotice(?CarbonImmutable $end, string $notifyAt): array
    {
        return array_filter(['paymentExpiry' => $end === null ? '' : (string) $end->getTimestampMs(), 'orderWebHookUrl' => $notifyAt], static fn (string $one): bool => $one !== '');
    }

    public static function mobileOf(string $phone): ?string
    {
        return preg_match(self::EGYPTIAN_MOBILE, (string) preg_replace('/\D+/', '', $phone), $found) === 1 ? '0' . $found[1] : null;
    }
}
