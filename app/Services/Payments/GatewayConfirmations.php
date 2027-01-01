<?php

namespace App\Services\Payments;

use App\Models\PaymentRequest;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\Engine\EngineTables;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * What a gateway's confirmation may settle.
 *
 * A confirmation reaches the shop as a request, which means it can reach the shop again: the address a customer is returned to
 * carries it, and a notification is delivered more than once. Two questions are asked of every one of them here.
 *
 * IS IT THIS PAYMENT'S? The gateway signs the amount and the currency it took. A confirmation whose amount or currency is not
 * the payment's belongs to another payment, whatever the request says, and settles nothing. A currency that either side does not
 * name is nobody's: two blanks are not the same currency. This needs no table and holds from the moment the code is deployed.
 *
 * HAS IT BEEN USED? One transaction of a gateway settles one payment. The reference the gateway gives its own transaction is
 * written in a register under a unique key over the gateway and that reference, inside the same transaction as the settlement.
 * Until the register's migration has run there is no such table and this question is not asked, which is said out loud rather
 * than assumed: a shop that has the code and not the table is where it was before, minus the amount check.
 *
 * HOW MANY MINOR UNITS ARE IN ONE. A gateway states its amount in the currency's smallest coin, so this comparison has to
 * convert the stored amount into the same coin, and it did that by multiplying by 100 -- the riyal's answer and not the dinar's.
 * {@see CurrencyMinorUnit} is the one authority the outgoing CHARGE reads as well, so the amount asked for and the amount checked
 * cannot disagree about the unit. It ships answering 100 for every currency, which is this comparison unchanged.
 */
class GatewayConfirmations
{
    public const TABLE = 'gateway_confirmations';

    public function __construct(private readonly PaymentRequest $payments)
    {
    }

    /**
     * The payment this confirmation settles, or null when it settles none.
     *
     * @param string $gateway the key the shop stores a gateway's settings and payments under
     * @param string $reference what the gateway calls this transaction of its own
     * @param numeric-string|int|float $minorUnits the amount the gateway says it took, in the currency's smallest unit
     */
    public function thePaymentItSettles(string $gateway, string $paymentId, string $reference, mixed $minorUnits, string $currency): ?PaymentRequest
    {
        $payment = $this->payments->newQuery()->where('id', $paymentId)->where('is_paid', 0)->first();

        if ($payment === null || $payment->payment_method !== $gateway) {
            return null;
        }

        if (!$this->isTheAmountOf(payment: $payment, minorUnits: $minorUnits, currency: $currency)) {
            Log::critical('gateway.confirmation_for_another_amount', ['gateway' => $gateway, 'payment' => $paymentId, 'reference' => $reference]);

            return null;
        }

        return $payment;
    }

    /**
     * Writes down that this transaction of the gateway settled this payment. False when the gateway's reference is already in
     * the register: the confirmation has settled a payment before and settles no second one.
     *
     * Call inside the transaction that settles, so that a settlement which does not finish takes its entry with it.
     *
     * Where the provider numbers its payments inside one merchant, `environment` and `merchant` say which one, and the same number of another merchant is
     * another payment (docs/payments/PROGRAM.md, rule 8). A row that names no merchant holds its number for all of them, whichever of the two came first.
     */
    public function hold(string $gateway, string $reference, string $paymentId, string $environment = '', string $merchant = ''): bool
    {
        if (!Schema::hasTable(self::TABLE)) {
            return true;
        }

        $key = ['gateway' => $gateway, 'reference' => $reference];
        $scope = $merchant === '' ? [] : ['environment' => $environment, 'merchant' => $merchant];
        $held = DB::table(self::TABLE)->insertOrIgnore($key + ['payment_request_id' => $paymentId, 'created_at' => now()] + $scope) === 1;

        if ($held && $this->isHeldInAnotherScope(key: $key, isScoped: $scope !== [])) {
            DB::table(self::TABLE)->where($key + ['payment_request_id' => $paymentId])->delete();
            $held = false;
        }

        if (!$held) {
            Log::critical('gateway.confirmation_presented_again', ['gateway' => $gateway, 'reference' => $reference, 'payment' => $paymentId]);
        }

        return $held;
    }

    /**
     * Has another merchant given this number as well? Asked under a lock and after `hold()`, so of two that are settled at the same moment the later one is told
     * of the earlier.
     */
    public function isHeldByAnotherMerchantToo(string $gateway, string $reference, string $paymentId): bool
    {
        return Schema::hasTable(self::TABLE)
            && DB::table(self::TABLE)->where(['gateway' => $gateway, 'reference' => $reference])->lockForUpdate()->pluck('payment_request_id')->contains(static fn (mixed $one): bool => (string) $one !== $paymentId);
    }

    /**
     * Does a row the unique key lets pass stand against it: one that names no merchant, or, for a confirmation that names none, any at all?
     *
     * @param array{gateway: string, reference: string} $key
     */
    private function isHeldInAnotherScope(array $key, bool $isScoped): bool
    {
        if (!app(EngineTables::class)->hasColumn(self::TABLE, 'merchant')) {
            return false;
        }

        return DB::table(self::TABLE)->where($key)->where('merchant', $isScoped ? '=' : '<>', '')->exists();
    }

    /** @param numeric-string|int|float $minorUnits */
    private function isTheAmountOf(PaymentRequest $payment, mixed $minorUnits, string $currency): bool
    {
        $taken = trim($currency);
        if (!is_numeric($minorUnits) || $taken === '' || strcasecmp($taken, trim((string) $payment->currency_code)) !== 0) {
            return false;
        }

        // The stored amount is converted by the one authority the CHARGE goes through, so a payment started in a currency whose
        // smallest coin is a thousandth is checked against the figure that currency was actually charged in. While that switch is off
        // this is `(int) round($amount * 100)`, which is what it has always been.
        return (int) round((float) $minorUnits)
            === (int) CurrencyMinorUnit::of(amount: $payment->payment_amount, currencyCode: $payment->currency_code);
    }
}
