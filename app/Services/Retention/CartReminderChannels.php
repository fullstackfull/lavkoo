<?php

namespace App\Services\Retention;

use App\Exceptions\WhatsAppNotSentException;
use App\Mail\AbandonedCartReminderMail;
use App\Models\AbandonedCartReminder;
use App\Models\NotificationTemplateMapping;
use App\Models\User;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Marketing\MarketingStorefront;
use App\Services\Marketing\MarketingUnsubscribeLink;
use App\Services\Notification\MessageLanguage;
use App\Services\Notification\NotificationTypeRegistry;
use App\Services\Notification\PushToOneDevice;
use App\Services\Notification\WhatsAppTemplate;
use Illuminate\Support\Facades\Mail;

/**
 * How a reminder of a left basket reaches its owner: by one channel, the first of the chosen ones that can carry it and that the person said yes to.
 *
 * The letter is the reminder the shop always sent. The phone and WhatsApp only carry it where the shop asks for a yes and the person gave one.
 */
final class CartReminderChannels
{
    public const SETTING = 'abandoned_cart_reminder_channels';

    /** In the order they are tried. */
    public const ALL = [MarketingConsent::CHANNEL_PUSH, MarketingConsent::CHANNEL_EMAIL, MarketingConsent::CHANNEL_WHATSAPP];

    public function __construct(
        private readonly MarketingConsentGate $consentGate,
        private readonly WhatsAppTemplate $templates,
    ) {
    }

    /** @return list<string> the letter alone until the shop chooses otherwise */
    public function chosen(): array
    {
        $kept = getWebConfig(name: self::SETTING);
        $chosen = array_values(array_intersect(self::ALL, is_array($kept) ? $kept : (array) json_decode((string) $kept, true)));

        return $chosen === [] ? [MarketingConsent::CHANNEL_EMAIL] : $chosen;
    }

    /** @return list<string> the chosen channels that can carry a reminder now: without an approved template nothing leaves by WhatsApp, and without a yes to ask for only the letter does */
    public function open(): array
    {
        return array_values(array_filter($this->chosen(), fn (string $channel): bool => match ($channel) {
            MarketingConsent::CHANNEL_EMAIL => true,
            MarketingConsent::CHANNEL_WHATSAPP => $this->consentGate->enabled() && $this->template() !== null,
            default => $this->consentGate->enabled(),
        }));
    }

    /**
     * @param list<string> $channels
     * @return list<string> those of the channels at which this person has an address
     */
    public function reaching(array $channels, ?User $customer, ?string $email): array
    {
        return array_values(array_filter($channels, static fn (string $channel): bool => match ($channel) {
            MarketingConsent::CHANNEL_EMAIL => $email !== null,
            MarketingConsent::CHANNEL_PUSH => trim((string) $customer?->cm_firebase_token) !== '',
            MarketingConsent::CHANNEL_WHATSAPP => trim((string) $customer?->phone) !== '',
            default => false,
        }));
    }

    /**
     * Sends a reminder that is written in the ledger already, by the channel the ledger names.
     *
     * @param string|null $market the market whose yes was asked for, or null while none is
     */
    public function send(AbandonedCartReminder $reminder, string $recoveryUrl, ?string $storefront, ?string $market): bool
    {
        return match ($reminder->channel) {
            MarketingConsent::CHANNEL_PUSH => MarketingStorefront::speakingFor(country: $storefront, callback: fn (): bool => $this->push(reminder: $reminder, link: $recoveryUrl, storefront: $storefront)),
            MarketingConsent::CHANNEL_WHATSAPP => MarketingStorefront::speakingFor(country: $storefront, callback: fn (): bool => $this->whatsApp(reminder: $reminder, link: $recoveryUrl, market: $market)),
            default => $this->mail(reminder: $reminder, link: $recoveryUrl, storefront: $storefront, market: $market),
        };
    }

    private function push(AbandonedCartReminder $reminder, string $link, ?string $storefront): bool
    {
        $customer = User::query()->findOrFail($reminder->customer_id);

        return app(MessageLanguage::class)->write(language: $customer->app_language ?: null, callback: static fn (): bool => app(PushToOneDevice::class)->send(
            fcmToken: (string) $customer->cm_firebase_token,
            data: [
                'title' => translate('you_left_something_in_your_cart'),
                'description' => translate('what_you_chose_is_still_in_your_basket_open_it_and_go_on_where_you_stopped'),
                'image' => '',
                'type' => 'notification',
                'opens' => 'cart',
                'page' => $link,
                'told_when_opened' => $link,
                'storefront' => (string) $storefront,
            ],
        ));
    }

    private function mail(AbandonedCartReminder $reminder, string $link, ?string $storefront, ?string $market): bool
    {
        MarketingStorefront::mail(
            country: $storefront,
            email: $reminder->email,
            send: fn () => Mail::to($reminder->email)->send(new AbandonedCartReminderMail(
                reminder: $reminder,
                recoveryUrl: $link,
                unsubscribeUrl: $this->unsubscribeUrl(reminder: $reminder, market: $market),
                storefront: $storefront,
            )),
        );

        return true;
    }

    /** @throws WhatsAppNotSentException */
    private function whatsApp(AbandonedCartReminder $reminder, string $link, ?string $market): bool
    {
        $customer = User::query()->findOrFail($reminder->customer_id);
        $words = [
            'customer.f_name' => $customer->f_name,
            'customer.l_name' => $customer->l_name,
            'customer.full_name' => trim("{$customer->f_name} {$customer->l_name}"),
            'cart.items_count' => $reminder->item_count,
            'cart.total' => amountWithoutCode(amount: $reminder->cart_value),
            'message.title' => translate('you_left_something_in_your_cart'),
            'message.text' => translate('what_you_chose_is_still_in_your_basket_open_it_and_go_on_where_you_stopped'),
            'message.link' => $link,
            MarketingUnsubscribeLink::TEMPLATE_FIELD => $this->unsubscribeUrl(reminder: $reminder, market: $market),
        ];
        $template = $this->template() ?? throw new WhatsAppNotSentException('WhatsApp template not found in Chatwoot.');
        $this->templates->send(
            mapping: $template,
            phone: (string) $customer->phone,
            name: $words['customer.full_name'],
            fill: static fn (string $field): mixed => $words[$field] ?? null,
            needsAWayOut: true,
        );

        return true;
    }

    private function template(): ?NotificationTemplateMapping
    {
        return $this->templates->of(event: NotificationTypeRegistry::ABANDONED_CART_TEMPLATE);
    }

    /**
     * The link that stops the next reminder on the channel this one took, or null while no yes is asked for: AbandonedCartService::findAbandoned() names a market only
     * then, and the message has to stay the message the store always sent.
     *
     * The market is the one the selection asked about. The ledger does not keep a guest's id, so it is not worked out a second time here.
     */
    private function unsubscribeUrl(AbandonedCartReminder $reminder, ?string $market): ?string
    {
        if ($market === null) {
            return null;
        }
        $about = ['market' => $market, 'channel' => $reminder->channel, 'purpose' => MarketingConsent::PURPOSE_ABANDONED_CART];

        return $reminder->customer_id
            ? MarketingUnsubscribeLink::forCustomer(...$about, customerId: (int) $reminder->customer_id, sentTo: $reminder->channel === MarketingConsent::CHANNEL_EMAIL ? (string) $reminder->email : null)
            : MarketingUnsubscribeLink::forEmail(...$about, email: (string) $reminder->email);
    }
}
