<?php

namespace App\Services\Payments\Kashier;

use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\PaysFrom;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Local\ProviderReply;

/**
 * Asks for money the customer pays outside the shop: an InstaPay QR or request, a request to a mobile wallet, a Basata code. That Kashier says SUCCESS here
 * means the QR, the request or the code was made. It is never money. No PIN and no code sent by SMS is asked for or passed on.
 */
final class AsksWithoutAPage
{
    /** Kashier has this reference already, so what stands under it is asked for and not called a failure. */
    private const MAY_HAVE_BEEN_MADE = ['20909', '20904', '20999'];

    /** Sent to the phone of the customer, who may accept it without coming back. */
    public const REQUEST = 'INITIATE_R2P';

    private const AN_INSTAPAY_ADDRESS = '/^[^\s@]{1,64}@[A-Za-z0-9.\-]{2,64}$/D';

    public function __construct(private readonly KashierClient $kashier)
    {
    }

    public function ask(AccountInUse $account, Attempt $attempt, ExactAmount $amount, KashierFlow $flow, string $returnTo, string $notifyAt): ProviderAnswer
    {
        $asked = match ($flow) {
            KashierFlow::INSTAPAY => $this->instapay(account: $account, from: $attempt->paysFrom),
            KashierFlow::WALLET => $this->wallet(from: $attempt->paysFrom, notifyAt: $notifyAt),
            KashierFlow::BASATA => $this->basata(phone: EgyptianMobile::ofThePayer(attempt: $attempt), returnTo: $returnTo, notifyAt: $notifyAt),
            KashierFlow::PAGE => 'page_is_opened_elsewhere',
        };
        $number = KashierMoney::number(amount: $amount);

        if (is_string($asked) || $number === null) {
            return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_' . (is_string($asked) ? $asked : 'amount_is_written_otherwise'));
        }

        $merchant = KashierAccount::merchantOf(account: $account);
        $reply = $this->kashier->makeOrder(
            account: $account,
            hash: KashierSignature::ofAnOrder(merchant: $merchant, reference: $attempt->id, amount: KashierMoney::text(amount: $amount), currency: $amount->currency, paymentKey: (string) $account->secret(KashierAccount::PAYMENT_KEY)),
            order: [
                ...$asked,
                'interactionSource' => 'ECOMMERCE',
                'order' => ['reference' => $attempt->id, 'amount' => $number, 'currency' => $amount->currency],
                'merchantId' => $merchant,
            ],
        );

        return $this->madeBy(reply: $reply, account: $account, attempt: $attempt, flow: $flow, operation: $asked['apiOperation']);
    }

    /** @return array<string, mixed>|string */
    private function instapay(AccountInUse $account, ?PaysFrom $from): array|string
    {
        $validity = trim((string) $account->secret(KashierAccount::INSTAPAY_VALIDITY));

        if ($validity === '') {
            return 'instapay_validity_missing';
        }
        if ($from === null) {
            return trim((string) $account->secret(KashierAccount::INSTAPAY_QR_AT)) === ''
                ? 'instapay_qr_field_is_not_known'
                : ['apiOperation' => 'GENERATE_QR', 'paymentMethod' => ['type' => 'instapay', 'instapay' => ['validity' => $validity]]];
        }

        return match (true) {
            trim($from->agreedAt) === '' => 'customer_did_not_agree_to_a_request',
            preg_match(self::AN_INSTAPAY_ADDRESS, $from->address) !== 1 => 'instapay_address_is_none',
            default => ['apiOperation' => self::REQUEST, 'paymentMethod' => ['type' => 'instapay', 'instapay' => ['payerAddress' => $from->address, 'validity' => $validity]]],
        };
    }

    /** @return array<string, mixed>|string */
    private function wallet(?PaysFrom $from, string $notifyAt): array|string
    {
        $number = EgyptianMobile::of(number: $from?->address);

        return match (true) {
            $number === null => 'wallet_number_is_none',
            $notifyAt === '' => 'notification_address_missing',
            default => [
                'apiOperation' => self::REQUEST,
                'paymentMethod' => ['type' => 'wallet'],
                'customer' => ['mobilePhone' => $number],
                'reconciliation' => ['webhookUrl' => $notifyAt],
            ],
        };
    }

    /** @return array<string, mixed>|string */
    private function basata(?string $phone, string $returnTo, string $notifyAt): array|string
    {
        return match (true) {
            $phone === null => 'customer_phone_missing',
            $notifyAt === '' => 'notification_address_missing',
            default => [
                'apiOperation' => 'GENERATE_CODE',
                'paymentMethod' => ['type' => 'BASATA', 'basata' => ['mobileNumber' => $phone]],
                'reconciliation' => ['webhookUrl' => $notifyAt, 'merchantRedirect' => $returnTo],
            ],
        };
    }

    private function madeBy(ProviderReply $reply, AccountInUse $account, Attempt $attempt, KashierFlow $flow, string $operation): ProviderAnswer
    {
        $code = $reply->text('response.transactionResponseCode');
        $said = $code === '' ? $reply->said(strtolower($operation)) : 'code_' . $code;
        $keep = [KashierFlow::KEPT => $flow->value, KashierFlow::KEPT_OPERATION => $operation];

        if (!$reply->isGood() || $reply->text('status') !== 'SUCCESS') {
            $isRefused = ($reply->isTurnedDown() || ($reply->isGood() && $reply->text('status') === 'FAILURE')) && !in_array($code, self::MAY_HAVE_BEEN_MADE, true);

            return new ProviderAnswer(state: $isRefused ? PaymentState::FAILED : PaymentState::UNKNOWN, said: $said, keep: $keep);
        }

        $shown = $this->shownBy(reply: $reply, account: $account, operation: $operation);

        return new ProviderAnswer(
            state: PaymentState::WAITING,
            reference: ($reply->text('response.order.systemOrderId') ?: $reply->text('response.orderId')) ?: null,
            units: KashierMoney::unitsIn(said: $reply, path: 'response.order.amount'),
            currency: strtoupper($reply->text('response.order.currency')) ?: null,
            externalMerchant: $reply->text('response.merchantId') ?: null,
            ourReference: ($reply->text('response.order.reference') ?: $reply->text('response.merchantOrderId')) ?: null,
            said: $shown === null ? 'made_and_cannot_be_shown' : strtolower($operation),
            keep: $keep,
            shown: $shown,
        );
    }

    /** Null where the answer does not carry what the customer would pay with. */
    private function shownBy(ProviderReply $reply, AccountInUse $account, string $operation): ?ShownToPay
    {
        $qr = $operation === 'GENERATE_QR' ? $reply->text((string) $account->secret(KashierAccount::INSTAPAY_QR_AT)) : '';
        $code = $operation === 'GENERATE_CODE' ? $reply->text('response.paymentMethod.basata.referenceCode') : '';

        return match (true) {
            $operation === self::REQUEST => new ShownToPay(as: ShownToPay::REQUEST_SENT),
            $qr !== '' => new ShownToPay(as: ShownToPay::QR, text: $qr),
            $code !== '' => new ShownToPay(as: ShownToPay::CODE, text: $code, endsAt: $reply->text('response.paymentMethod.basata.expireAt') ?: null, programme: 'basata'),
            default => null,
        };
    }
}
