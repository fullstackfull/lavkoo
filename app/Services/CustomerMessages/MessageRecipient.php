<?php

namespace App\Services\CustomerMessages;

use App\Models\CustomerMessage;
use App\Models\Order;
use App\Models\User;
use App\Services\Marketing\MarketingConsent;
use App\Services\Notification\NewsletterMarkets;

/** Where a person can be reached now, read when a message leaves. */
final readonly class MessageRecipient
{
    public function __construct(
        public ?int $customerId,
        public ?string $name,
        public ?string $email,
        public ?string $phone,
        public ?string $pushToken,
        public ?string $appLanguage,
    ) {
    }

    /** Null when nobody is left to be told: the account is gone or blocked, or the guest left no address. */
    public static function of(CustomerMessage $message): ?self
    {
        if ($message->customer_id) {
            $customer = User::query()->where('is_active', 1)->find($message->customer_id);

            return $customer === null ? null : new self(
                customerId: (int) $customer->id,
                name: trim("{$customer->f_name} {$customer->l_name}"),
                email: self::address($customer->email),
                phone: trim((string) $customer->phone) ?: null,
                pushToken: trim((string) $customer->cm_firebase_token) ?: null,
                appLanguage: $customer->app_language ?: null,
            );
        }

        if (isset($message->facts['subscription'])) {
            $email = self::address(app(NewsletterMarkets::class)->addressOfTheRow(rowId: (int) $message->facts['subscription']));

            return $email === null ? null : new self(customerId: null, name: null, email: $email, phone: null, pushToken: null, appLanguage: null);
        }

        $order = $message->order_id ? Order::query()->find($message->order_id) : null;
        $email = $order === null ? null : self::addressOnTheOrder(order: $order);

        return $email === null ? null : new self(
            customerId: null,
            name: trim((string) data_get($order->shipping_address_data, 'contact_person_name')) ?: null,
            email: $email,
            phone: null,
            pushToken: null,
            appLanguage: null,
        );
    }

    /** The address a guest typed at the checkout of this order. */
    public static function addressOnTheOrder(Order $order): ?string
    {
        foreach ([$order->shipping_address_data, $order->billing_address_data] as $address) {
            $email = self::address(data_get(is_string($address) ? json_decode($address, true) : $address, 'email'));
            if ($email !== null) {
                return $email;
            }
        }

        return null;
    }

    public function isReachedBy(string $channel): bool
    {
        return match ($channel) {
            MarketingConsent::CHANNEL_PUSH => $this->pushToken !== null,
            MarketingConsent::CHANNEL_EMAIL => $this->email !== null,
            MarketingConsent::CHANNEL_WHATSAPP => $this->phone !== null,
            default => false,
        };
    }

    private static function address(mixed $email): ?string
    {
        $email = trim((string) $email);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}
