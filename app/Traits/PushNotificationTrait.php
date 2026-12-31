<?php

namespace App\Traits;

use App\Enums\SellerPushSubject;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Marketplace\SellerDevices;
use App\Services\Notification\NotificationAttemptLog;
use App\Services\Notification\NotificationProfiles;
use App\Services\Notification\MarketNotificationText;
use App\Services\Notification\MessageIdentity;
use App\Services\Notification\PartForAndroid;
use App\Services\Notification\MessageLanguage;
use App\Services\Notification\PartForBrowsers;
use App\Services\Notification\SellerPhone;
use App\Services\Notification\SellerPhones;
use App\Services\Notification\SendsWithinABudget;
use App\Services\Notification\WhatAMessageSays;
use App\Services\Storefront\OrderNotificationContext;
use App\Services\Storefront\StorefrontCurrency;
use App\Models\NotificationMessage;
use App\Models\Order;
use App\Models\ReferralCustomer;
use App\Models\User;
use Closure;
use Exception;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

trait PushNotificationTrait
{
    use CommonTrait;

    private const SECONDS_TO_REACH_THE_PUSH_SERVICE = 3;

    private const SECONDS_TO_ANSWER_A_PUSH = 8;

    private const PUSHES_AT_ONCE = 10;

    /**
     * The two keys `config('gcc.notifications.vendor_due_payment_and_refund_request')` adds to the map, each reading the
     * `notification_messages` row the admin's push screen writes under that same name: the due payment of an edited order, and a vendor's
     * notice of a new refund request.
     */
    private const THE_VENDOR_MESSAGES_THAT_WAIT_ON_A_DECISION = [
        'order_edit_due_payment_message' => 'order_edit_due_payment_message',
        'refund_request_message' => 'refund_request_message',
    ];

    /**
     * @param string $key
     * @param string $type
     * @param object|array $order
     * @param object|array $data
     * @return void
     * push notification order related
     */
    protected function sendOrderNotification(string $key, string $type, object|array $order, object|array $data = []): void
    {
        try {
            $lang = getDefaultLanguage();
            /** for customer  */
            if ($type == 'customer') {
                $fcmToken = $order->customer?->cm_firebase_token;
                $lang = $order->customer?->app_language ?? $lang;
                $value = $this->pushNotificationMessage($key, 'customer', $lang);
                if ($fcmToken && $value) {
                    $value = $this->textVariableDataFormat(value: $value, key: $key, userName: "{$order->customer?->f_name} {$order->customer?->l_name}", shopName: $order->seller?->shop?->name, deliveryManName: "{$order->deliveryMan?->f_name} {$order->deliveryMan?->l_name}", time: $this->theMomentOfSending(), orderId: $order->id);
                    $postData = [
                        'title' => translate('order'),
                        'description' => $value,
                        'order_id' => $order['id'],
                        'order_details_id' => $data['order_details_id'] ?? '',
                        'image' => '',
                        'type' => 'order',
                        'message_key' => $key,
                        PartForAndroid::NAMED_BY => PartForAndroid::ORDERS,
                    ] + OrderNotificationContext::marketOf(order: $order);
                    $this->sendPushNotificationToDevice($fcmToken, $postData);
                }
            }

            if ($type == 'promoter') {
                $getCustomer = ReferralCustomer::where('user_id', $order->customer->id)->first();
                $getPromoter = User::where('id', $getCustomer->refer_by)->first();
                $fcmToken = $this->phoneOfACustomer(customer: $getPromoter);
                $lang = $getPromoter?->app_language ?? $lang;
                $value = $this->pushNotificationMessage(key: $key, userType: 'customer', lang: $lang);
                if ($fcmToken && $value) {
                    $value = $this->textVariableDataFormat(value: $value, key: $key, userName: "{$getPromoter?->f_name} {$getPromoter?->l_name}", shopName: $order->seller?->shop?->name, deliveryManName: "{$order->deliveryMan?->f_name} {$order->deliveryMan?->l_name}", time: $this->theMomentOfSending(), orderId: $order->id);
                    $postData = [
                        'title' => translate('Referral_Reward_Updates'),
                        'description' => $value,
                        'order_id' => $order['id'],
                        'order_details_id' => $data['order_details_id'] ?? '',
                        'image' => '',
                        'type' => 'referral_code_used',
                        'message_key' => $key,
                        PartForAndroid::NAMED_BY => PartForAndroid::OFFERS,
                    ];
                    $this->sendPushNotificationToDevice($fcmToken, $postData);
                }
            }
            /** end for customer  */

            /**for seller */
            if ($type == 'seller') {
                $subject = isset($data['refund']) ? SellerPushSubject::Refunds : SellerPushSubject::Orders;

                foreach (app(SellerPhones::class)->ofOrder(order: $order, subject: $subject) as $phone) {
                    app(SellerPhones::class)->inTheLanguageOf(
                        phone: $phone,
                        send: fn () => $this->tellAPhoneOfTheShop(phone: $phone, key: $key, lang: $phone->language ?? $lang, order: $order, data: $data),
                    );
                }
            }
            /**end for seller */

            /** for delivery man*/
            if ($type == 'delivery_man') {
                $fcmTokenDeliveryMan = $order->deliveryMan?->fcm_token;
                $lang = $order->deliveryMan?->app_language ?? $lang;
                $value_delivery_man = $this->pushNotificationMessage($key, 'delivery_man', $lang);

                if ($value_delivery_man) {
                    $value_delivery_man = $this->textVariableDataFormat(value: $value_delivery_man, key: $key, userName: "{$order->customer?->f_name} {$order->customer?->l_name}", shopName: $order->seller?->shop?->name, deliveryManName: "{$order->deliveryMan?->f_name} {$order->deliveryMan?->l_name}", time: $this->theMomentOfSending(), orderId: $order->id);
                    $postData = [
                        'title' => translate('order'),
                        'description' => $value_delivery_man,
                        'order_id' => $order['id'],
                        'deliveryman_charge' => usdToDefaultCurrency(amount: $order['deliveryman_charge']) ?? 0,
                        'expected_delivery_date' => $order['expected_delivery_date'] ?? '',
                        'image' => '',
                        'type' => 'order'
                    ] + OrderNotificationContext::marketOf(order: $order);
                    if ($order->delivery_man_id) {
                        self::add_deliveryman_push_notification($postData, $order->delivery_man_id);
                    }
                    if ($fcmTokenDeliveryMan) {
                        $this->sendPushNotificationToDevice($fcmTokenDeliveryMan, $postData);
                    }
                }
            }
        } catch (Exception $e) {
        }
    }

    /** One push about an order, or about a refund of one, to one phone of the shop that sold it. */
    private function tellAPhoneOfTheShop(SellerPhone $phone, string $key, string $lang, object $order, object|array $data): void
    {
        $value = $this->pushNotificationMessage($key, 'seller', $lang);

        if (!$value) {
            return;
        }

        $value = $this->textVariableDataFormat(value: $value, key: $key, userName: "{$order->customer?->f_name} {$order->customer?->l_name}", shopName: $order->seller?->shop?->name, deliveryManName: "{$order->deliveryMan?->f_name} {$order->deliveryMan?->l_name}", time: $this->theMomentOfSending(), orderId: $order->id);
        $postData = [
            'title' => translate('order'),
            'description' => $value,
            'order_id' => $order['id'],
            'order_details_id' => $data['order_details_id'] ?? '',
            'image' => '',
            'type' => 'order',
            'message_key' => $key,
            'page' => route('vendor.orders.details', $order['id']),
        ] + OrderNotificationContext::marketOf(order: $order);

        if (isset($data['refund'])) {
            $postData['type'] = 'refund';
            $postData['refund_id'] = $data['refund']['id'];
            $postData['page'] = route('vendor.refund.details', $data['refund']['id']);
        }

        $this->sendPushNotificationToDevice($phone->token, $postData);
    }

    /**
     * chatting related push notification
     * @param string $key
     * @param string $type
     * @param object $userData
     * @param object $messageForm
     * @return void
     */
    protected function chattingNotification(string $key, string $type, object $userData, object $messageForm): void
    {
        try {
            if ($type == 'seller') {
                foreach (app(SellerPhones::class)->of(seller: $userData, subject: SellerPushSubject::Chat) as $phone) {
                    app(SellerPhones::class)->inTheLanguageOf(
                        phone: $phone,
                        send: fn () => $this->chattingNotificationToDevice($key, $type, $phone->token, $phone->language, $messageForm),
                    );
                }

                return;
            }

            $fcm_token = $type == 'delivery_man' ? $userData?->fcm_token : $userData?->cm_firebase_token;
            $this->chattingNotificationToDevice($key, $type, $fcm_token, $userData?->app_language, $messageForm);
        } catch (Exception $exception) {
            // As below: a message that cannot be told to a phone is still a message that was sent.
        }
    }

    protected function phoneOfACustomer(?object $customer): ?string
    {
        return $customer?->cm_firebase_token;
    }

    /** One chat push to one device, in the language its holder reads. What stops one device does not stop the next. */
    private function chattingNotificationToDevice(string $key, string $type, ?string $fcm_token, ?string $language, object $messageForm): void
    {
        try {
            if ($fcm_token) {
                $lang = $language ?? getDefaultLanguage();
                $value = $this->pushNotificationMessage($key, $type, $lang);
                if ($value) {
                    $value = $this->textVariableDataFormat(
                        value: $value,
                        key: $key,
                        userName: "{$messageForm?->f_name} ",
                        shopName: "{$messageForm?->shop?->name}",
                        deliveryManName: "{$messageForm?->f_name}",
                        time: $this->theMomentOfSending()
                    );
                    if ($key == 'message_from_admin') {
                        $messageFromType = 'admin';
                    } elseif ($key == 'message_from_customer') {
                        $messageFromType = 'customer';
                    } elseif ($key == 'message_from_seller') {
                        $messageFromType = 'seller';
                    } elseif ($key == 'message_from_delivery_man') {
                        $messageFromType = 'delivery_man';
                    } else {
                        $messageFromType = '';
                    }
                    $data = [
                        'title' => app(MessageLanguage::class)->write(language: $lang, callback: static fn (): string => translate('message')),
                        'description' => $value,
                        'order_id' => '',
                        'image' => '',
                        'type' => 'chatting',
                        'message_key' => $key,
                        'notification_key' => $key,
                        'notification_from' => $messageFromType,
                        'page' => $type === 'seller' ? route('vendor.messages.index', $messageFromType === 'delivery_man' ? 'delivery-man' : 'customer') : null,
                        PartForAndroid::NAMED_BY => $type === 'customer' ? PartForAndroid::CHAT : null,
                    ];
                    $this->sendChattingPushNotificationToDevice($fcm_token, $data);
                }
            }
        } catch (Exception $exception) {

        }

    }

    protected function withdrawStatusUpdateNotification(string $key, string $type, string $lang, int $status, string $fcmToken): void
    {
        $value = $this->pushNotificationMessage($key, $type, $lang);
        if ($value) {
            $data = [
                'title' => translate('withdraw_request_' . ($status == 1 ? 'approved' : 'denied')),
                'description' => $value,
                'image' => '',
                'type' => 'wallet_withdraw',
                'message_key' => $key,
                'page' => $type === 'seller' ? route('vendor.business-settings.withdraw.index') : null,
            ];
            $this->sendPushNotificationToDevice($fcmToken, $data);
        }
    }

    protected function customerStatusUpdateNotification(string $key, string $type, string $lang, string $status, string $fcmToken): void
    {
        $value = $this->pushNotificationMessage($key, $type, $lang);
        if ($value) {
            $data = [
                'title' => translate('your_account_has_been' . '_' . $status),
                'description' => $value,
                'image' => '',
                'type' => 'block',
                'message_key' => $key,
                PartForAndroid::NAMED_BY => $type === 'customer' ? PartForAndroid::ORDERS : null,
            ];
            $this->sendPushNotificationToDevice($fcmToken, $data);
        }
    }

    protected function productRequestStatusUpdateNotification(string $key, string $type, string $lang, string $fcmToken): void
    {
        $value = $this->pushNotificationMessage($key, $type, $lang);
        if ($value) {
            $data = [
                'title' => translate($key),
                'description' => $value,
                'image' => '',
                'type' => 'product_request_approved_message',
                'message_key' => $key,
                'page' => route('vendor.products.list', $key === 'product_request_approved_message' ? 'approved' : 'denied'),
            ];
            $this->sendPushNotificationToDevice($fcmToken, $data);
        }
    }

    /** What a rider reads when cash is taken off them: the sign and the decimals of the currency they handed over. */
    protected function cashCollectNotification(
        string $key,
        string $type,
        string $lang,
        float $amount,
        string $fcmToken,
        ?string $currencyCode = null,
    ): void {
        $value = $this->pushNotificationMessage($key, $type, $lang);
        if ($value) {
            $data = [
                'title' => riderMoney(currencyCode: $currencyCode, amount: $amount) . ' ' . translate('_cash_deposit'),
                'description' => $value,
                'image' => '',
                'type' => 'wallet',
                'message_key' => $key,
            ];
            $this->sendPushNotificationToDevice($fcmToken, $data);
        }
    }

    /** "A moment ago" as the reader says it. The app's Arabic is called `sa`, which is Sanskrit to the library that writes the times. */
    private function theMomentOfSending(): string
    {
        $language = app()->getLocale();

        return now()->locale(LanguageOfAFolder::of($language))->diffForHumans();
    }

    /**
     * push notification variable message format
     */
    protected function textVariableDataFormat($value, $key = null, $userName = null, $shopName = null, $deliveryManName = null, $time = null, $orderId = null)
    {
        $data = $value;
        if ($data) {
            $order = $orderId ? Order::find($orderId) : null;
            $data = $userName ? str_replace("{userName}", $userName, $data) : $data;
            $data = $shopName ? str_replace("{shopName}", $shopName, $data) : $data;
            $data = $deliveryManName ? str_replace("{deliveryManName}", $deliveryManName, $data) : $data;
            $data = $key == 'expected_delivery_date' ? ($order ? str_replace("{time}", $order->expected_delivery_date, $data) : $data) : ($time ? str_replace("{time}", $time, $data) : $data);
            $data = $orderId ? str_replace("{orderId}", $orderId, $data) : $data;
        }
        return $data;
    }

    /**
     * push notification variable message
     * @param string $key
     * @param string $userType
     * @param string $lang
     * @return false|int|mixed|void
     */
    protected function pushNotificationMessage(string $key, string $userType, string $lang)
    {
        try {
            $notificationKey = [
                'pending' => 'order_pending_message',
                'confirmed' => 'order_confirmation_message',
                'processing' => 'order_processing_message',
                'out_for_delivery' => 'out_for_delivery_message',
                'delivered' => 'order_delivered_message',
                'returned' => 'order_returned_message',
                'failed' => 'order_failed_message',
                'canceled' => 'order_canceled',
                'order_refunded_message' => 'order_refunded_message',
                'refund_request_canceled_message' => 'refund_request_canceled_message',
                'new_order_message' => 'new_order_message',
                'order_edit_message' => 'order_edit_message',
                'order_edit_return_amount_message' => 'order_edit_return_amount_message',
                'new_order_assigned_message' => 'new_order_assigned_message',
                'delivery_man_assign_by_admin_message' => 'delivery_man_assign_by_admin_message',
                'order_rescheduled_message' => 'order_rescheduled_message',
                'expected_delivery_date' => 'expected_delivery_date',
                'message_from_admin' => 'message_from_admin',
                'message_from_seller' => 'message_from_seller',
                'message_from_delivery_man' => 'message_from_delivery_man',
                'message_from_customer' => 'message_from_customer',
                'refund_request_status_changed_by_admin' => 'refund_request_status_changed_by_admin',
                'withdraw_request_status_message' => 'withdraw_request_status_message',
                'cash_collect_by_seller_message' => 'cash_collect_by_seller_message',
                'cash_collect_by_admin_message' => 'cash_collect_by_admin_message',
                'fund_added_by_admin_message' => 'fund_added_by_admin_message',
                'delivery_man_charge' => 'delivery_man_charge',
                'product_request_approved_message' => 'product_request_approved_message',
                'product_request_rejected_message' => 'product_request_rejected_message',
                'customer_block_message' => 'customer_block_message',
                'customer_unblock_message' => 'customer_unblock_message',
                'your_referred_customer_has_been_place_order' => 'your_referred_customer_has_been_place_order',
                'your_referred_customer_order_has_been_delivered' => 'your_referred_customer_order_has_been_delivered',
            ];

            // Two keys the application PASSES and this map has never carried, so each read no row, found no message and sent nothing
            // while the admin's push screen offered both for editing (owner-decisions item 18). They are added only when the operator
            // switches them on, because turning them on starts sending two messages a real vendor does not receive today; off, this
            // method answers exactly the 33 keys it has always answered. The operator's own row still decides each one.
            if (config('gcc.notifications.vendor_due_payment_and_refund_request')) {
                $notificationKey += self::THE_VENDOR_MESSAGES_THAT_WAIT_ON_A_DECISION;
            }
            // A market's own wording for this message, where it has written one (I1-03). It answers null for the default market, for a
            // market with no override, and for every market while `gcc.notifications.market_templates` is off or its migration has not
            // run -- and on null this reads the one global row exactly as it always has. `false` is the market having switched the
            // message off for itself, which is a decision and is not the same as having none.
            $forThisMarket = app(MarketNotificationText::class)->of(
                key: $notificationKey[$key],
                userType: $userType,
                language: $lang,
            );

            if ($forThisMarket !== null) {
                return $forThisMarket;
            }

            // The PLATFORM's own row, and not whichever row the planner returns first: a market's override shares `(user_type, key)` with
            // it and this table has no unique key, so without the narrowing an override could be sent WHILE THE SWITCH IS OFF. The filter
            // is empty until the column exists, so this is the query it has always been on an installation without the migration.
            $message = NotificationMessage::with(['translations' => fn ($texts) => $texts->where('locale', $lang)])->where(array_merge(
                ['key' => $notificationKey[$key], 'user_type' => $userType],
                app(MarketNotificationText::class)->thePlatformsOwnRow(),
            ))->first();

            return $message?->status ? app(WhatAMessageSays::class)->to(language: $lang, message: $message) : false;
        } catch (Exception $exception) {

        }
    }


    protected function demoResetNotification(): void
    {
        try {
            $data = [
                'title' => translate('demo_reset_alert'),
                'description' => translate('demo_data_is_being_reset_to_default') . '.',
                'image' => '',
                'order_id' => '',
                'type' => 'demo_reset',
            ];
            $this->sendPushNotificationToTopic(data: $data, topic: $data['type']);
        } catch (Throwable $th) {
            info('Failed_to_sent_demo_reset_notification');
        }
    }


    protected function sendPushNotificationToMultipleDevices(array $tokens, array $data): void
    {
        foreach (array_chunk(array_unique(array_filter($tokens)), self::PUSHES_AT_ONCE) as $some) {
            $messages = array_map(fn (string $token): array => $this->messageToOneDevice($token, $data), $some);

            foreach ($this->postTogether(messages: $messages) as $place => $answer) {
                $this->askThePushService(data: $messages[$place], isAMessageOfItsOwn: true, answered: static fn (): mixed => $answer);
            }
        }
    }

    /**
     * Device wise notification send
     * @param string $fcmToken
     * @param array $data
     * @return bool|string
     */

    /**
     * The data a device receives, which is a FIXED set of keys: anything a caller adds that is not named here is dropped.
     *
     * That is why the market is added HERE rather than only at the senders -- the payload each sender builds is filtered through this list,
     * so a key put in a payload and not in this list never leaves the server. It cost the first version of K-11 a test run to find out.
     *
     * The market key is present only when the sender HAS one (K-11). A platform with storefronts off sends the data it always sent, with no
     * extra key: an app that reads no key cannot tell "no market" from "a server too old to say", and omitting it keeps those two answers
     * apart instead of sending an empty string for both.
     *
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    private function deviceData(array $data): array
    {
        $deviceData = [
            'title' => (string)$data['title'],
            'body' => (string)$data['description'],
            'image' => $data['image'],
            'order_id' => (string)($data['order_id'] ?? ''),
            'order_details_id' => (string)($data['order_details_id'] ?? ''),
            'refund_id' => (string)($data['refund_id'] ?? ''),
            'deliveryman_charge' => (string)($data['deliveryman_charge'] ?? ''),
            'expected_delivery_date' => (string)($data['expected_delivery_date'] ?? ''),
            'type' => (string)$data['type'],
            'is_read' => '0',
            'message_key' => (string)($data['message_key'] ?? ''),
            'notification_key' => (string)($data['notification_key'] ?? ''),
            'notification_from' => (string)($data['notification_from'] ?? ''),
            'auction_id' => (string)($data['auction_id'] ?? ''),
            'auction_slug' => (string)($data['auction_slug'] ?? ''),
            'auction_product_name' => (string)($data['auction_product_name'] ?? ''),
            'auction_product_thumbnail_full_url' => (string)($data['auction_product_thumbnail_full_url'] ?? ''),
            'excluded_user_id' => (string)($data['excluded_user_id'] ?? ''),
            'recipient_user_id' => (string)($data['recipient_user_id'] ?? ''),
            'recipient_type' => (string)($data['recipient_type'] ?? ''),
        ];

        // Said only where there is something to say: an app that never heard of a key is sent the message it always was.
        foreach (['storefront', 'product_id', 'slug', 'status', 'opens', 'told_when_opened'] as $key) {
            if (isset($data[$key]) && (string) $data[$key] !== '') {
                $deviceData[$key] = (string) $data[$key];
            }
        }

        return $deviceData + $this->theMoneyTheAmountInThisPayloadIsWrittenIn(deviceData: $deviceData);
    }

    /**
     * The money the amount in this payload is written in: the currency's code, its symbol and the decimals it is written with (I1-06).
     *
     * The payload carries ONE amount of money -- `deliveryman_charge`, the figure a rider is told a delivery pays -- and it carries it as a
     * bare number. The number is already the money the ORDER holds, because the senders build the payload inside
     * {@see OrderNotificationContext::within()}; what it has never carried is what that number MEANS. An app serving six markets cannot
     * tell 30 dinars from 30 riyals, and the market key beside it does not answer that either: a market's currency is an operator's setting,
     * not a property of its ISO code.
     *
     * So the label is read from the SAME money that converted the number -- the currency in force at the moment this payload is built --
     * rather than resolved a second time. A second reading is how a figure and its label come to disagree about one order: the number would
     * be the order's and the label whatever the sending process happened to be serving, which for a queue worker is the market of whichever
     * order it handled before this one.
     *
     * Nothing is added in two cases, and both are deliberate. While no storefront currency is in force -- storefronts off, or an order of a
     * market that trades in the platform's own money -- the payload is byte for byte the one the platform sends today: an app that reads no
     * key cannot tell "no currency" from "a server too old to say", and omitting it keeps those two apart. And a payload carrying NO amount
     * gets no label, because a currency field beside no figure is a field an app has to learn to ignore.
     *
     * @param array<string, string> $deviceData
     * @return array<string, string>
     */
    private function theMoneyTheAmountInThisPayloadIsWrittenIn(array $deviceData): array
    {
        $currency = app(StorefrontCurrency::class);
        $code = $currency->currencyCodeInForce();

        if ($code === null || ($deviceData['deliveryman_charge'] ?? '') === '') {
            return [];
        }

        return [
            'currency' => $code,
            'currency_symbol' => (string) $currency->symbolInForce(),
            'currency_decimals' => (string) $currency->decimalsInForce(),
        ];
    }

    protected function sendPushNotificationToDevice(string $fcmToken, array $data): bool|string
    {
        return $this->sendNotificationToHttp($this->messageToOneDevice($fcmToken, $data));
    }

    /**
     * Whether the push service took the message. What {@see self::sendPushNotificationToDevice()} returns is the text of its answer, and a refusal is a text too.
     *
     * Each call is a message of its own: a code sent once more is not a replay of the one before it.
     *
     * @param array<string, mixed> $data
     */
    protected function leavesForTheDevice(string $fcmToken, array $data): bool
    {
        return self::wasTaken(answer: $this->askThePushService(data: $this->messageToOneDevice($fcmToken, $data), isAMessageOfItsOwn: true));
    }

    /**
     * @param array<string, mixed> $data
     * @return array{message: array<string, mixed>}
     */
    private function messageToOneDevice(string $fcmToken, array $data): array
    {
        return [
            'message' => [
                'token' => $fcmToken,
                'data' => $this->deviceData($data),
                'notification' => [
                    'title' => (string)$data['title'],
                    'body' => (string)$data['description'],
                ],
                'apns' => [
                    'payload' => [
                        'aps' => [
                            'sound' => 'default',
                        ]
                    ]
                ]
            ] + PartForAndroid::inTheChannel(channel: $data[PartForAndroid::NAMED_BY] ?? null) + app(PartForBrowsers::class)->opening(page: $data['page'] ?? null)
        ];
    }

    /**
     * Device wise notification send
     * @param string $fcmToken
     * @param array $data
     * @return bool|string
     */

    protected function sendChattingPushNotificationToDevice(string $fcmToken, array $data): bool|string
    {
        $postData = [
            'message' => [
                'token' => $fcmToken,
                'data' => [
                    'title' => (string)$data['title'],
                    'body' => (string)$data['description'],
                    'image' => $data['image'],
                    'order_id' => (string)($data['order_id'] ?? ''),
                    'refund_id' => (string)($data['refund_id'] ?? ''),
                    'deliveryman_charge' => (string)($data['deliveryman_charge'] ?? ''),
                    'expected_delivery_date' => (string)($data['expected_delivery_date'] ?? ''),
                    'is_read' => '0',
                    'type' => (string)$data['type'],
                    'message_key' => (string)($data['message_key'] ?? ''),
                    'notification_key' => (string)($data['notification_key'] ?? ''),
                    'notification_from' => (string)($data['notification_from'] ?? ''),
                ],
                'notification' => [
                    'title' => (string)$data['title'],
                    'body' => (string)$data['description'],
//                    'type' => (string)$data['type'],
//                    'message_key' => (string)($data['message_key'] ?? ''),
                ],
                'apns' => [
                    'payload' => [
                        'aps' => [
                            'sound' => 'default',
                        ]
                    ]
                ]
            ] + PartForAndroid::inTheChannel(channel: $data[PartForAndroid::NAMED_BY] ?? null) + app(PartForBrowsers::class)->opening(page: $data['page'] ?? null)
        ];
        return $this->sendNotificationToHttp($postData);
    }


    /**
     * One push to the holders of a topic, or of the combination of topics a condition names.
     *
     * @param array|object $data
     * @param string $topic
     * @param string|null $condition an expression over at most five topics ({@see \App\Services\Notification\OnePushPerDevice}), instead of the topic
     * @return bool|string
     */
    protected function sendPushNotificationToTopic(array|object $data, string $topic = 'sixvalley', ?string $condition = null): bool|string
    {
        $postData = [
            'message' => [
                'topic' => $topic,
                'data' => [
                    'title'            => (string)($data['title'] ?? ''),
                    'body'             => (string)($data['description'] ?? ''),
                    'image'            => $data['image'] ?? '',
                    'order_id'         => (string)($data['order_id'] ?? ''),
                    'type'             => (string)($data['type'] ?? ''),
                    'message_key'      => (string)($data['message_key'] ?? ''),
                    'excluded_user_id' => (string)($data['excluded_user_id'] ?? ''),
                    'auction_id' => (string)($data['auction_id'] ?? ''),
                    'auction_slug' => (string)($data['auction_slug'] ?? ''),
                    'auction_product_name' => (string)($data['auction_product_name'] ?? ''),
                    'auction_product_thumbnail_full_url' => (string)($data['auction_product_thumbnail_full_url'] ?? ''),
                    'is_read'          => '0',
                ] + (empty($data['link']) ? [] : ['link' => (string)$data['link']]),
                'notification' => [
                    'title' => (string)($data['title'] ?? ''),
                    'body' => (string)($data['description'] ?? ''),
                ],
                'apns' => [
                    'payload' => [
                        'aps' => [
                            'sound' => 'default',
                        ]
                    ]
                ]
            ] + PartForAndroid::inTheChannel(channel: PartForAndroid::OFFERS)
                + app(PartForBrowsers::class)->opening(page: $data['link'] ?? null)
                + app(PartForBrowsers::class)->openingTheShopOf(audience: $condition ?? $topic)
        ];

        // One message has one address: the push service refuses a message that names both.
        if ($condition !== null) {
            unset($postData['message']['topic']);
            $postData['message']['condition'] = $condition;
        }

        return $this->sendNotificationToHttp($postData);
    }

    /**
     * Sends one push through the Firebase credentials of the market this message belongs to (I1-02), and otherwise through the one shared
     * `push_notification_key`, exactly as before.
     *
     * The market is the one in force, so a push about an order goes out with the credentials of the market the order was sold in. The access
     * token is already cached per `client_email`, so a second credential gets a token of its own without anything else changing.
     *
     * **What a second credential does NOT buy, and it has to be said here:** an FCM device token belongs to the Firebase PROJECT of the app
     * build that registered it, so a market's own credentials reach that market's devices only where that market's app build uses that
     * market's project. Until the owner decides that (A1-17, Q-18 and Q-32), a per-market credential for the same project is the same
     * project with a second service account -- useful for separating quota and audit, not for separating devices.
     *
     * **That is also why push falls back where the SMS and WhatsApp accounts deliberately do not.** A market whose profile names no service
     * account is sent on the platform's project, because a device token only works with the project it was registered in: refusing would
     * silence that market's pushes and gain nothing, since the safer account does not exist. A shared SMS gateway or WhatsApp inbox is the
     * opposite case -- it really would send, from another company's sender number -- so those refuse instead of falling back.
     */
    protected function sendNotificationToHttp(array|null $data): bool|string|null
    {
        return $this->askThePushService(data: $data);
    }

    /** What the push service counts as taken: an answer that is not a refusal, whether or not anything was thrown. */
    private static function wasTaken(mixed $answer): bool
    {
        return is_object($answer) && method_exists($answer, 'successful') ? (bool) $answer->successful() : $answer !== false && $answer !== null;
    }

    /**
     * @param bool $isAMessageOfItsOwn whether it is sent also where one like it, about the same order, was sent before
     * @param Closure():mixed|null $answered what the service said to the first attempt, where it left together with others
     */
    private function askThePushService(array|null $data, bool $isAMessageOfItsOwn = false, ?Closure $answered = null): mixed
    {
        // Every attempt is stored and, where the operator has raised the budget, retried (I1-09). This method used to catch `Exception`
        // and return false, so a market whose Firebase service account had been revoked sent nothing and told nobody: there was no row,
        // no screen and no counter, and the only way to find out was for a customer to say the push never arrived. What FAILED is this
        // channel's own judgement rather than an exception -- FCM answers an HTTP 401 for a revoked account without throwing anything --
        // so the predicate below is what decides, and whatever it calls a failure is logged and retried as one.
        [$recipientType, $sentTo] = is_array($data) ? $this->addressOfAPush((array) ($data['message'] ?? [])) : [null, null];

        $answer = app(SendsWithinABudget::class)->send(
            channel: NotificationAttemptLog::CHANNEL_PUSH,
            templateKey: is_array($data) ? (string) ($data['message']['data']['type'] ?? 'push') : 'push',
            recipientType: $recipientType,
            sentTo: $sentTo,
            send: function () use ($data, &$answered): mixed {
                $attempt = $answered ?? fn (): mixed => $this->postOnePush($data);
                $answered = null;

                return $attempt();
            },
            succeeded: self::wasTaken(...),
            // What this push is ABOUT, read out of the payload the caller has already built, so no sender had to be changed to gain a
            // message identity (I1-09). A payload that names no order, refund or auction names no business event, and such a push -- a
            // marketing blast, a broadcast -- is a replay of nothing and is never suppressed.
            about: $isAMessageOfItsOwn ? null : MessageIdentity::subjectOf(is_array($data) ? (array) ($data['message']['data'] ?? []) : []),
        );

        // A phone whose app is gone is let go of here, once for every sender, because this is the last place that sees the push service's own
        // answer: what it returns is that answer's text.
        if ($recipientType === 'device') {
            app(SellerDevices::class)->letGoIfDead(pushToken: (string) $sentTo, answer: $answer);
        }

        return $answer;
    }

    /**
     * What a push is addressed to, as the attempt log files it: a topic, a condition over several topics, or one device.
     *
     * @param array<string, mixed> $message
     * @return array{string, string}
     */
    private function addressOfAPush(array $message): array
    {
        foreach (['topic', 'condition'] as $kind) {
            if (isset($message[$kind])) {
                return [$kind, (string) $message[$kind]];
            }
        }

        return ['device', (string) ($message['token'] ?? '')];
    }

    /**
     * One attempt at the FCM call, exactly as it was before the budget was put in front of it -- except that it hands back the RESPONSE.
     *
     * `sendNotificationToHttp()` is declared `bool|string|null`, and PHP honours that by coercing the `Response` through `__toString()`
     * into its body. So the status code of an FCM refusal has never left this trait: every caller has been handed a body string, and a 401
     * for a revoked service account arrived looking exactly like a successful send. That is why the predicate above could not judge
     * anything until this method's own return type stopped throwing the answer away. The public method keeps its declared type, so every
     * existing caller is handed the same string it has always been handed.
     */
    private function postOnePush(array|null $data): mixed
    {
        try {
            $door = $this->doorOfThePushService();

            return $door === null ? false : self::withinALimit(call: Http::withHeaders($door['headers']))->post($door['url'], $data);
        } catch (Exception $exception) {
            return false;
        }
    }

    /**
     * @param list<array<string, mixed>> $messages
     * @return list<mixed> the answer to each, in the order of the messages; false for one that brought none
     */
    private function postTogether(array $messages): array
    {
        try {
            $door = $this->doorOfThePushService();
            $answers = $door === null ? [] : Http::pool(static fn (Pool $pool): array => array_map(
                static fn (array $message): mixed => self::withinALimit(call: $pool->withHeaders($door['headers']))->post($door['url'], $message),
                $messages,
            ));
        } catch (Exception $exception) {
            $answers = [];
        }

        return array_map(
            static fn (int $place): mixed => ($answers[$place] ?? false) instanceof Throwable ? false : $answers[$place] ?? false,
            array_keys($messages),
        );
    }

    /** @return array{url: string, headers: array<string, string>}|null */
    private function doorOfThePushService(): ?array
    {
        $market = app(NotificationProfiles::class)->for(channel: NotificationProfiles::PUSH)?->credential('service_account');
        $key = is_array($market) ? $market : (array) getWebConfig('push_notification_key');

        return isset($key['project_id']) ? [
            'url' => 'https://fcm.googleapis.com/v1/projects/' . $key['project_id'] . '/messages:send',
            'headers' => ['Authorization' => 'Bearer ' . $this->getAccessToken($key), 'Content-Type' => 'application/json'],
        ] : null;
    }

    private static function withinALimit(PendingRequest $call): PendingRequest
    {
        return $call->connectTimeout(self::SECONDS_TO_REACH_THE_PUSH_SERVICE)->timeout(self::SECONDS_TO_ANSWER_A_PUSH);
    }

    protected function getAccessToken($key): string|null
    {
        // The FCM OAuth token is valid for 3600s. Minting one is a blocking HTTP
        // round-trip to Google, and previously ran on *every* push (so each device
        // send cost 2 calls: token + FCM). Cache it just under its lifetime so a
        // burst of notifications reuses a single token instead of re-minting per send.
        $cacheKey = 'fcm_access_token_' . md5((string) ($key['client_email'] ?? ''));

        return Cache::remember($cacheKey, 3300, function () use ($key) {
            $jwtToken = [
                'iss' => $key['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'exp' => time() + 3600,
                'iat' => time(),
            ];
            $jwtHeader = base64_encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $jwtPayload = base64_encode(json_encode($jwtToken));
            $unsignedJwt = $jwtHeader . '.' . $jwtPayload;
            openssl_sign($unsignedJwt, $signature, $key['private_key'], OPENSSL_ALGO_SHA256);
            $jwt = $unsignedJwt . '.' . base64_encode($signature);

            $response = self::withinALimit(call: Http::asForm())->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            return $response->json('access_token') ?? null;
        });
    }
}
