<?php

namespace App\Services\Payments\Local\Paymob;

use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Local\ProviderReply;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use SensitiveParameter;

/**
 * A link somebody pays by later, made by the server for one attempt ("Create QuickLink", 23 September 2026, and "Cancel QuickLink", 1 June 2026, both read
 * 1 January 2027). It is asked for with one integration number, its amount, the end of its validity and our reference, which Paymob takes once only.
 *
 * Paymob asks for no currency: it is the number's. It says nothing of the time zone of `expires_at` either; the time of Egypt is sent, and only Egypt's
 * accounts make links here.
 */
final class PaymobLinks
{
    public const KEPT_LINK = 'paymob_link';

    private const TIME_OF_EGYPT = 'Africa/Cairo';

    public function __construct(private readonly PaymobClient $paymob)
    {
    }

    public function make(AccountInUse $account, Attempt $attempt, ExactAmount $amount, int $number, #[SensitiveParameter] string $token, DateTimeInterface $endsAt, string $notifyAt): ProviderAnswer
    {
        $reply = $this->paymob->createLink(region: PaymobRegion::EGYPT, token: $token, link: [
            'amount_cents' => (string) $amount->units,
            'payment_methods' => (string) $number,
            'reference_id' => $attempt->id,
            'expires_at' => DateTimeImmutable::createFromInterface($endsAt)->setTimezone(new DateTimeZone(self::TIME_OF_EGYPT))->format('Y-m-d\TH:i:s'),
            'is_live' => $account->isTest() ? 'false' : 'true',
            ...($notifyAt === '' ? [] : ['notification_url' => $notifyAt]),
        ]);

        if (!$reply->isGood()) {
            $isHeldAlready = str_contains(strtolower($reply->text('message')), 'already exists');

            return new ProviderAnswer(
                state: $reply->isTurnedDown() && !$isHeldAlready ? PaymentState::FAILED : PaymentState::UNKNOWN,
                said: $isHeldAlready ? 'reference_held_already' : $reply->said('link'),
            );
        }

        $address = $reply->text('client_url');
        $kept = array_filter([self::KEPT_LINK => $reply->text('id'), PaymobConnector::KEPT_ORDER => $reply->text('order')]);

        // Whoever holds such a link could pay by it, so it is not failed: it is not shown, and it is asked about like any other.
        return $this->isOfThisPayment(said: $reply, attempt: $attempt, amount: $amount) && str_starts_with($address, PaymobRegion::EGYPT->host() . '/')
            ? new ProviderAnswer(
                state: PaymentState::WAITING,
                ourReference: $attempt->id,
                keep: $kept,
                shown: new ShownToPay(as: ShownToPay::LINK, text: $address, endsAt: $endsAt->format(DATE_ATOM), programme: $attempt->route->way?->programme),
            )
            : new ProviderAnswer(state: PaymentState::UNKNOWN, said: 'link_not_readable', keep: $kept);
    }

    /** True where Paymob says that nobody can pay by it any more. */
    public function end(#[SensitiveParameter] string $token, string $link): bool
    {
        $reply = $this->paymob->cancelLink(region: PaymobRegion::EGYPT, token: $token, link: $link);

        return $reply->isGood() && $reply->flag('success') === true;
    }

    private function isOfThisPayment(ProviderReply $said, Attempt $attempt, ExactAmount $amount): bool
    {
        return $said->whole('amount_cents') === $amount->units
            && $said->text('reference_id') === $attempt->id
            && in_array(strtoupper($said->text('currency')), ['', $amount->currency], true);
    }
}
