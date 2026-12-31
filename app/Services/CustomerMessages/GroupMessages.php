<?php

namespace App\Services\CustomerMessages;

use App\Models\Admin;
use App\Models\CustomerMessage;
use App\Models\GroupMessage;
use App\Models\User;
use App\Services\Audience\Audiences;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Marketing\MarketingMarket;
use App\Services\Marketing\MarketingSubject;
use App\Services\Marketing\Newsletter;
use App\Services\Notification\NewsletterMarkets;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Messages the administration writes to a group: each person of the group gets a line in the outbox, and from there on every rule of every other message holds, the
 * yes of the person, the hours, the highest number and one channel.
 */
final class GroupMessages
{
    /** The channels a message to one person can take. */
    public const CHANNELS = [MarketingConsent::CHANNEL_PUSH, MarketingConsent::CHANNEL_EMAIL, MarketingConsent::CHANNEL_WHATSAPP];

    /** How many people one run puts down, so the messages that are waiting already never stand behind a large group. */
    private const PEOPLE_PER_RUN = 1000;

    public function __construct(
        private readonly MessageOutbox $outbox,
        private readonly Audiences $audiences,
        private readonly Newsletter $newsletter,
        private readonly NewsletterMarkets $list,
        private readonly MarketingConsentGate $consent,
        private readonly CustomerMessenger $messenger,
    ) {
    }

    public static function isReady(): bool
    {
        return MessageOutbox::isReady() && Schema::hasTable('group_messages');
    }

    /** Why nothing can leave now, in words, or null when it can. */
    public function whatIsMissing(): ?string
    {
        return match (true) {
            !$this->outbox->takes(kind: MessageKind::Campaign) => translate('messages_to_a_group_are_switched_off'),
            !$this->consent->enabled() => translate('no_offer_leaves_yet_because_customers_are_not_asked_for_their_consent_on_this_installation'),
            default => null,
        };
    }

    public function schedule(GroupMessage $message, ?Carbon $at): void
    {
        GroupMessage::query()->whereKey($message->id)->where('status', GroupMessage::DRAFT)->update(['status' => GroupMessage::SCHEDULED, 'leaves_at' => $at ?? now()]);
        $message->refresh();
    }

    /** Whoever was not written to yet will not be. */
    public function stop(GroupMessage $message): void
    {
        $message->update(['status' => GroupMessage::STOPPED]);
        CustomerMessage::query()
            ->where('kind', MessageKind::Campaign->value)
            ->where('subject_id', $message->id)
            ->where('status', CustomerMessage::WAITING)
            ->update(['status' => CustomerMessage::HELD, 'reason' => 'stopped']);
    }

    /** Puts down a line for everybody of the groups whose hour has come. */
    public function gatherThoseThatAreDue(): int
    {
        if (!self::isReady() || $this->whatIsMissing() !== null) {
            return 0;
        }
        $due = GroupMessage::query()
            ->whereIn('status', [GroupMessage::SCHEDULED, GroupMessage::LEAVING])
            ->where('leaves_at', '<=', now())
            ->orderBy('leaves_at')
            ->first();

        return $due === null ? 0 : $this->gather(message: $due);
    }

    /**
     * Sends it to the employee who wrote it and to nobody else: to the address and the number of their own account of the panel, and to the phone on which they are
     * signed in to the shop under the same address.
     *
     * @return array<string, bool> channel => whether it was taken
     */
    public function tryOut(GroupMessage $message, Admin $employee): array
    {
        $account = User::query()->where('email', $employee->email)->first();
        $recipient = new MessageRecipient(
            customerId: null,
            name: (string) $employee->name,
            email: $employee->email,
            phone: trim((string) $employee->phone) ?: null,
            pushToken: trim((string) $account?->cm_firebase_token) ?: null,
            appLanguage: $account?->app_language,
        );
        $sample = new CustomerMessage(['kind' => MessageKind::Campaign, 'subject_id' => $message->id, 'market' => $message->market]);

        return Collection::make($message->channels)
            ->mapWithKeys(fn (string $channel): array => [$channel => $this->messenger->sample(message: $sample, recipient: $recipient, channel: $channel)])
            ->all();
    }

    private function gather(GroupMessage $message): int
    {
        $isTheList = $message->audience === Audiences::NEWSLETTER;
        $people = $isTheList ? $this->readersAfter(message: $message) : $this->customersAfter(message: $message);
        $new = 0;

        foreach ($people as $person) {
            $new += (int) $this->outbox->put(
                kind: MessageKind::Campaign,
                about: "group:{$message->id}",
                customerId: $person['customer_id'],
                email: $person['email'],
                market: $message->market,
                subjectId: $message->id,
                facts: $isTheList
                    ? ['channels' => [MarketingConsent::CHANNEL_EMAIL], 'subscription' => $person['at']]
                    : ['channels' => $message->channels],
            );
        }
        GroupMessage::query()->whereKey($message->id)->where('status', '!=', GroupMessage::STOPPED)->update([
            'status' => $people->count() < self::PEOPLE_PER_RUN ? GroupMessage::LEFT : GroupMessage::LEAVING,
            'gathered_to' => max($message->gathered_to, (int) $people->max('at')),
        ]);

        return $new;
    }

    /** @return Collection<int, array{at: int, customer_id: int|null, email: string|null}> */
    private function customersAfter(GroupMessage $message): Collection
    {
        return $this->audiences->customersOf(audience: $message->audience, market: $message->market)
            ->where('users.id', '>', $message->gathered_to)
            ->orderBy('users.id')
            ->limit(self::PEOPLE_PER_RUN)
            ->pluck('users.id')
            ->map(static fn (mixed $id): array => ['at' => (int) $id, 'customer_id' => (int) $id, 'email' => null]);
    }

    /**
     * The addresses on the list of this shop. The line of the outbox keeps no address, so it names the row of the list.
     *
     * @return Collection<int, array{at: int, customer_id: int|null, email: string|null}>
     */
    private function readersAfter(GroupMessage $message): Collection
    {
        $market = MarketingMarket::ofTheShop(country: $message->market);
        $readers = $this->newsletter->readersOf(market: $market);

        return $this->list->rowsAfter(market: $market, rowId: $message->gathered_to)
            ->map(static fn (string $email, int $id): array => ['at' => $id, 'reader' => $readers->get(MarketingSubject::forEmail(email: $email))])
            ->filter(static fn (array $row): bool => $row['reader'] !== null)
            ->take(self::PEOPLE_PER_RUN)
            ->map(static fn (array $row): array => ['at' => $row['at'], 'customer_id' => $row['reader']['customer_id'], 'email' => $row['reader']['email']])
            ->values();
    }
}
