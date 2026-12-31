<?php

namespace App\Services\Payments;

use App\Models\User;
use App\Services\Notification\MessageLanguage;
use App\Services\Notification\PartForAndroid;
use App\Services\Storefront\PaymentStorefront;
use App\Traits\PushNotificationTrait;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Writes to a customer whose money was taken and whose order is not there: that the money arrived, that a person looks at the order, and that there is
 * nothing to pay again. By e-mail and, for a customer with an account, to the phone. In the storefront and the language the payment was made in.
 */
final class TellsAPayerTheirOrderIsLookedAt
{
    use PushNotificationTrait;

    /** @return bool whether it reached at least one address */
    public function tell(mixed $payment): bool
    {
        return (bool) PaymentStorefront::ofThePayment(payment: $payment, callback: function () use ($payment): bool {
            $holder = $this->accountOf(payment: $payment);
            $email = $holder?->email ?: $this->emailTypedAtTheCheckout(payment: $payment);

            return app(MessageLanguage::class)->asTheRecipientReads(userType: 'customer', sentTo: (string) $email, callback: function () use ($payment, $holder, $email): bool {
                $subject = translate('we_received_your_payment_and_are_checking_your_order');
                $body = str_replace(
                    ':amount',
                    amountWithCode($payment['payment_amount'], $payment['currency_code']),
                    translate('we_received_your_payment_of_:amount_but_your_order_is_not_complete_yet_our_team_is_checking_it_and_will_contact_you_you_do_not_need_to_pay_again'),
                );
                $isMailed = $this->mail(to: (string) $email, subject: $subject, body: $body);

                return $this->push(to: (string) $this->phoneOfACustomer(customer: $holder), subject: $subject, body: $body) || $isMailed;
            });
        });
    }

    /** Never the account behind a guest's number: that number is a guest's id, and an account under the same one is another person's. */
    private function accountOf(mixed $payment): ?User
    {
        $kept = json_decode((string) $payment['additional_data'], true) ?: [];

        return (int) ($kept['is_guest'] ?? 0) === 0 && !empty($kept['customer_id']) ? User::query()->find($kept['customer_id']) : null;
    }

    private function emailTypedAtTheCheckout(mixed $payment): ?string
    {
        $kept = json_decode((string) $payment['additional_data'], true) ?: [];

        return ($kept['new_customer_info']['email'] ?? null) ?: (json_decode((string) $payment['payer_information'], true)['email'] ?? null);
    }

    private function mail(string $to, string $subject, string $body): bool
    {
        $isMailOn = (int) (getWebConfig(name: 'mail_config')['status'] ?? 0) === 1 || (int) (getWebConfig(name: 'mail_config_sendgrid')['status'] ?? 0) === 1;
        if (!$isMailOn || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        try {
            Mail::send('email-templates.customer-message', ['subject' => $subject, 'body' => $body], static fn ($message) => $message->to($to)->subject($subject));

            return true;
        } catch (Throwable $failure) {
            report($failure);

            return false;
        }
    }

    private function push(string $to, string $subject, string $body): bool
    {
        if ($to === '') {
            return false;
        }

        try {
            // A type an installed app does not know opens its list of notifications.
            $answer = $this->sendPushNotificationToDevice(fcmToken: $to, data: ['title' => $subject, 'description' => $body, 'image' => '', 'type' => 'payment', PartForAndroid::NAMED_BY => PartForAndroid::ORDERS]);

            // The push service names a message it took, and writes an error where it took none.
            return is_string($answer) && isset(json_decode($answer, true)['name']);
        } catch (Throwable $failure) {
            report($failure);

            return false;
        }
    }
}
