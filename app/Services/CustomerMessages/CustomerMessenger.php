<?php

namespace App\Services\CustomerMessages;

use App\Models\CustomerMessage;
use App\Services\CustomerMessages\Kinds\BackInStock;
use App\Services\CustomerMessages\Kinds\OrderNews;
use App\Services\CustomerMessages\Kinds\PriceDrop;
use App\Services\CustomerMessages\Kinds\ReviewInvitation;
use App\Services\CustomerMessages\Kinds\WordsToAGroup;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Marketing\MarketingMarket;
use App\Services\Marketing\MarketingUnsubscribeLink;
use App\Services\Notification\MailAccount;
use App\Services\Notification\MessageLanguage;
use App\Services\Notification\NotificationAttemptLog;
use App\Services\Notification\PushToOneDevice;
use App\Services\Notification\SendsWithinABudget;
use App\Services\Notification\WhatsAppTemplate;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontMarketingStop;
use App\Services\Storefront\StorefrontResolver;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Says to customers what is waiting to be said.
 *
 * Every rule stands here once, for every kind: the switch, the person's own yes for an offer, the hours, the highest number, and one channel for one message. A kind
 * only knows what it says ({@see WritesAMessage}).
 */
final class CustomerMessenger
{
    private const ATTEMPTS = 3;
    private const MINUTES_BETWEEN_ATTEMPTS = 15;

    /** What a run began and never finished is not begun again: nobody knows whether it left. */
    private const MINUTES_UNTIL_A_RUN_IS_GIVEN_UP = 60;

    public function __construct(
        private readonly MessageRules $rules,
        private readonly MarketingConsentGate $consent,
        private readonly StorefrontMarketingStop $stop,
        private readonly WhatsAppTemplate $templates,
    ) {
    }

    /** @return array{sent: int, held: int, failed: int, later: int} */
    public function sendWaiting(int $limit): array
    {
        $done = ['sent' => 0, 'held' => 0, 'failed' => 0, 'later' => 0];
        if (!MessageOutbox::isReady()) {
            return $done;
        }

        CustomerMessage::query()
            ->where('status', CustomerMessage::SENDING)
            ->where('updated_at', '<', now()->subMinutes(self::MINUTES_UNTIL_A_RUN_IS_GIVEN_UP))
            ->update(['status' => CustomerMessage::FAILED, 'reason' => 'interrupted']);

        $waiting = CustomerMessage::query()
            ->where('status', CustomerMessage::WAITING)
            ->where(static fn ($due) => $due->whereNull('not_before')->orWhere('not_before', '<=', now()))
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        foreach ($waiting as $id) {
            $isMine = CustomerMessage::query()->whereKey($id)->where('status', CustomerMessage::WAITING)->update(['status' => CustomerMessage::SENDING]) === 1;
            if ($isMine) {
                $done[$this->sendOne(message: CustomerMessage::query()->findOrFail($id))]++;
            }
        }

        return $done;
    }

    /** @return 'sent'|'held'|'failed'|'later' */
    private function sendOne(CustomerMessage $message): string
    {
        try {
            $recipient = MessageRecipient::of(message: $message);

            return match (true) {
                !$this->rules->isOn(kind: $message->kind) => $this->hold(message: $message, reason: 'switched_off'),
                $recipient === null => $this->hold(message: $message, reason: 'nobody_there'),
                ($waitsFor = $this->waitsFor(message: $message)) instanceof Carbon => $this->later(message: $message, until: $waitsFor),
                $this->hadEnough(message: $message) => $message->kind->isMarketing()
                    ? $this->hold(message: $message, reason: 'had_enough')
                    : $this->later(message: $message, until: now()->addDay()),
                default => $this->byTheFirstChannelThatReaches(message: $message, recipient: $recipient),
            };
        } catch (Throwable $failure) {
            report($failure);

            return $this->tryAgain(message: $message);
        }
    }

    /** One message to whoever is trying it out, with no line in the outbox: nothing is counted and nobody's consent is asked, so the caller names who that may be. */
    public function sample(CustomerMessage $message, MessageRecipient $recipient, string $channel): bool
    {
        return $recipient->isReachedBy(channel: $channel) && $this->inTheShopOfTheReader(
            message: $message,
            recipient: $recipient,
            channel: $channel,
            callback: fn (): bool => $this->sendOver(message: $message, recipient: $recipient, channel: $channel) === true,
        );
    }

    private function waitsFor(CustomerMessage $message): ?Carbon
    {
        return $message->kind->isMarketing() ? $this->rules->offersWaitUntil(now: now()) : null;
    }

    /** Whether the person got the highest number already, of this kind or, for an offer, of all offers together. */
    private function hadEnough(CustomerMessage $message): bool
    {
        $got = CustomerMessage::query()
            ->where('recipient', $message->recipient)
            ->where('status', CustomerMessage::SENT)
            ->where('sent_at', '>=', now()->subDays(MessageRules::DAYS_COUNTED))
            ->toBase()
            ->pluck('kind');
        $offers = $got->filter(static fn (string $kind): bool => MessageKind::from($kind)->isMarketing());

        return $got->filter(static fn (string $kind): bool => $kind === $message->kind->value)->count() >= $this->rules->most(kind: $message->kind)
            || ($message->kind->isMarketing() && $offers->count() >= $this->rules->mostOffers());
    }

    private function byTheFirstChannelThatReaches(CustomerMessage $message, MessageRecipient $recipient): string
    {
        $reason = 'no_channel';

        foreach ($this->channelsOf(message: $message) as $channel) {
            if (!$recipient->isReachedBy(channel: $channel)) {
                continue;
            }
            $reason = $reason === 'no_channel' ? 'no_yes' : $reason;
            if (!$this->mayWrite(message: $message, recipient: $recipient, channel: $channel)) {
                continue;
            }

            $outcome = $this->inTheShopOfTheReader(message: $message, recipient: $recipient, channel: $channel, callback: fn (): ?bool => $this->sendOver(message: $message, recipient: $recipient, channel: $channel));
            if ($outcome === null) {
                if ($message->kind === MessageKind::BackInStock) {
                    app(StockCameBack::class)->waitsAgain(message: $message);
                }

                return $this->hold(message: $message, reason: 'no_longer_true');
            }
            if ($outcome) {
                $message->update(['status' => CustomerMessage::SENT, 'channel' => $channel, 'reason' => null, 'sent_at' => now(), 'attempts' => $message->attempts + 1]);

                return 'sent';
            }
            $reason = 'not_taken';
        }

        return $reason === 'not_taken' ? $this->tryAgain(message: $message) : $this->hold(message: $message, reason: $reason);
    }

    /** @return list<string> */
    private function channelsOf(CustomerMessage $message): array
    {
        $chosen = $message->facts['channels'] ?? null;

        return is_array($chosen) ? array_values(array_intersect($chosen, MarketingConsent::CHANNELS)) : $this->rules->channelsOf(kind: $message->kind);
    }

    /** An offer needs the person's own yes, and a rule that asks for it: where nobody is asked yet, no offer of this kind leaves at all. */
    private function mayWrite(CustomerMessage $message, MessageRecipient $recipient, string $channel): bool
    {
        $purpose = $message->purpose();
        $market = $this->marketOf(message: $message);

        return $purpose === null || (
            $this->consent->enabled()
            && ($this->consent->allowsPerson(customerId: $recipient->customerId, email: $recipient->email, market: $market, channel: $channel, purpose: $purpose)
                || ($purpose === MarketingConsent::PURPOSE_NEWSLETTER && $this->consent->takesTheListForAYes(customerId: $recipient->customerId, email: (string) $recipient->email, market: $market)))
            && !$this->stop->skips(channel: $channel, type: $message->kind->typeOn(channel: $channel), country: $market)
        );
    }

    /** @return bool|null whether the channel took it, or null when there is nothing left to say */
    private function sendOver(CustomerMessage $message, MessageRecipient $recipient, string $channel): ?bool
    {
        $writer = $this->writerOf(kind: $message->kind);
        $draft = $writer->draft(message: $message);
        if ($draft === null) {
            return null;
        }
        $opened = $message->exists ? $this->through(message: $message, draft: $draft) : $draft;

        return match ($channel) {
            MarketingConsent::CHANNEL_PUSH => $this->push(message: $message, recipient: $recipient, draft: $opened),
            MarketingConsent::CHANNEL_EMAIL => $this->mail(message: $message, recipient: $recipient, draft: $opened, writer: $writer),
            MarketingConsent::CHANNEL_WHATSAPP => $this->whatsApp(message: $message, recipient: $recipient, draft: $opened),
            default => false,
        };
    }

    private function push(CustomerMessage $message, MessageRecipient $recipient, MessageDraft $draft): bool
    {
        $isInAShop = StorefrontResolver::fromConfig()->isEnabled();

        return app(PushToOneDevice::class)->send(fcmToken: (string) $recipient->pushToken, data: $draft->push + [
            'title' => $draft->title,
            'description' => $draft->text,
            'image' => $draft->image,
            'type' => 'notification',
            'page' => $draft->link,
            'told_when_opened' => $draft->link,
            'storefront' => $isInAShop ? (string) $message->market : '',
        ]);
    }

    private function mail(CustomerMessage $message, MessageRecipient $recipient, MessageDraft $draft, WritesAMessage $writer): bool
    {
        $email = (string) $recipient->email;
        $isSent = app(SendsWithinABudget::class)->send(
            channel: NotificationAttemptLog::CHANNEL_MAIL,
            templateKey: $message->kind->typeOn(channel: MarketingConsent::CHANNEL_EMAIL),
            recipientType: 'customer',
            sentTo: $email,
            send: function () use ($message, $recipient, $draft, $writer, $email): bool {
                app(MailAccount::class)->forThisMessage(callback: fn () => $writer->mail(
                    email: $email,
                    draft: $draft,
                    unsubscribeUrl: $this->wayOut(message: $message, recipient: $recipient, channel: MarketingConsent::CHANNEL_EMAIL),
                ));

                return true;
            },
            succeeded: static fn (mixed $answer): bool => $answer === true,
        );

        return $isSent === true;
    }

    private function whatsApp(CustomerMessage $message, MessageRecipient $recipient, MessageDraft $draft): bool
    {
        $mapping = $this->templates->of(event: $message->kind->typeOn(channel: MarketingConsent::CHANNEL_WHATSAPP));
        if ($mapping === null) {
            return false;
        }

        $words = [
            'customer.full_name' => $recipient->name,
            'customer.f_name' => strtok((string) $recipient->name, ' ') ?: '',
            'message.title' => $draft->title,
            'message.text' => $draft->text,
            'message.link' => $draft->link,
            MarketingUnsubscribeLink::TEMPLATE_FIELD => $this->wayOut(message: $message, recipient: $recipient, channel: MarketingConsent::CHANNEL_WHATSAPP),
        ] + $draft->words;

        try {
            $this->templates->send(
                mapping: $mapping,
                phone: (string) $recipient->phone,
                name: $recipient->name,
                fill: static fn (string $field): mixed => $words[$field] ?? null,
                needsAWayOut: $message->kind->isMarketing(),
            );
        } catch (Throwable $refusal) {
            report($refusal);

            return false;
        }

        return true;
    }

    private function wayOut(CustomerMessage $message, MessageRecipient $recipient, string $channel): ?string
    {
        $purpose = $message->purpose();
        if ($purpose === null) {
            return null;
        }
        $about = ['market' => $this->marketOf(message: $message), 'channel' => $channel, 'purpose' => $purpose];

        return $recipient->customerId === null
            ? MarketingUnsubscribeLink::forEmail(...$about, email: (string) $recipient->email)
            : MarketingUnsubscribeLink::forCustomer(...$about, customerId: $recipient->customerId, sentTo: $channel === MarketingConsent::CHANNEL_EMAIL ? $recipient->email : null);
    }

    /** The link of a message passes by the shop, which writes down that it was opened, and goes on to its page. */
    private function through(CustomerMessage $message, MessageDraft $draft): MessageDraft
    {
        return new MessageDraft(
            title: $draft->title,
            text: $draft->text,
            link: URL::signedRoute('customer-message.open', ['message' => $message->id]),
            image: $draft->image,
            push: $draft->push,
            words: $draft->words,
            letter: $draft->letter,
        );
    }

    /** The page a message leads to, in the shop it speaks for. */
    public function pageOf(CustomerMessage $message): ?string
    {
        $recipient = MessageRecipient::of(message: $message);

        return $recipient === null ? null : $this->inTheShopOfTheReader(
            message: $message,
            recipient: $recipient,
            channel: (string) $message->channel,
            callback: fn (): ?string => $this->writerOf(kind: $message->kind)->page(message: $message),
        );
    }

    public function writerOf(MessageKind $kind): WritesAMessage
    {
        return app(match ($kind) {
            MessageKind::BackInStock => BackInStock::class,
            MessageKind::PriceDrop => PriceDrop::class,
            MessageKind::ReviewInvitation => ReviewInvitation::class,
            MessageKind::Campaign => WordsToAGroup::class,
            default => OrderNews::class,
        });
    }

    private function inTheShopOfTheReader(CustomerMessage $message, MessageRecipient $recipient, string $channel, Closure $callback): mixed
    {
        $shop = StorefrontResolver::fromConfig()->contextOfRecordedCountry(countryCode: $message->market);
        $written = fn (): mixed => app(MessageLanguage::class)->write(language: $this->languageOf(recipient: $recipient, channel: $channel), callback: $callback);

        return $shop === null || !StorefrontResolver::fromConfig()->isEnabled()
            ? $written()
            : $shop->serve(callback: static fn (): mixed => app(StorefrontCurrency::class)->within(country: $shop->storefront, callback: $written));
    }

    /**
     * A phone is written to in the language of its app. The language of an account is English until an app says otherwise, so a letter follows it only where the shops
     * have languages of their own, as every other letter does.
     */
    private function languageOf(MessageRecipient $recipient, string $channel): ?string
    {
        if ($channel === MarketingConsent::CHANNEL_PUSH && $recipient->appLanguage !== null) {
            return $recipient->appLanguage;
        }

        return StorefrontResolver::fromConfig()->isEnabled() && $recipient->email !== null
            ? app(MessageLanguage::class)->of(userType: 'customer', sentTo: $recipient->email)
            : null;
    }

    private function marketOf(CustomerMessage $message): string
    {
        return MarketingMarket::ofTheShop(country: $message->market, customerId: $message->customer_id);
    }

    private function hold(CustomerMessage $message, string $reason): string
    {
        $message->update(['status' => CustomerMessage::HELD, 'reason' => $reason]);

        return 'held';
    }

    private function later(CustomerMessage $message, Carbon $until): string
    {
        $message->update(['status' => CustomerMessage::WAITING, 'not_before' => $until]);

        return 'later';
    }

    private function tryAgain(CustomerMessage $message): string
    {
        $attempts = $message->attempts + 1;
        $isOver = $attempts >= self::ATTEMPTS;
        $message->update([
            'status' => $isOver ? CustomerMessage::FAILED : CustomerMessage::WAITING,
            'reason' => 'not_taken',
            'attempts' => $attempts,
            'not_before' => $isOver ? null : now()->addMinutes(self::MINUTES_BETWEEN_ATTEMPTS * $attempts),
        ]);

        return $isOver ? 'failed' : 'later';
    }
}
