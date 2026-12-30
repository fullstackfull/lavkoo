<?php

namespace App\Services\Marketing;

use App\Mail\NewsletterMail;
use App\Models\NewsletterDelivery;
use App\Models\User;
use App\Services\Identity\CustomerEmail;
use App\Services\Notification\NewsletterMarkets;
use App\Services\Notification\NotificationTypeRegistry;
use App\Services\Storefront\StorefrontMarketingStop;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * An issue of one shop's newsletter: who may be sent it, and the one message each of them gets (I1-05, I1-08).
 *
 * THE LIST IS THE SHOP'S OWN. An address belongs to the shop it was typed at ({@see NewsletterMarkets}), and an address on the lists of two
 * shops is a reader of both.
 *
 * THE CONSENT IS ASKED PER PERSON, about the newsletter by e-mail at that shop, by every name the person is known under. An address anybody
 * typed into the box is not that person agreeing, so in a market that asks for consent first it is on the list and is not written to. Under the
 * rule of the panel it is, except where the law of the country fixes the rule ({@see MarketingConsentGate::takesTheListForAYes()}).
 *
 * ONE PERSON, ONE MESSAGE PER ISSUE. A person is their address however it is spelled, with the account it belongs to when it belongs to one,
 * so somebody who signed up as a visitor and again when signed in is one reader. The record of who was sent an issue is written first and is
 * unique, so a run that died is run again and reaches only the rest.
 *
 * A MESSAGE THAT FAILED IS NOT ONE THAT WAS SENT, and it is recorded as what it is. An error does not say whether the server had the message
 * before it, so nobody is written to again on their own account: an operator who knows that the server was down says so, and the people whose
 * message failed are then written to.
 */
final class Newsletter
{
    /** How many addresses one question to the database names. */
    private const ADDRESSES_PER_QUERY = 500;

    public function __construct(
        private readonly NewsletterMarkets $lists,
        private readonly MarketingConsentGate $consentGate,
        private readonly StorefrontMarketingStop $marketingStop,
    ) {
    }

    /** Why no issue may be sent for this shop now, for the person who asked for one, or null when it may. */
    public function refusal(string $market): ?string
    {
        $homeMarket = MarketingMarket::homeMarket();
        $severalShops = StorefrontResolver::fromConfig()->isEnabled();

        return match (true) {
            !config('marketing.newsletter.enabled') => 'The newsletter is switched off (GCC_MARKETING_NEWSLETTER).',
            !$this->consentGate->enabled() => 'Marketing consent is switched off (GCC_MARKETING_CONSENT), '
                . 'so nobody would be asked about and no unsubscribe link would hold.',
            !Schema::hasTable(NewsletterDelivery::TABLE) => 'There is nowhere to record who was sent an issue: run the migrations first.',
            !$severalShops && $market !== $homeMarket => "This platform is one shop, so it has one list: leave --market out, or say {$homeMarket}.",
            $severalShops && !$this->lists->applies() => 'The list does not say which shop an address signed up at: run the migrations first.',
            $this->mayNotSell(market: $market) => "The {$market} shop may not sell now, so nobody is invited to it.",
            default => null,
        };
    }

    /**
     * Everybody on this shop's list, each once.
     *
     * @return Collection<string, array{email: string, customer_id: int|null}> keyed by the hash the consent record names the address by
     */
    public function readersOf(string $market): Collection
    {
        $addresses = $this->lists->addressesOf(market: $market)
            ->keyBy(static fn (string $email): string => MarketingSubject::forEmail(email: $email));

        $accounts = $addresses->chunk(self::ADDRESSES_PER_QUERY)->flatMap(
            static fn (Collection $some): Collection => User::query()
                ->whereIn('email', $some->values()->flatMap(CustomerEmail::spellingsOf(...))->unique()->all())
                ->pluck('id', 'email')
                ->mapWithKeys(static fn (int $id, string $email): array => [MarketingSubject::forEmail(email: $email) => $id]),
        );

        return $addresses->map(static fn (string $email, string $subjectHash): array => [
            'email' => $email,
            'customer_id' => $accounts->get($subjectHash),
        ]);
    }

    /**
     * The delivery on record for each of these readers that this issue was begun for.
     *
     * @param Collection<string, array{email: string, customer_id: int|null}> $readers
     * @return Collection<string, object{subject_hash: string, sent_at: string|null, failed_at: string|null}> keyed as the readers are
     */
    public function deliveriesTo(string $issue, string $market, Collection $readers): Collection
    {
        return $this->deliveriesOf(issue: $issue, market: $market)->toBase()
            ->get(['subject_hash', 'sent_at', 'failed_at'])
            ->keyBy('subject_hash')
            ->intersectByKeys($readers);
    }

    /** @param array{email: string, customer_id: int|null} $reader */
    public function mayBeSentTo(array $reader, string $market): bool
    {
        return $this->consentGate->allowsPerson(
            customerId: $reader['customer_id'],
            email: $reader['email'],
            market: $market,
            channel: MarketingConsent::CHANNEL_EMAIL,
            purpose: MarketingConsent::PURPOSE_NEWSLETTER,
        ) || $this->consentGate->takesTheListForAYes(customerId: $reader['customer_id'], email: $reader['email'], market: $market);
    }

    /**
     * Sends this issue to one reader, and says whether it did. The consent and the stop are asked again here, because a long run gives people
     * time to say no and an operator time to close a shop.
     *
     * @param array{email: string, customer_id: int|null} $reader
     * @param bool $retryFailed whether a reader whose message failed in an earlier run is written to again
     */
    public function send(string $issue, string $market, string $subject, string $text, array $reader, bool $retryFailed = false): bool
    {
        if ($this->mayNotSell(market: $market) || !$this->mayBeSentTo(reader: $reader, market: $market)) {
            return false;
        }
        if (!$this->claim(issue: $issue, market: $market, email: $reader['email'], retryFailed: $retryFailed)) {
            return false;
        }

        $delivery = $this->deliveriesOf(issue: $issue, market: $market)->where('subject_hash', MarketingSubject::forEmail(email: $reader['email']));

        try {
            $this->mail(market: $market, subject: $subject, text: $text, reader: $reader);
        } catch (Throwable $exception) {
            $delivery->update(['failed_at' => now()]);

            throw $exception;
        }
        $delivery->update(['sent_at' => now()]);

        return true;
    }

    /** @param array{email: string, customer_id: int|null} $reader */
    private function mail(string $market, string $subject, string $text, array $reader): void
    {
        $shop = MarketingConsentScope::storefrontOf(market: $market);

        MarketingStorefront::mail(
            country: $shop,
            email: $reader['email'],
            send: fn () => Mail::to($reader['email'])->send(new NewsletterMail(
                title: $subject,
                text: $text,
                unsubscribeUrl: $this->unsubscribeUrl(reader: $reader, market: $market),
                storefront: $shop,
            )),
        );
    }

    /**
     * Written before the message leaves. False when the record holds this person already, whichever run wrote it, unless their message failed and
     * this run writes to those again: the update takes a failed row from every other run at once.
     */
    private function claim(string $issue, string $market, string $email, bool $retryFailed): bool
    {
        $person = MarketingSubject::forEmail(email: $email);
        $isNew = NewsletterDelivery::query()->insertOrIgnore([
            'market' => $market,
            'issue' => $issue,
            'subject_hash' => $person,
            'claimed_at' => now(),
        ]) === 1;

        return $isNew || ($retryFailed && $this->deliveriesOf(issue: $issue, market: $market)
            ->where('subject_hash', $person)
            ->whereNotNull('failed_at')
            ->update(['claimed_at' => now(), 'failed_at' => null]) === 1);
    }

    /** @return Builder<NewsletterDelivery> */
    private function deliveriesOf(string $issue, string $market): Builder
    {
        return NewsletterDelivery::query()->where('market', $market)->where('issue', $issue);
    }

    /**
     * It names the address and, where there is one, the account: the list holds the address, and the account may leave it.
     *
     * @param array{email: string, customer_id: int|null} $reader
     */
    private function unsubscribeUrl(array $reader, string $market): string
    {
        $message = ['market' => $market, 'channel' => MarketingConsent::CHANNEL_EMAIL, 'purpose' => MarketingConsent::PURPOSE_NEWSLETTER];

        return $reader['customer_id'] === null
            ? MarketingUnsubscribeLink::forEmail(...$message, email: $reader['email'])
            : MarketingUnsubscribeLink::forCustomer(...$message, customerId: $reader['customer_id'], sentTo: $reader['email']);
    }

    private function mayNotSell(string $market): bool
    {
        return $this->marketingStop->skips(channel: NotificationTypeRegistry::EMAIL, type: NotificationTypeRegistry::NEWSLETTER, country: $market);
    }
}
