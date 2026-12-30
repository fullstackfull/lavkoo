<?php

namespace App\Services\Payments;

use App\Models\PaymentRequest;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * What a gateway knows the attempts to pay one payment by, kept with the payment when each is started. A customer who comes back brings it along; one who
 * closed the page does not, and without it the gateway cannot be asked.
 */
final class GatewayReferencesOfAPayment
{
    public const KEPT_WITH_A_PAYMENT_AS = 'gateway_references';

    /** A customer tries again a few times, and an address that is opened over and over does not fill the row. */
    private const MOST = 10;

    /** Never stops a payment from starting. */
    public static function keep(PaymentRequest $payment, string $reference): void
    {
        if ($reference === '') {
            return;
        }

        try {
            DB::transaction(static function () use ($payment, $reference): void {
                $row = PaymentRequest::query()->whereKey($payment->id)->lockForUpdate()->first(['id', 'additional_data']);
                $kept = json_decode((string) $row?->additional_data, true);
                $references = self::of(payment: $row);
                if (!is_array($kept) || in_array($reference, $references, true)) {
                    return;
                }

                PaymentRequest::query()->whereKey($payment->id)->update([
                    'additional_data' => json_encode([self::KEPT_WITH_A_PAYMENT_AS => array_slice([$reference, ...$references], 0, self::MOST)] + $kept),
                ]);
            });
        } catch (Throwable $failure) {
            report($failure);
        }
    }

    /** @return list<string> the latest attempt first */
    public static function of(?PaymentRequest $payment): array
    {
        $kept = json_decode((string) $payment?->additional_data, true)[self::KEPT_WITH_A_PAYMENT_AS] ?? [];

        return array_values(array_filter((array) $kept, is_string(...)));
    }

    /**
     * Asks about one attempt after the other until one was paid, or until the gateway says it took money without saying rightly for what.
     *
     * @param Closure(string): GatewayTransactionState $ask
     * @param string|null $otherwise what is asked about where no attempt was kept
     */
    public static function theOneThatWasPaid(PaymentRequest $payment, Closure $ask, ?string $otherwise = null): GatewayTransactionState
    {
        $said = GatewayTransactionState::unknown();
        foreach (self::of(payment: $payment) ?: array_filter([$otherwise]) as $reference) {
            $said = $ask($reference);
            if ($said->isPaid() || $said->saysTaken) {
                return $said;
            }
        }

        return $said;
    }
}
