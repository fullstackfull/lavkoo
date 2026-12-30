<?php

namespace App\Services\Marketing;

use App\Models\CustomerMarketingConsent;
use App\Models\User;
use App\Services\Markets\MarketRegister;
use App\Services\Privacy\ConsentRules;
use App\Services\Storefront\StorefrontCountry;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

/**
 * May this marketing message be sent to this person?
 *
 * Every marketing sender asks here and nowhere else, so there is one answer in the whole application instead of one
 * per sender.
 *
 * WHILE THE FEATURE IS OFF THE ANSWER IS ALWAYS YES, and it is reached without reading the database: `enabled()` is
 * false, so no consent query is made, no address is looked up and the sender's own work is byte for byte what it was
 * before this class existed. That is what keeps Saudi behaviour where it is today, and it is what
 * MarketingConsentDormancyTest measures.
 *
 * With the feature on, the answer is the NEWEST decision for that subject, shop, channel and purpose, and the market a
 * sender passes is the market of the shop it writes for ({@see MarketingMarket}). ONE PERSON
 * MAY BE KNOWN BY MORE THAN ONE SUBJECT — a registered customer who checks out as a guest is a customer subject and an
 * address subject — so `allowsPerson` asks about every subject the sender knows, and a recorded NO on any of them
 * wins. Asking only one of them let a withdrawal recorded through an unsubscribe link be bypassed by the same person's
 * next cart on the other side of the login, which two independent reviews measured on both engines. The one way past the
 * no of an address is a newer yes in the account it is shown to belong to ({@see MarketingAddressRefusal}). When there is
 * no decision on any subject, the market's policy answers:
 *
 *   opt_in   no record means no send (the shipped default, for every market)
 *   opt_out  no record means send, until a withdrawal is recorded
 *
 * Which one applies is configuration, not a decision taken in this file: the owner's legal answer per market
 * (Discovery Q-15) is still open, and config/marketing.php is where it is written down when it arrives.
 */
final class MarketingConsentGate
{
    /**
     * Has the migration run? Remembered for the life of this instance: a request does not create the table halfway
     * through, and Schema::hasTable is a real information_schema query that was otherwise repeated for every customer
     * of a bulk send.
     */
    private ?bool $tableExists = null;

    /**
     * Is the gate in force? A switch AND the table. The switch is the consent rule of the panel ({@see ConsentRules}), or the environment of a server that was
     * switched on before there was one. The table is asked for because the code is deployed before its migration runs and a
     * missing table must mean "behave exactly as before", never an error in a mail command.
     */
    public function enabled(): bool
    {
        return (Config::get('marketing.consent.enabled') || app(ConsentRules::class)->decidesMarketing()) && $this->recordable();
    }

    /**
     * Can a decision be recorded at all, whatever the switch says?
     *
     * The unsubscribe route asks this rather than `enabled()`, and that is a DELIBERATE EXCEPTION to "the switch off
     * means nothing happens": a link that is already in somebody's inbox must still be able to remove consent after an
     * operator switches the feature off, because the alternative is a person who asked to be left alone and no record
     * of it. What the exception may never do is raise, which is why the table is checked here at all — with the table
     * absent the route answers its neutral page and writes nothing (found by an independent review, which measured a
     * QueryException out of the public route on both engines).
     */
    public function recordable(): bool
    {
        return $this->tableExists ??= Schema::hasTable('customer_marketing_consents');
    }

    /** May a marketing message of this channel and purpose go to this customer in this market? */
    public function allowsCustomer(int $customerId, string $market, string $channel, string $purpose): bool
    {
        return $this->allowsPerson(customerId: $customerId, email: null, market: $market, channel: $channel, purpose: $purpose);
    }

    /** The same question for a subject who has no account, such as a newsletter address or a guest's cart. */
    public function allowsEmail(string $email, string $market, string $channel, string $purpose): bool
    {
        return $this->allowsPerson(customerId: null, email: $email, market: $market, channel: $channel, purpose: $purpose);
    }

    /**
     * The question as a sender should ask it: about a PERSON, by every name the sender knows them under.
     *
     * A sender that knows both an account and an address must pass both. A withdrawal recorded under either one stops
     * the send, so unsubscribing from a reminder sent to an account also stops the next reminder for the same address
     * typed at a guest checkout, and the other way round.
     */
    public function allowsPerson(?int $customerId, ?string $email, string $market, string $channel, string $purpose): bool
    {
        if (!$this->enabled()) {
            return true;
        }

        return $this->decide(
            subjectHashes: $this->subjectHashesFor(customerId: $customerId, email: $email),
            customerId: $customerId,
            market: $market,
            channel: $channel,
            purpose: $purpose,
        );
    }

    /**
     * The newsletter, for an address that stands on the shop's own list. The list is filled by the form of the newsletter and by nothing else, so who stands on
     * it asked for it: under the rule of the panel that is a yes to this one letter, until a no. An address that was put there in another way cannot be told
     * apart, and the letter says how it is stopped. Where the law of the country fixes the rule, only an answer that was recorded counts.
     */
    public function allowsTheNewsletterToItsList(?int $customerId, string $email, string $market): bool
    {
        $question = ['market' => $market, 'channel' => MarketingConsent::CHANNEL_EMAIL, 'purpose' => MarketingConsent::PURPOSE_NEWSLETTER];
        if ($this->allowsPerson(...$question, customerId: $customerId, email: $email)) {
            return true;
        }

        return self::theListIsAnAnswerIn(market: $market)
            && $this->answerOf(...$question, subjectHashes: $this->subjectHashesFor(customerId: $customerId, email: $email), customerId: $customerId) !== false;
    }

    /** Whether to stand on the list of the newsletter is an answer in this market: the rule of the panel is in force there and no law fixes it. */
    public static function theListIsAnAnswerIn(string $market): bool
    {
        return app(ConsentRules::class)->isInForce() && !ConsentRules::isFixedIn(StorefrontCountry::of($market));
    }

    /**
     * Every name this person is known by, in one place so the two questions above cannot ask about different people.
     *
     * @return array<int, string>
     */
    private function subjectHashesFor(?int $customerId, ?string $email): array
    {
        $subjectHashes = [];

        if ($customerId) {
            $subjectHashes[] = MarketingSubject::forCustomer(customerId: $customerId);
        }

        if ($email !== null && $email !== '') {
            $subjectHashes[] = MarketingSubject::forEmail(email: $email);
        }

        return array_values(array_unique($subjectHashes));
    }

    /**
     * Has this person already said this, so that a form writing it again would only stack a duplicate row?
     *
     * Not the same question as allowsPerson: that one answers the market's policy when nobody has said anything, so in
     * an opt_out market it says yes to somebody who has never answered. This one looks only at what is written, and it
     * counts an unverified claim, so typing an address into the newsletter box twice records once. A WITHDRAWAL does
     * not count: after one, saying yes again is a new answer and has to be recorded. Nor does a yes older than a no
     * the customer's address said since, for the same reason.
     */
    public function choiceAlreadyRecorded(?int $customerId, ?string $email, string $market, string $channel, string $purpose): bool
    {
        if (!$this->enabled()) {
            return false;
        }

        foreach ($this->subjectHashesFor(customerId: $customerId, email: $email) as $subjectHash) {
            $latest = CustomerMarketingConsent::latestRecord(subjectHash: $subjectHash, market: $market, channel: $channel, purpose: $purpose);

            if ($latest !== null && $latest->decision !== CustomerMarketingConsent::DECISION_WITHDRAWN) {
                return !$customerId || !$this->addressHasRefusedSince(customerId: $customerId, market: $market, channel: $channel, purpose: $purpose);
            }
        }

        return false;
    }

    private function addressHasRefusedSince(int $customerId, string $market, string $channel, string $purpose): bool
    {
        $customer = User::query()->find($customerId);

        return $customer !== null
            && MarketingAddressRefusal::unanswered(customer: $customer, market: $market, channel: $channel, purpose: $purpose) !== null;
    }

    /**
     * Whether this customer's newest answer about a WHOLE channel, at the shop of this market, is a yes: what the box of the channel shows.
     *
     * Not the question a sender asks. A newsletter sign-up lets the newsletter through and leaves the box empty, because the box says more than
     * the newsletter, and a customer nobody asked holds nothing even where the market's policy lets a message go out.
     *
     * A yes that the no of the customer's own address still overrules is not shown as one: the box says what is in force.
     */
    public function saidYesToTheChannel(int $customerId, string $market, string $channel): bool
    {
        $saidYes = $this->enabled() && CustomerMarketingConsent::latestAnswerAboutTheChannel(
            subjectHash: MarketingSubject::forCustomer(customerId: $customerId),
            market: $market,
            channel: $channel,
        )?->granted() === true;
        $customer = $saidYes ? User::query()->find($customerId) : null;

        return $saidYes
            && ($customer === null || !MarketingAddressRefusal::standsAgainstTheChannel(customer: $customer, market: $market, channel: $channel));
    }

    /** The policy in force for a market: what an unanswered question means there. The rule of the panel comes before what the environment says. */
    public function policyFor(string $market): string
    {
        $rules = app(ConsentRules::class);

        if ($rules->isInForce() || ConsentRules::isFixedIn(StorefrontCountry::of($market))) {
            return $rules->of(storefront: $market) === ConsentRules::ASK_FIRST ? MarketingConsent::POLICY_OPT_IN : MarketingConsent::POLICY_OPT_OUT;
        }

        $perMarket = Config::get('marketing.consent.policies.' . MarketingConsent::market($market));
        $isAnswered = is_string($perMarket) && $perMarket !== '';

        // What an owner decided for the markets of the day it was decided says nothing about the law of a country that was added since.
        $policy = match (true) {
            $isAnswered => $perMarket,
            MarketRegister::added($market) => MarketingConsent::POLICY_OPT_IN,
            default => Config::get('marketing.consent.default_policy'),
        };

        return $policy === MarketingConsent::POLICY_OPT_OUT ? MarketingConsent::POLICY_OPT_OUT : MarketingConsent::POLICY_OPT_IN;
    }

    /**
     * A recorded NO wins, unless it was an address's and its account has taken it back; otherwise a recorded YES allows; otherwise the market's
     * policy answers.
     *
     * In that order on purpose. Requiring every subject to say yes would have stopped reminding a customer who agreed
     * by account but whose address has no row of its own, which is most of them.
     *
     * A PURPOSE NOBODY ANSWERED ABOUT IS NOT UNANSWERED BY SOMEBODY WHO REFUSED THE WHOLE CHANNEL. Their refusal was
     * filed for the purposes of its day, and a purpose without a row of its own is a no as well: one that was added
     * later, or one that a refusal recorded for a single purpose left out. What they agreed to by name stands.
     *
     * @param array<int, string> $subjectHashes
     */
    private function decide(array $subjectHashes, ?int $customerId, string $market, string $channel, string $purpose): bool
    {
        return $this->answerOf(subjectHashes: $subjectHashes, customerId: $customerId, market: $market, channel: $channel, purpose: $purpose)
            ?? $this->policyFor(market: $market) === MarketingConsent::POLICY_OPT_OUT;
    }

    /** @param array<int, string> $subjectHashes @return bool|null yes, no, or null when nobody answered */
    private function answerOf(array $subjectHashes, ?int $customerId, string $market, string $channel, string $purpose): ?bool
    {
        $granted = false;

        foreach ($subjectHashes as $subjectHash) {
            $answer = CustomerMarketingConsent::answerInForce(subjectHash: $subjectHash, market: $market, channel: $channel, purpose: $purpose);
            $refused = $answer?->granted() === false;
            $isTakenBack = $refused && $customerId
                && MarketingAddressRefusal::isTakenBack(refusal: $answer, customerId: $customerId, market: $market, purpose: $purpose);

            if ($refused && !$isTakenBack) {
                return false;
            }

            // A yes counts for the purpose it was filed for and for no other.
            $granted = $granted || (!$refused && $answer?->purpose === $purpose);
        }

        return $granted ?: null;
    }
}
