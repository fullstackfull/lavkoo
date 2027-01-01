<?php

namespace App\Services\Payments\Local\Paymob;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Contracts\AsksAboutPlans;
use App\Services\Payments\Engine\Contracts\EndsWhatWaits;
use App\Services\Payments\Engine\Contracts\KnowsItsNumbers;
use App\Services\Payments\Engine\Contracts\MakesPaymentLinks;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Contracts\SaysWhatItCanOpen;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\ConnectionCheck;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Local\ProviderReply;
use App\Services\Payments\Local\TheSameAccount;
use DateTimeInterface;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Paymob through its Intention API and its hosted page, for an account that names its region (docs/payments/local-gateways.md).
 *
 * The account's region is the only thing that says which host is called, and an attempt keeps the region it was started in, so accounts of two countries
 * work at the same moment and no setting of the shop moves a payment that is under way.
 *
 * A notification says where to look and never what is true: Paymob signs the transaction and not our reference, so the state is read from Paymob.
 */
final class PaymobConnector implements PaymentConnector, AsksAboutPlans, EndsWhatWaits, KnowsItsNumbers, MakesPaymentLinks, SaysWhatItCanOpen
{
    public const KEY = 'paymob_accept';

    /** Paymob counts every currency below in hundredths. Omani rials have thousandths, and how it counts those was not found, so they are not offered. */
    public const PLACES = 2;

    public const KEPT_TRANSACTION = 'paymob_transaction';

    public const KEPT_ORDER = 'paymob_order';

    private const KEPT_INTENTION = 'paymob_intention';

    /** The numbers this attempt was sent with, and the one its money was taken through. */
    private const KEPT_NUMBERS = 'paymob_numbers';

    public const KEPT_NUMBER_USED = 'paymob_number_used';

    /** Paymob has no transaction to tell of where nobody tried to pay. */
    private const NOBODY_TRIED = 'inquiry_http_404';

    private const CURRENCIES = ['EGP', 'SAR', 'AED', 'USD', 'EUR', 'GBP'];

    public function __construct(
        private readonly PaymobClient $paymob,
        private readonly TellsWhatIsPaidFor $purchases,
        private readonly PaymobBankPlans $plans,
        private readonly PaymobLinks $links,
    ) {
    }

    public function describe(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::KEY,
            words: 'paymob',
            standing: GatewayStanding::CONNECTED,
            aliases: ['paymob'],
            capabilities: [
                PaymentCapability::START,
                PaymentCapability::READ_STATE,
                PaymentCapability::FIND_BY_OUR_REFERENCE,
                PaymentCapability::NOTIFICATION,
                PaymentCapability::REFUND,
                PaymentCapability::PARTIAL_REFUND,
                PaymentCapability::READ_REFUND,
                PaymentCapability::CHECK_WITHOUT_WRITING,
                PaymentCapability::SEVERAL_ACCOUNTS,
            ],
            methods: [
                PaymentMethodKind::HOSTED_PAGE,
                ...array_values(array_unique(array_map(static fn (PaymobWay $way): PaymentMethodKind => $way->kind(), PaymobWay::cases()), SORT_REGULAR)),
            ],
            fields: [
                new CredentialField(name: 'public_key', words: 'public_key', isSecret: false, help: 'paymob_keys_are_in_settings_developers_api_keys'),
                new CredentialField(name: 'secret_key', words: 'secret_key', help: 'paymob_keys_are_in_settings_developers_api_keys'),
                new CredentialField(name: 'api_key', words: 'api_key', help: 'paymob_asks_for_the_api_key_when_we_ask_about_a_payment'),
                new CredentialField(name: 'hmac', words: 'paymob_hmac_secret', help: 'paymob_hmac_proves_that_a_notification_is_from_paymob'),
                ...array_map(static fn (PaymobWay $way): CredentialField => new CredentialField(
                    name: $way->value,
                    words: $way->words(),
                    isSecret: false,
                    isRequired: $way === PaymobWay::CARD,
                    help: $way->help(),
                    regions: $way->regions(),
                ), PaymobWay::cases()),
            ],
            regions: PaymobRegion::hosts(),
            currencies: array_fill_keys(self::CURRENCIES, ['places' => self::PLACES, 'step' => 1]),
            referenceScope: 'merchant',
            tellsOurReference: true,
            documentation: 'https://developers.paymob.com/paymob-docs',
            limit: 'paymob_needs_the_email_and_the_phone_of_the_customer',
            givesBackWhole: self::namesOfWays(static fn (PaymobWay $way): bool => $way->givesBack() && !$way->givesBackAPart()),
            givesNothingBack: self::namesOfWays(static fn (PaymobWay $way): bool => !$way->givesBack()),
            nobodyEnds: self::namesOfWays(static fn (PaymobWay $way): bool => $way->staysOpen()),
        );
    }

    public function amount(string $amount, string $currency): ExactAmount
    {
        return in_array(strtoupper($currency), self::CURRENCIES, true)
            ? ExactAmount::of(amount: $amount, currency: $currency, places: self::PLACES)
            : throw new AmountNotExact(amount: $amount, currency: $currency);
    }

    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        // Pressed twice, or tried again after an answer was lost: what was made is looked for and nothing is made beside it.
        if (!in_array($attempt->state, [PaymentState::CREATED, PaymentState::SENT], true) || $attempt->providerReference !== null) {
            return $this->read(account: $account, attempt: $attempt);
        }

        $region = PaymobRegion::tryFrom((string) $account->region);
        $refusal = $this->whyItCannotStart(account: $account, attempt: $attempt, region: $region);

        if ($refusal !== null) {
            return self::notSent($refusal);
        }

        try {
            $amount = $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency);
        } catch (AmountNotExact) {
            return self::notSent('amount_not_exact');
        }

        if ($amount->units < 1 || !in_array($attempt->route->units, [null, $amount->units], true)) {
            return self::notSent('amount');
        }

        $numbers = $this->numbersFor(account: $account, attempt: $attempt, region: $region);

        if (is_string($numbers)) {
            return self::notSent($numbers);
        }

        $purchase = $this->purchases->of(attempt: $attempt, amount: $amount);

        if (is_string($purchase) || $purchase->units() !== $amount->units) {
            return self::notSent(is_string($purchase) ? $purchase : 'lines_do_not_add_up');
        }

        $plan = $attempt->route->way?->plan;
        $refusal = $plan === null ? null : $this->plans->whyNot(account: $account, amount: $amount, plan: $plan, bank: $attempt->route->way->programme);

        if ($refusal !== null) {
            return self::notSent($refusal);
        }

        $reply = $this->paymob->createIntention(region: $region, secretKey: (string) $account->secret('secret_key'), intention: [
            'amount' => $amount->units,
            'currency' => $amount->currency,
            'payment_methods' => $numbers,
            ...($plan === null ? [] : ['pre_selected_plan' => (int) $plan]),
            'items' => $purchase->lines,
            'billing_data' => [
                'first_name' => $purchase->firstName,
                'last_name' => $purchase->lastName,
                'email' => $purchase->email,
                'phone_number' => $purchase->phone,
            ],
            'special_reference' => $attempt->id,
            'redirection_url' => $returnTo,
            // Where the shop has no address for notifications none is named, and the one written in the dashboard of Paymob stands.
            ...($notifyAt === '' ? [] : ['notification_url' => $notifyAt]),
        ]);

        return $this->startedBy(reply: $reply, account: $account, attempt: $attempt, region: $region, integrations: $numbers);
    }

    /**
     * The ways this account can offer in a currency, each with its number. The number a payment goes through is filled in from here and never by a browser.
     *
     * @return list<ChosenWay>
     */
    public function ways(AccountInUse $account, string $currency): array
    {
        return PaymobNumbers::waysOf(account: $account, currency: $currency);
    }

    /**
     * Why these ways cannot be opened at this account, by {@see ChosenWay::name()}, each with the key of its words. Asked before settings are published, so
     * that no customer chooses a way Paymob is then not told of. Calls nobody.
     *
     * @param list<ChosenWay> $open what the shop opens, each with the number written beside it where there is one
     * @param list<ChosenWay> $closed what it closes by name
     *
     * @return array<string, string>
     */
    public function whyNotOpen(AccountInUse $account, string $currency, array $open, array $closed = []): array
    {
        $region = PaymobRegion::tryFrom((string) $account->region);
        $reasons = [];

        foreach ($open as $chosen) {
            $reasons[$chosen->name()] = $chosen->kind === PaymentMethodKind::HOSTED_PAGE
                ? self::whyNotThePage(account: $account, region: $region, currency: $currency, closed: $closed)
                : self::whyNotTheWay(account: $account, region: $region, currency: $currency, chosen: $chosen);
        }

        return array_filter($reasons);
    }

    public function stillOffers(AccountInUse $account, Attempt $attempt): bool
    {
        $way = $attempt->route->way;
        $refusal = $this->plans->whyNot(
            account: $account,
            amount: $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency),
            plan: (string) $way?->plan,
            bank: $way?->programme,
        );

        return $refusal === PaymobBankPlans::NOT_CONFIRMED ? throw new RuntimeException($refusal) : $refusal === null;
    }

    /** Only a link can be ended. For a page or a number of a kiosk no such call is documented, so what was not paid is said to wait still. */
    public function end(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        if (isset($attempt->kept[PaymobLinks::KEPT_LINK])) {
            return $this->endLink(account: $account, attempt: $attempt);
        }

        $found = $this->read(account: $account, attempt: $attempt);

        return $found->said === self::NOBODY_TRIED ? new ProviderAnswer(state: PaymentState::WAITING, ourReference: $attempt->id) : $found;
    }

    /** A link to be paid by until it ends, in the way the attempt names or by card. One attempt has a page or a link, never both. */
    public function link(AccountInUse $account, Attempt $attempt, DateTimeInterface $endsAt, string $notifyAt): ProviderAnswer
    {
        if (!in_array($attempt->state, [PaymentState::CREATED, PaymentState::SENT], true) || $attempt->providerReference !== null) {
            return $this->read(account: $account, attempt: $attempt);
        }

        $region = PaymobRegion::tryFrom((string) $account->region);
        $refusal = match (true) {
            $region !== PaymobRegion::EGYPT => 'links_are_made_in_egypt_only',
            $endsAt <= now() => 'the_link_has_ended',
            $attempt->route->way?->plan !== null => 'a_link_carries_no_plan',
            default => $this->whyItCannotStart(account: $account, attempt: $attempt, region: $region),
        };

        if ($refusal !== null) {
            return self::notSent($refusal);
        }

        try {
            $amount = $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency);
        } catch (AmountNotExact) {
            return self::notSent('amount_not_exact');
        }

        $numbers = $this->numbersFor(account: $account, attempt: $attempt, region: $region);

        if (is_string($numbers) || $amount->units < 1) {
            return self::notSent(is_string($numbers) ? $numbers : 'amount');
        }

        $token = $this->tokenOf(account: $account, region: $region);

        return $token === null
            ? self::notSent('paymob_gave_no_token')
            : $this->links->make(account: $account, attempt: $attempt, amount: $amount, number: $numbers[0], token: $token, endsAt: $endsAt, notifyAt: $notifyAt)
                ->keeping([self::KEPT_NUMBERS => (string) $numbers[0]]);
    }

    /** Ends a link nobody paid by. Money that came before the end is told and not cancelled. */
    private function endLink(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $link = (string) ($attempt->kept[PaymobLinks::KEPT_LINK] ?? '');
        $difference = TheSameAccount::differenceBetween(account: $account, attempt: $attempt);
        $token = $link === '' || $difference !== null ? null : $this->tokenOf(account: $account, region: PaymobRegion::EGYPT);

        if ($token === null) {
            return self::notKnown($difference ?? ($link === '' ? 'no_link' : 'paymob_gave_no_token'));
        }

        $isEnded = $this->links->end(token: $token, link: $link);
        $found = $this->read(account: $account, attempt: $attempt);
        $nobodyPaid = $found->state === PaymentState::FAILED || $found->said === self::NOBODY_TRIED;

        return $isEnded && $nobodyPaid ? new ProviderAnswer(state: PaymentState::CANCELLED, ourReference: $attempt->id) : $found;
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $region = PaymobRegion::tryFrom((string) $account->region);
        $difference = TheSameAccount::differenceBetween(account: $account, attempt: $attempt);

        if ($difference !== null || $region === null) {
            return self::notKnown($difference ?? 'region_unknown');
        }

        $token = $this->tokenOf(account: $account, region: $region);

        if ($token === null) {
            return self::notKnown('paymob_gave_no_token');
        }

        $transaction = $this->transactionOf(attempt: $attempt);
        $order = (string) ($attempt->kept[self::KEPT_ORDER] ?? '');
        $reply = match (true) {
            $transaction !== null => $this->paymob->transaction(region: $region, token: $token, transaction: $transaction),
            // Whether the reference of a link becomes the reference of its order is not documented; its order is told when it is made.
            isset($attempt->kept[PaymobLinks::KEPT_LINK]) && $order !== '' => $this->paymob->transactionOfOrder(region: $region, token: $token, order: $order),
            default => $this->paymob->transactionOfOurs(region: $region, token: $token, ourReference: $attempt->id),
        };

        // Asked by our reference, Paymob answers with the last transaction, which may be money given back: the payment itself is its parent.
        $parent = $reply->text('parent_transaction.id') ?: $reply->text('parent_transaction');

        if ($transaction === null && $reply->isGood() && $parent !== '' && $reply->flag('is_capture') !== true) {
            $reply = $this->paymob->transaction(region: $region, token: $token, transaction: $parent);
        }

        return $reply->isGood()
            ? $this->judged(said: $reply, account: $account, attempt: $attempt)
            : self::notKnown($reply->said('inquiry'));
    }

    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        return $this->read(account: $account, attempt: $attempt);
    }

    /**
     * Paymob takes no idempotency key for this, so a call whose answer was lost is `UNKNOWN` and is not sent again: whoever holds the refund reads the
     * payment, which says how much of it was given back.
     */
    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        $region = PaymobRegion::tryFrom((string) $account->region);
        $transaction = $this->transactionOf(attempt: $attempt);
        $way = $this->wayOf(account: $account, attempt: $attempt);
        $refusal = match (true) {
            $region === null => 'region_unknown',
            $way?->givesBack() === false => 'this_way_gives_nothing_back',
            TheSameAccount::differenceBetween(account: $account, attempt: $attempt) !== null => TheSameAccount::differenceBetween(account: $account, attempt: $attempt),
            $transaction === null => 'no_transaction',
            $amount->currency !== strtoupper($attempt->route->currency) => 'another_currency',
            $amount->units < 1 || $amount->units > $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency)->units => 'amount',
            // Never the whole in place of a part: what was asked for is not sent, and a person settles it with the customer.
            $way?->givesBackAPart() === false && $amount->units !== $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency)->units => 'this_way_gives_back_the_whole_only',
            default => null,
        };

        if ($refusal !== null) {
            return new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent_' . $refusal);
        }

        $reply = $this->paymob->refund(region: $region, secretKey: (string) $account->secret('secret_key'), transaction: $transaction, units: $amount->units);

        return match (true) {
            $reply->isGood() => $this->refundIn(said: $reply, transaction: $transaction),
            $reply->isTurnedDown() => new RefundAnswer(state: RefundState::REFUSED, said: $reply->said('refund')),
            default => new RefundAnswer(state: RefundState::UNKNOWN, said: $reply->said('refund')),
        };
    }

    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        $region = PaymobRegion::tryFrom((string) $account->region);
        $transaction = $this->transactionOf(attempt: $attempt);

        if ($region === null || $transaction === null || !ctype_digit($refundReference) || TheSameAccount::differenceBetween(account: $account, attempt: $attempt) !== null) {
            return new RefundAnswer(state: RefundState::UNKNOWN, said: 'cannot_be_asked');
        }

        $token = $this->tokenOf(account: $account, region: $region);
        $reply = $token === null ? null : $this->paymob->transaction(region: $region, token: $token, transaction: $refundReference);

        return $reply?->isGood() === true
            ? $this->refundIn(said: $reply, transaction: $transaction)
            : new RefundAnswer(state: RefundState::UNKNOWN, reference: $refundReference, said: $reply?->said('inquiry') ?? 'paymob_gave_no_token');
    }

    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        return PaymobSignature::holds(message: $notification, secret: $account->secret('hmac'));
    }

    public function noticeOf(Request $notification): ?Notice
    {
        $body = PaymobSignature::bodyOf(message: $notification);

        // A card Paymob saved is about no payment, and this shop keeps no card.
        if (($body['type'] ?? null) !== 'TRANSACTION' || !is_array($body['obj'] ?? null)) {
            return null;
        }

        $said = ProviderReply::holding(fields: $body['obj']);
        $parent = $said->text('parent_transaction.id') ?: $said->text('parent_transaction');
        $transaction = $parent !== '' ? $parent : $said->text('id');
        $ours = self::ourReferenceIn(said: $said);

        return new Notice(
            event: match (true) {
                $said->flag('is_refund') === true || $said->flag('is_refunded') === true => 'refund',
                $said->flag('is_void') === true || $said->flag('is_voided') === true => 'void',
                default => 'transaction',
            },
            // One transaction is told of again when something becomes of it, so what is signed names the event and the number alone does not.
            eventId: hash('sha256', (string) PaymobSignature::signedTextOf(message: $notification)),
            // Our reference alone where there is one: it finds the attempt, and Paymob then says which transaction paid it. The number in the notice may be
            // of a try that was declined, and is not proved to belong to the reference beside it.
            providerReference: $ours === null && $transaction !== '' ? $transaction : null,
            ourReference: $ours,
            refundReference: $parent !== '' && $said->flag('is_refund') === true ? $said->text('id') : null,
        );
    }

    /** Asks for a token, which makes nothing and names the merchant. */
    public function check(AccountInUse $account): ConnectionCheck
    {
        $region = PaymobRegion::tryFrom((string) $account->region);
        $gap = $region === null ? 'region_unknown' : $this->gapIn(account: $account, region: $region);

        if ($gap !== null) {
            return new ConnectionCheck(asked: false, passed: false, words: 'paymob_check_' . $gap);
        }

        $reply = $this->paymob->token(region: $region, apiKey: (string) $account->secret('api_key'));
        $merchant = $reply->text('profile.id') ?: null;

        return match (true) {
            !$reply->isGood() || $reply->text('token') === '' => new ConnectionCheck(asked: true, passed: false, words: $reply->isTurnedDown() ? 'paymob_check_keys_refused' : 'paymob_check_no_answer'),
            $account->externalMerchant !== null && $merchant !== null && $merchant !== $account->externalMerchant => new ConnectionCheck(asked: true, passed: false, words: 'paymob_check_another_merchant', externalMerchant: $merchant),
            default => new ConnectionCheck(asked: true, passed: true, words: 'paymob_check_passed_numbers_are_proven_by_the_first_payment', externalMerchant: $merchant),
        };
    }

    private function whyItCannotStart(AccountInUse $account, Attempt $attempt, ?PaymobRegion $region): ?string
    {
        return $region === null
            ? 'region_unknown'
            : TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? $this->gapIn(account: $account, region: $region);
    }

    /** What is missing on this account, or contradicts the region and the environment it says it is of. */
    private function gapIn(AccountInUse $account, PaymobRegion $region): ?string
    {
        foreach (['public_key', 'secret_key', 'api_key', 'hmac'] as $name) {
            if (($account->secret($name) ?? '') === '') {
                return 'keys_missing';
            }
        }

        foreach (['public_key', 'secret_key'] as $name) {
            $key = (string) $account->secret($name);

            if (!$region->mayOwn(key: $key)) {
                return 'keys_of_another_region';
            }
            if (str_contains($key, $account->isTest() ? '_live_' : '_test_')) {
                return 'keys_of_another_environment';
            }
        }

        return match (true) {
            !PaymobNumbers::areReadable(account: $account) => 'integration_not_readable',
            PaymobNumbers::all(account: $account) === [] => 'integration_missing',
            default => null,
        };
    }

    /** @param list<ChosenWay> $closed */
    private static function whyNotThePage(AccountInUse $account, ?PaymobRegion $region, string $currency, array $closed): ?string
    {
        $shown = $region === null ? [] : PaymobNumbers::shownFor(account: $account, region: $region, way: null, currency: $currency);
        $closedNumbers = array_map(static fn (ChosenWay $one): ?int => PaymobWay::of(way: $one) === null ? null : PaymobNumbers::of(account: $account, way: PaymobWay::of(way: $one), currency: $currency), $closed);

        return match (true) {
            $shown === [] => 'paymob_has_no_number_for_this_way_in_this_currency',
            array_intersect($shown, array_filter($closedNumbers)) !== [] => 'paymob_page_would_show_a_way_this_shop_closed',
            default => null,
        };
    }

    private static function whyNotTheWay(AccountInUse $account, ?PaymobRegion $region, string $currency, ChosenWay $chosen): ?string
    {
        $way = PaymobWay::of(way: $chosen);
        $number = $way === null ? null : PaymobNumbers::of(account: $account, way: $way, currency: $currency);

        return match (true) {
            $region === null || $way?->isOfferedIn(region: $region) !== true => 'paymob_does_not_have_this_way_at_this_account',
            $number === null => 'paymob_has_no_number_for_this_way_in_this_currency',
            $chosen->integration !== null && $chosen->integration !== (string) $number => 'paymob_number_of_this_way_is_not_the_one_on_the_account',
            default => null,
        };
    }

    /** @param callable(PaymobWay): bool $which @return list<string> by {@see ChosenWay::name()} */
    private static function namesOfWays(callable $which): array
    {
        return array_values(array_map(
            static fn (PaymobWay $way): string => ChosenWay::nameOf(kind: $way->kind()->value, programme: $way->programme()),
            array_filter(PaymobWay::cases(), $which),
        ));
    }

    /** @return list<int>|string what Paymob is told to show for this attempt and nothing beside it, or in one word why there is nothing to show */
    private function numbersFor(AccountInUse $account, Attempt $attempt, PaymobRegion $region): array|string
    {
        $chosen = $attempt->route->way;
        $way = $chosen === null || $chosen->kind === PaymentMethodKind::HOSTED_PAGE ? null : PaymobWay::of(way: $chosen);
        $isNamed = $chosen !== null && $chosen->kind !== PaymentMethodKind::HOSTED_PAGE;
        $numbers = $isNamed && $way === null ? [] : PaymobNumbers::shownFor(account: $account, region: $region, way: $way, currency: $attempt->route->currency);

        return match (true) {
            $isNamed && $way?->isOfferedIn(region: $region) !== true => 'way_not_known_here',
            $numbers === [] => 'integration_missing',
            $isNamed && $chosen->integration !== null && $chosen->integration !== (string) $numbers[0] => 'integration_not_of_this_way',
            $chosen?->plan !== null && $way !== PaymobWay::BANK_INSTALMENTS => 'plan_not_of_this_way',
            // Its page opens with every bank the number has, so a bank is promised only together with its plan.
            $way === PaymobWay::BANK_INSTALMENTS && $chosen->programme !== null && $chosen->plan === null => 'bank_without_a_plan',
            default => $numbers,
        };
    }

    /** The way the money was taken by; while that is not told, the way that was chosen. */
    private function wayOf(AccountInUse $account, Attempt $attempt): ?PaymobWay
    {
        $used = (int) ($attempt->kept[self::KEPT_NUMBER_USED] ?? 0);

        return ($attempt->route->way === null ? null : PaymobWay::of(way: $attempt->route->way))
            ?? ($used > 0 ? PaymobNumbers::wayOf(account: $account, number: $used) : null);
    }

    /**
     * What the created intention says of itself is held against the account before the customer is sent to it: every way it would show has to be one of this
     * account's numbers, in this currency, and of this environment.
     *
     * @param list<int> $integrations
     */
    private function startedBy(ProviderReply $reply, AccountInUse $account, Attempt $attempt, PaymobRegion $region, array $integrations): ProviderAnswer
    {
        if (!$reply->isGood()) {
            // A reference Paymob already holds is this very attempt, sent by another press of the same button.
            $isHeldAlready = $reply->field('special_reference') !== null || $reply->field('detail.special_reference') !== null;

            return $reply->isTurnedDown() && !$isHeldAlready
                ? new ProviderAnswer(state: PaymentState::FAILED, said: $reply->said('intention'))
                : self::notKnown($isHeldAlready ? 'reference_held_already' : $reply->said('intention'));
        }

        $clientSecret = $reply->text('client_secret');
        $ours = $reply->text('special_reference');

        if ($clientSecret === '' || ($ours !== '' && $ours !== $attempt->id)) {
            return self::notKnown('intention_not_readable');
        }

        $unfit = $this->whatDoesNotFitIn(shown: $reply->field('payment_methods'), integrations: $integrations, account: $account, currency: $attempt->route->currency);
        $page = $region->checkout(publicKey: (string) $account->secret('public_key'), clientSecret: $clientSecret);
        $way = $attempt->route->way === null ? null : PaymobWay::of(way: $attempt->route->way);

        return $unfit !== null
            ? new ProviderAnswer(state: PaymentState::FAILED, said: $unfit)
            : new ProviderAnswer(
                // No reference yet: one intention may see several tries, and the payment is the one that took the money.
                state: PaymentState::WAITING,
                ourReference: $attempt->id,
                redirectTo: $page,
                keep: array_filter([
                    self::KEPT_INTENTION => $reply->text('id'),
                    self::KEPT_ORDER => $reply->text('intention_order_id'),
                    self::KEPT_NUMBERS => implode(',', $integrations),
                ]),
                // The number to pay at a kiosk stands on this page and comes in no answer that is documented, so the same page is shown again.
                shown: $way === PaymobWay::KIOSK ? new ShownToPay(as: ShownToPay::LINK, text: $page, programme: $way->programme()) : null,
            );
    }

    /** @param list<int> $integrations */
    private function whatDoesNotFitIn(mixed $shown, array $integrations, AccountInUse $account, string $currency): ?string
    {
        foreach (is_array($shown) ? $shown : [] as $way) {
            $way = ProviderReply::holding(fields: is_array($way) ? $way : []);

            $unfit = match (true) {
                $way->whole('integration_id') !== null && !in_array($way->whole('integration_id'), $integrations, true) => 'integration_of_another_account',
                $way->text('currency') !== '' && strcasecmp($way->text('currency'), $currency) !== 0 => 'integration_of_another_currency',
                $way->flag('live') === $account->isTest() => 'integration_of_another_environment',
                default => null,
            };

            if ($unfit !== null) {
                return $unfit;
            }
        }

        return null;
    }

    private function judged(ProviderReply $said, AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $ours = self::ourReferenceIn(said: $said);
        $order = $said->text('order.id') ?: $said->text('order');
        $keptOrder = (string) ($attempt->kept[self::KEPT_ORDER] ?? '');
        $namesThisPayment = $ours === $attempt->id || ($ours === null && $keptOrder !== '' && $order === $keptOrder);

        if (!$namesThisPayment || ($keptOrder !== '' && $order !== '' && $order !== $keptOrder)) {
            return self::notKnown('answer_about_another_payment');
        }

        $isTaken = $said->flag('success') === true && $said->flag('pending') !== true;
        $state = match (true) {
            $said->flag('pending') === true => PaymentState::WAITING,
            $said->flag('success') === null => PaymentState::UNKNOWN,
            !$isTaken => PaymentState::FAILED,
            $said->flag('is_voided') === true => PaymentState::CANCELLED,
            $this->isOnlyAuthorised(said: $said) => PaymentState::AUTHORISED,
            default => PaymentState::COLLECTED,
        };
        $doubt = $isTaken ? $this->whatIsInDoubt(said: $said, account: $account, attempt: $attempt) : null;

        return new ProviderAnswer(
            state: $doubt === null ? $state : PaymentState::IN_REVIEW,
            // Named only where the money was taken: a try that was declined, and the hold before a capture, have numbers of their own.
            reference: $doubt !== null || $state === PaymentState::COLLECTED ? ($said->text('id') ?: null) : null,
            units: $said->whole('amount_cents'),
            currency: strtoupper($said->text('currency')) ?: null,
            externalMerchant: $said->text('profile_id') ?: null,
            environment: match ($said->flag('is_live')) {
                true => 'live',
                false => 'test',
                null => null,
            },
            ourReference: $ours ?? $attempt->id,
            said: $doubt,
            keep: array_filter([
                self::KEPT_TRANSACTION => $isTaken ? $said->text('id') : '',
                self::KEPT_NUMBER_USED => $isTaken ? $said->text('integration_id') : '',
                'paymob_paid_with' => $isTaken ? trim($said->text('source_data.type') . ' ' . $said->text('source_data.sub_type')) : '',
                'paymob_given_back' => $isTaken ? $said->text('refunded_amount_cents') : '',
            ]),
        );
    }

    /** A bank that holds the money has not given it. Captured since, in another transaction, is told by the amount captured. */
    private function isOnlyAuthorised(ProviderReply $said): bool
    {
        return $said->flag('is_auth') === true
            && $said->flag('is_capture') !== true
            && ($said->whole('captured_amount') ?? 0) < ($said->whole('amount_cents') ?? PHP_INT_MAX);
    }

    /** Money that was taken, but not as this payment was asked for: a person looks at it. */
    private function whatIsInDoubt(ProviderReply $said, AccountInUse $account, Attempt $attempt): ?string
    {
        $integration = $said->whole('integration_id');
        $onTheAccount = PaymobNumbers::all(account: $account);
        // An attempt is held to the numbers it was sent with. One from before these were kept is held to those of its account.
        $sentWith = array_map(intval(...), array_filter(explode(',', (string) ($attempt->kept[self::KEPT_NUMBERS] ?? ''))));

        return match (true) {
            $said->flag('is_live') === $account->isTest() => 'taken_in_another_environment',
            $integration !== null && !in_array($integration, $sentWith ?: $onTheAccount, true) => in_array($integration, $onTheAccount, true)
                ? 'taken_through_a_number_not_asked_for'
                : 'taken_through_a_number_not_on_the_account',
            $said->whole('amount_cents') === null || $said->text('currency') === '' => 'amount_not_stated',
            $said->flag('is_refunded') === true && $attempt->state !== PaymentState::COLLECTED => 'given_back_before_it_was_counted',
            default => null,
        };
    }

    private function refundIn(ProviderReply $said, string $transaction): RefundAnswer
    {
        $parent = $said->text('parent_transaction.id') ?: $said->text('parent_transaction');

        return new RefundAnswer(
            state: match (true) {
                $parent !== '' && $parent !== $transaction, $said->flag('is_refund') === false => RefundState::UNKNOWN,
                $said->flag('pending') === true => RefundState::WAITING,
                $said->flag('success') === true => RefundState::GIVEN_BACK,
                $said->flag('success') === false => RefundState::REFUSED,
                default => RefundState::UNKNOWN,
            },
            reference: $said->text('id') ?: null,
            units: $said->whole('amount_cents'),
            currency: strtoupper($said->text('currency')) ?: null,
        );
    }

    private function tokenOf(AccountInUse $account, PaymobRegion $region): ?string
    {
        $apiKey = (string) $account->secret('api_key');

        return $apiKey === '' ? null : ($this->paymob->token(region: $region, apiKey: $apiKey)->text('token') ?: null);
    }

    /** The number of the transaction that took the money. Until there is one, the reference is the intention's, which is text. */
    private function transactionOf(Attempt $attempt): ?string
    {
        $known = (string) ($attempt->kept[self::KEPT_TRANSACTION] ?? $attempt->providerReference ?? '');

        return ctype_digit($known) ? $known : null;
    }

    private static function ourReferenceIn(ProviderReply $said): ?string
    {
        return ($said->text('order.merchant_order_id') ?: $said->text('merchant_order_id') ?: $said->text('special_reference')) ?: null;
    }

    private static function notSent(string $why): ProviderAnswer
    {
        return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_' . $why);
    }

    private static function notKnown(string $why): ProviderAnswer
    {
        return new ProviderAnswer(state: PaymentState::UNKNOWN, said: $why);
    }
}
