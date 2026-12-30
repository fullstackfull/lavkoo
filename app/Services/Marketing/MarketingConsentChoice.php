<?php

namespace App\Services\Marketing;

use App\Services\Privacy\ConsentRules;
use Illuminate\Container\Attributes\Singleton;

/**
 * The marketing choice a customer makes on the registration form and changes on their account page (A2-13).
 *
 * The consent store records a decision, who made it, where and when, and refuses to be overwritten -- but until this, the only place a
 * customer could make one was the newsletter box. Registration asked nothing, and an account page showed nothing, so a customer who had
 * ticked nothing could not be told apart from a customer nobody had asked.
 *
 * This is the one place that reads a form's answer and files it, for the shop the form was filled in at ({@see MarketingMarket}):
 *
 *  - **One box is every marketing message of its channel.** It says "Send me offers and news by e-mail", so a tick files a grant for each
 *    marketing purpose of that channel and an empty box a refusal for each, a newsletter signed up for by name included. Every sender asks
 *    under a purpose of its own, and an answer filed under one of them alone would be an answer to one sender.
 *  - **A box that was SHOWN and left empty is a no, and it is written down.** In a market whose policy is opt-out, a purpose without a row is a
 *    purpose that is sent, so a customer who saw the question and did not tick it would be written to all the same.
 *  - **A box that was NOT shown is no answer.** A form that draws the box posts its field either way, `0` for an empty one; a page or an app
 *    that asked nothing posts no field, and what the customer said elsewhere stands.
 *  - **A save that changes nothing writes nothing**, because the store is append-only and a row per page save would turn a trail into noise.
 *  - **An answer may have to wait for its account.** A checkout asks at its address step and opens the account with the order, or when the money
 *    arrives: {@see answersToCarry()} is what the form keeps meanwhile and {@see recordTheCarriedAnswers()} files it. The words are kept with the
 *    answer, because a settlement speaks no visitor's language.
 *  - **A yes carries the words it was given to.** A page of this server draws {@see sentenceFor()} beside the box, so its grants record which
 *    sentence that was and a hash of it. An app draws words of its own, which this server has not seen, so its grants claim none.
 *  - **Every row is scoped** by {@see MarketingConsentRecorder}, so the storefront and the selling company are on it without this having
 *    to pass them.
 *
 * **Without the consent rule of the panel it is dormant twice over**: `marketing.consent.ask_on_the_forms` ships off, and it asks nothing while the consent gate itself is off,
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
     * The consent rule of the panel asks on them by itself, unless the owner chose to ask nobody. Without it, false while this switch is off AND false while the consent gate itself is off, which includes the table not existing: a store that
     * asks a customer for a decision it would not then honour is worse than a store that does not ask.
     */
    public function offered(): bool
    {
        $rules = app(ConsentRules::class);
        $isAsked = $rules->decidesMarketing() ? $rules->ofThisShop() !== ConsentRules::DO_NOT_ASK : (bool) config('marketing.consent.ask_on_the_forms', false);

        return $isAsked && $this->gate->enabled();
    }

    /**
     * The channels a form asks about, in the order it shows them: the configured list, narrowed to channels the store knows.
     *
     * @return list<string>
     */
    public function channels(): array
    {
        $configured = (array) config('marketing.consent.channels_on_the_forms', []);

        return array_values(array_intersect(
            array_map(static fn (mixed $channel): string => strtolower(trim((string) $channel)), $configured),
            MarketingConsent::CHANNELS,
        ));
    }

    /** Whether the forms show the box of this channel now, which is where a message that carries no link is refused. */
    public function asksAbout(string $channel): bool
    {
        return $this->offered() && in_array($channel, $this->channels(), true);
    }

    /**
     * What `GET api/v1/config` tells an app about this question, and NOTHING while the forms ask nothing (A2-13).
     *
     * The app has to know three things before it can show a box: whether to ask at all, which channels to ask about, and what to call
     * the field it posts. The third is the one a build must not invent: the field name is this service's own
     * ({@see fieldFor()}), so an app that reads it here cannot drift from the server that reads the answer.
     *
     * `purposes` is what the answer in a box is filed for, which is every marketing purpose. `purpose` is the single name the builds in use
     * read, and it keeps the value they were built against.
     *
     * ABSENT, not false, while the forms switch or the consent gate is off -- which is every installation today. The config answer of
     * such a platform is byte for byte the answer it gives now, and the recorded shape of that answer
     * (`docs/gcc/customer-v1-shapes/config.json`) does not move.
     *
     * @return array{marketing_consent?: array{ask: bool, purpose: string, purposes: list<string>, channels: list<string>, fields: array<string, string>}}
     */
    public function apiAsk(): array
    {
        if (!$this->offered()) {
            return [];
        }

        $channels = $this->channels();

        return ['marketing_consent' => [
            'ask' => true,
            'purpose' => MarketingConsent::PURPOSE_NEWSLETTER,
            'purposes' => MarketingConsent::PURPOSES,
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

    /** The name of the form field for a channel. */
    public function fieldFor(string $channel): string
    {
        return self::FIELD_PREFIX . strtolower(trim($channel));
    }

    /** The sentence this server draws beside the box of a channel, in the language being read. */
    public function sentenceFor(string $channel): string
    {
        return (string) translate(match ($channel) {
            'sms' => 'send_me_offers_and_news_by_sms',
            'whatsapp' => 'send_me_offers_and_news_by_whatsapp',
            'push' => 'send_me_offers_and_news_by_push',
            default => 'send_me_offers_and_news_by_email',
        });
    }

    /** Whether this customer said yes to a channel at the shop being served, which is what the account page shows ticked. */
    public function holdsAGrant(int $customerId, string $channel): bool
    {
        return $this->offered() && $this->gate->saidYesToTheChannel(
            customerId: $customerId,
            market: MarketingMarket::ofTheShopBeingServed(customerId: $customerId),
            channel: $channel,
        );
    }

    /**
     * Files the answers of the registration form.
     *
     * @param array<string, mixed> $input
     * @param bool $drewTheSentence whether the form that was answered is a page of this server, which shows {@see sentenceFor()}
     *
     * @return int how many rows were written
     */
    public function recordAtRegistration(int $customerId, array $input, bool $drewTheSentence = false): int
    {
        return $this->file(
            customerId: $customerId,
            answers: $this->answersToCarry(input: $input, drewTheSentence: $drewTheSentence),
            source: MarketingConsent::SOURCE_REGISTRATION,
        );
    }

    /**
     * Files the answers of the account page.
     *
     * @param array<string, mixed> $input
     * @param bool $drewTheSentence whether the form that was answered is a page of this server, which shows {@see sentenceFor()}
     *
     * @return int how many rows were written
     */
    public function recordOnTheAccountPage(int $customerId, array $input, bool $drewTheSentence = false): int
    {
        return $this->file(
            customerId: $customerId,
            answers: $this->answersToCarry(input: $input, drewTheSentence: $drewTheSentence),
            source: MarketingConsent::SOURCE_ACCOUNT_PAGE,
        );
    }

    /**
     * What a form answered, per channel, as it can be kept until the account it belongs to is there. A channel the form did not ask about is
     * left out, and nothing is kept while the forms ask nothing.
     *
     * Kept on this server's side only: the words of a yes are this server's own account of what it drew, not something a caller may say.
     *
     * @param array<string, mixed> $input
     * @param bool $drewTheSentence whether the form that was answered is a page of this server, which shows {@see sentenceFor()}
     *
     * @return array<string, array{yes: bool, text_version: ?string, text_hash: ?string}>
     */
    public function answersToCarry(array $input, bool $drewTheSentence = false): array
    {
        $answers = [];

        foreach ($this->offered() ? $this->channels() : [] as $channel) {
            $isYes = $this->answerIn(input: $input, channel: $channel);
            if ($isYes === null) {
                continue;
            }

            $namesItsWords = $isYes && $drewTheSentence;
            $answers[$channel] = [
                'yes' => $isYes,
                'text_version' => $namesItsWords ? $this->fieldFor(channel: $channel) . ':' . getDefaultLanguage() : null,
                'text_hash' => $namesItsWords ? hash('sha256', $this->sentenceFor(channel: $channel)) : null,
            ];
        }

        return $answers;
    }

    /**
     * Files, for the account a checkout has just opened, what {@see answersToCarry()} kept of its form.
     *
     * @param array<string, array{yes: bool, text_version: ?string, text_hash: ?string}>|null $answers null for a checkout that kept none
     *
     * @return int how many rows were written
     */
    public function recordTheCarriedAnswers(int $customerId, ?array $answers): int
    {
        return $this->file(customerId: $customerId, answers: $answers ?? [], source: MarketingConsent::SOURCE_REGISTRATION);
    }

    /** @param array<string, array{yes: bool, text_version: ?string, text_hash: ?string}> $answers */
    private function file(int $customerId, array $answers, string $source): int
    {
        if ($answers === [] || !$this->offered()) {
            return 0;
        }

        $market = MarketingMarket::ofTheShopBeingServed(customerId: $customerId);
        $written = 0;

        foreach ($answers as $channel => $answer) {
            $written += $answer['yes']
                ? $this->recorder->grantTheChannel(
                    customerId: $customerId,
                    market: $market,
                    channel: $channel,
                    source: $source,
                    textVersion: $answer['text_version'],
                    textHash: $answer['text_hash'],
                )
                : $this->recorder->withdrawFromTheChannel(
                    subjectHash: MarketingSubject::forCustomer(customerId: $customerId),
                    market: $market,
                    channel: $channel,
                    source: $source,
                    customerId: $customerId,
                );
        }

        return $written;
    }

    /**
     * What the customer answered in the box of a channel: ticked, shown and left empty, or null when the form showed no such box.
     *
     * @param array<string, mixed> $input
     */
    private function answerIn(array $input, string $channel): ?bool
    {
        $posted = $input[$this->fieldFor(channel: $channel)] ?? null;

        return is_scalar($posted) ? filter_var($posted, FILTER_VALIDATE_BOOLEAN) : null;
    }
}
