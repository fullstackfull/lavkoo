<?php

namespace App\Services\Payments\Local\Paymob;

use App\Models\PaymentRequest;
use App\Services\Payments\Bnpl\BnplPurchase;
use App\Services\Payments\Bnpl\BnplPurchaseReader;
use App\Services\Payments\Bnpl\BnplStoredPayment;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\HookOfASettledPayment;
use Illuminate\Support\Str;

/**
 * Reads the purchase from the stored payment: the basket the way its order will be written ({@see BnplPurchaseReader}), and the payer the payment names.
 *
 * Nothing is made up. A field Paymob requires and the customer never gave stops the payment before it is sent, and the customer is asked for it.
 */
final class PurchaseOfAPayment implements TellsWhatIsPaidFor
{
    private const NAME_LENGTH = 50;

    public function __construct(private readonly BnplPurchaseReader $baskets)
    {
    }

    public function of(Attempt $attempt, ExactAmount $amount): PaymobPurchase|string
    {
        $payment = PaymentRequest::query()->find($attempt->paymentRequestId);

        if ($payment === null) {
            return 'payment_not_found';
        }

        $payer = json_decode((string) $payment->payer_information, true) ?: [];
        $name = Str::squish((string) ($payer['name'] ?? ''));
        $email = trim((string) ($payer['email'] ?? ''));
        $phone = trim((string) ($payer['phone'] ?? ''));

        $missing = match (true) {
            $name === '' => 'customer_name_missing',
            filter_var($email, FILTER_VALIDATE_EMAIL) === false => 'customer_email_missing',
            preg_match('/\d{6,}/', preg_replace('/\D+/', '', $phone)) !== 1 => 'customer_phone_missing',
            default => null,
        };

        if ($missing !== null) {
            return $missing;
        }

        $lines = $this->linesOf(payment: $payment, amount: $amount);

        return is_string($lines) ? $lines : new PaymobPurchase(
            lines: $lines,
            firstName: Str::limit(Str::before($name, ' '), self::NAME_LENGTH, ''),
            // Somebody who gave one name is known by that one.
            lastName: Str::limit(Str::contains($name, ' ') ? Str::after($name, ' ') : $name, self::NAME_LENGTH, ''),
            email: $email,
            phone: $phone,
        );
    }

    /** @return list<array{name: string, amount: int, description: string, quantity: int}>|string */
    private function linesOf(PaymentRequest $payment, ExactAmount $amount): array|string
    {
        // A wallet that is filled or an edited order that still owes has no basket: it is one line, which is the payment itself.
        if ($payment->success_hook !== HookOfASettledPayment::WRITES_THE_ORDERS) {
            return PaymobLines::ofOnePayment(name: translate('payment'), amount: $amount);
        }

        $purchase = $this->baskets->of(payment: $payment, asked: new BnplStoredPayment($payment));

        if (!$purchase instanceof BnplPurchase) {
            return $purchase;
        }

        try {
            return PaymobLines::ofABasket(lines: $purchase->lines, amount: $amount, tax: translate('tax'), rest: translate('delivery_and_other_charges'));
        } catch (AmountNotExact) {
            return 'lines_not_exact';
        }
    }
}
