<?php

namespace App\Services\Refund;

use App\Events\DigitalProductOtpVerificationEvent;
use App\Models\Order;
use App\Services\Identity\OneTimeCodeResendInterval;
use App\Services\Platform\Policy;
use App\Utils\SMSModule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * What a guest shows to call their order off or to send something of it back: a code that went to the phone and the e-mail the order was placed with.
 *
 * The number of an order and a phone let anybody follow it, and no more than that. The code is good for some minutes and a few tries, and opens that one order for half
 * an hour. An order of an account is not opened this way: its owner signs in.
 */
final class GuestOrderKey
{
    /** The name of the switch on the page of operating rules. */
    public const RULE = 'guests_may_call_off_and_send_back';

    public const SENT = 'sent';

    public const WAIT = 'wait';

    public const NOT_SENT = 'not_sent';

    private const CODE_IS_GOOD_FOR = 600;

    private const KEY_IS_GOOD_FOR = 1800;

    private const TRIES = 5;

    private const CODES_IN_AN_HOUR = 5;

    public function __construct(private readonly OneTimeCodeResendInterval $interval)
    {
    }

    public static function isOffered(?Order $order = null): bool
    {
        return (bool) app(Policy::class)->get(self::RULE) && ($order === null || ((bool) $order->is_guest && $order->order_type === 'default_type'));
    }

    /** @return self::SENT|self::WAIT|self::NOT_SENT */
    public function send(Order $order): string
    {
        $contact = $this->contactOf($order);
        if (!self::isOffered($order) || ($contact['phone'] === null && $contact['email'] === null)) {
            return self::NOT_SENT;
        }
        if (Cache::has($this->nameOf('wait', $order)) || !RateLimiter::attempt($this->nameOf('hour', $order), self::CODES_IN_AN_HOUR, static fn (): bool => true, 3600)) {
            return self::WAIT;
        }

        $code = (string) random_int(100000, 999999);
        if (!$this->isDelivered(contact: $contact, code: $code)) {
            return self::NOT_SENT;
        }
        Cache::put($this->nameOf('code', $order), Hash::make($code), self::CODE_IS_GOOD_FOR);
        Cache::put($this->nameOf('tries', $order), 0, self::CODE_IS_GOOD_FOR);
        if (($seconds = $this->interval->seconds()) > 0) {
            Cache::put($this->nameOf('wait', $order), true, $seconds);
        }

        return self::SENT;
    }

    /** The key of the order for the right code, once. Too many wrong ones end it, and another has to be asked for. */
    public function openWith(Order $order, string $code): ?string
    {
        $kept = Cache::get($this->nameOf('code', $order));
        if (!self::isOffered($order) || $kept === null || Cache::increment($this->nameOf('tries', $order)) > self::TRIES || !Hash::check($code, $kept)) {
            return null;
        }

        $key = Cache::pull($this->nameOf('code', $order)) === null ? null : Str::random(48);
        if ($key !== null) {
            Cache::put($this->nameOf('key', $order), hash('sha256', $key), self::KEY_IS_GOOD_FOR);
        }

        return $key;
    }

    public function opens(Order $order, mixed $key): bool
    {
        $kept = Cache::get($this->nameOf('key', $order));

        return self::isOffered($order) && is_string($key) && is_string($kept) && hash_equals($kept, hash('sha256', $key));
    }

    /** Where the code goes, with the middle left out. @return list<string> */
    public function whereItGoes(Order $order): array
    {
        $contact = $this->contactOf($order);

        return array_values(array_filter([
            $contact['phone'] === null ? null : '••••' . substr($contact['phone'], -3),
            $contact['email'] === null ? null : Str::mask($contact['email'], '•', 1, max(1, strpos($contact['email'], '@') - 1)),
        ]));
    }

    /** @return array{name: ?string, phone: ?string, email: ?string} */
    private function contactOf(Order $order): array
    {
        $address = (object) ($order->shipping_address_data ?: $order->billing_address_data ?: []);
        $said = static fn (string $name): ?string => is_string($address->{$name} ?? null) && trim($address->{$name}) !== '' ? trim($address->{$name}) : null;

        return ['name' => $said('contact_person_name'), 'phone' => $said('phone'), 'email' => str_contains($said('email') ?? '', '@') ? $said('email') : null];
    }

    /** @param array{name: ?string, phone: ?string, email: ?string} $contact */
    private function isDelivered(array $contact, string $code): bool
    {
        $isTexted = $contact['phone'] !== null && SMSModule::sendCentralizedSMS($contact['phone'], $code) === 'success';
        $isMailed = $contact['email'] !== null && $this->mailGoesOut();
        if ($isMailed) {
            event(new DigitalProductOtpVerificationEvent(email: $contact['email'], data: [
                'userName' => $contact['name'], 'userType' => 'customer', 'templateName' => 'digital-product-otp',
                'subject' => translate('verification_code'), 'title' => translate('verification_code'), 'verificationCode' => $code,
            ]));
        }

        return $isTexted || $isMailed;
    }

    private function mailGoesOut(): bool
    {
        return (getWebConfig(name: 'mail_config')['status'] ?? 0) == 1 || (getWebConfig(name: 'mail_config_sendgrid')['status'] ?? 0) == 1;
    }

    private function nameOf(string $what, Order $order): string
    {
        return "guest-order-{$what}:{$order->id}";
    }
}
