<?php

namespace App\Services\Marketing;

use Illuminate\Container\Attributes\Singleton;

/**
 * The marketing choice a customer makes on the registration form and changes on their account page (A2-13).
 *
 * The consent store records a decision, who made it, where and when, and refuses to be overwritten -- but until this, the only place a
 * customer could make one was the newsletter box. Registration asked nothing, and an account page showed nothing, so a customer who had
 * ticked nothing could not be told apart from a customer nobody had asked.
 *
 * This is the one place that reads a form's answer and files it:
 *
 *  - **Registration files a GRANT and never a refusal.** A box left unticked is not a decision -- the customer may not have read it -- and
 *    an `opt_in` market needs no row to withhold a send. Writing "withdrawn" for an untouched box would claim a decision nobody made.
 *  - **The account page files BOTH.** A customer who unticks a box there is deciding, and that is a withdrawal of the grant they hold; one
 *    who ticks it grants. Nothing is written where the answer is already what is recorded, because the store is append-only and a row per
 *    page save would turn a trail into noise.
 *  - **Every row is scoped** by {@see MarketingConsentRecorder}, so the storefront and the selling company are on it without this having
 *    to pass them.
 *
 * **It is dormant twice over**: `marketing.consent.ask_on_the_forms` ships off, and it asks nothing while the consent gate itself is off,
 * which it is until both its own switch is on and its table exists. With either off {@see offered()} is false, the forms draw nothing, and this writes nothing -- which is the Saudi
 * platform exactly as it runs today.
 */
#[Singleton]
final class MarketingConsentChoice
{
    /** The field a form uses for a channel: `marketing_consent_email`. */
    public const FIELD_PREFIX = 'marketing_consent_';

    public function __construct(
        private readonly MarketingConsentGate $gate,
        private readonly MarketingConsentRecorder $recorder,
    ) {
    }

    /**
     * Whether the forms ask at all.
     *
     * False while this switch is off AND false while the consent gate itself is off, which includes the table not existing: a store that
     * asks a customer for a decision it would not then honour is worse than a store that does not ask.
     */
    public function offered(): bool
    {
        return (bool) config('marketing.consent.ask_on_the_forms', false) && $this->gate->enabled();
    }

    /**
     * The channels a form asks about, in the order it shows them: the configured list, narrowed to channels the store knows.
     *
     * @return list<string>
     */
    public function channels(): array
    {
        $configured = (array) config('marketing.consent.channels_on_the_forms', [MarketingConsent::CHANNEL_EMAIL]);

        return array_values(array_intersect(
            array_map(static fn (mixed $channel): string => strtolower(trim((string) $channel)), $configured),
            MarketingConsent::CHANNELS,
        ));
    }

    /**
     * What `GET api/v1/config` tells an app about this question, and NOTHING while the forms ask nothing (A2-13).
     *
     * The app has to know three things before it can show a box: whether to ask at all, which channels to ask about, and what to call
     * the field it posts. The third is the one a build must not invent: the field name is this service's own
     * ({@see fieldFor()}), so an app that reads it here cannot drift from the server that reads the answer.
     *
     * ABSENT, not false, while the forms switch or the consent gate is off -- which is every installation today. The config answer of
     * such a platform is byte for byte the answer it gives now, and the recorded shape of that answer
     * (`docs/gcc/customer-v1-shapes/config.json`) does not move.
     *
     * @return array{marketing_consent?: array{ask: bool, purpose: string, channels: list<string>, fields: array<string, string>}}
     */
    public function apiAsk(): array
    {
        if (!$this->offered()) {
            return [];
        }

        $channels = $this->channels();

        return ['marketing_consent' => [
            'ask' => true,
            'purpose' => $this->purpose(),
            'channels' => $channels,
            'fields' => array_combine($channels, array_map($this->fieldFor(...), $channels)),
        ]];
    }

    /**
     * What this customer currently holds, for an account page to show ticked, and NOTHING while the forms ask nothing (A2-13).
     *
     * The website's account page reads {@see holdsAGrant()} per channel while it renders the boxes; an app has no such moment, so the
     * answer it already asks for -- `GET api/v1/customer/info` -- carries the same reading. Keyed by channel so an app does not have to
     * know the order the channels were listed in, and it is the HELD state and not the last decision: a grant then a withdrawal reads
     * false, which is what a box must show.
     *
     * ABSENT, not an empty map, while the forms switch or the consent gate is off -- which is every installation today, so the recorded
     * shape of that answer (`docs/gcc/customer-v1-shapes/customer-info.json`) does not move.
     *
     * @return array{marketing_consent?: array<string, bool>}
     */
    public function apiHeldBy(int $customerId): array
    {
        if (!$this->offered()) {
            return [];
        }

        $held = [];

        foreach ($this->channels() as $channel) {
            $held[$channel] = $this->holdsAGrant(customerId: $customerId, channel: $channel);
        }

        return ['marketing_consent' => $held];
    }

    /** The purpose the forms ask about: one choice a customer can understand, and the purpose the newsletter already uses. */
    public function purpose(): string
    {
        return MarketingConsent::PURPOSE_NEWSLETTER;
    }

    /** The name of the form field for a channel. */
    public function fieldFor(string $channel): string
    {
        return self::FIELD_PREFIX . strtolower(trim($channel));
    }

    /** Whether this customer holds a grant for a channel now, which is what the account page shows ticked. */
    public function holdsAGrant(int $customerId, string $channel): bool
    {
        if (!$this->offered()) {
            return false;
        }

        return $this->gate->allowsCustomer(
            customerId: $customerId,
            market: MarketingMarket::forCustomer(customerId: $customerId),
            channel: $channel,
            purpose: $this->purpose(),
        ) && $this->gate->choiceAlreadyRecorded(
            customerId: $customerId,
            email: null,
            market: MarketingMarket::forCustomer(customerId: $customerId),
            channel: $channel,
            purpose: $this->purpose(),
        );
    }

    /**
     * Files the answers of the registration form: a grant per ticked channel, nothing for the rest.
     *
     * @param array<string, mixed> $input
     *
     * @return int how many rows were written
     */
    public function recordAtRegistration(int $customerId, array $input): int
    {
        return $this->record(customerId: $customerId, input: $input, source: MarketingConsent::SOURCE_REGISTRATION, mayWithdraw: false);
    }

    /**
     * Files the answers of the account page: a grant per ticked channel, a withdrawal per channel unticked that held a grant.
     *
     * @param array<string, mixed> $input
     *
     * @return int how many rows were written
     */
    public function recordOnTheAccountPage(int $customerId, array $input): int
    {
        return $this->record(customerId: $customerId, input: $input, source: MarketingConsent::SOURCE_ACCOUNT_PAGE, mayWithdraw: true);
    }

    /** @param array<string, mixed> $input */
    private function record(int $customerId, array $input, string $source, bool $mayWithdraw): int
    {
        if (!$this->offered()) {
            return 0;
        }

        $market = MarketingMarket::forCustomer(customerId: $customerId);
        $written = 0;

        foreach ($this->channels() as $channel) {
            $ticked = filter_var($input[$this->fieldFor($channel)] ?? false, FILTER_VALIDATE_BOOLEAN);
            $holds = $this->holdsAGrant(customerId: $customerId, channel: $channel);

            if ($ticked === $holds) {
                continue;
            }

            if ($ticked) {
                $this->recorder->grantForCustomer(
                    customerId: $customerId,
                    market: $market,
                    channel: $channel,
                    purpose: $this->purpose(),
                    source: $source,
                );
                $written++;

                continue;
            }

            if ($mayWithdraw) {
                $this->recorder->withdraw(
                    subjectHash: MarketingSubject::forCustomer(customerId: $customerId),
                    customerId: $customerId,
                    market: $market,
                    channel: $channel,
                    purpose: $this->purpose(),
                    source: $source,
                );
                $written++;
            }
        }

        return $written;
    }
}
