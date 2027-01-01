<?php

namespace App\Services\Payments\Doors\Shown;

use App\Enums\Payments\PaymentState;
use App\Models\PaymentRequest;
use App\Services\Analytics\Support\QrCode;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\PaymentReturnsToItsStorefront;
use App\Services\Storefront\StorefrontChoice;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Carbon;
use Milon\Barcode\DNS2D;

/**
 * The one page of every payment that is made outside the shop: a code to scan, a number to pay at an outlet, a request in the app of the bank, a link.
 * It is opened by the number of the attempt alone, for the app shows it in a window that knows nobody.
 */
final readonly class PageOfAPayment
{
    public const WAITING = 'waiting';

    /** The time the customer was given is over and the provider has not said how it ended. */
    public const LATE = 'late';

    public const ENDED = 'ended';

    public const REFUSED = 'refused';

    public const CANCELLED = 'cancelled';

    public const LOOKED_AT = 'looked_at';

    /** Where a code to scan is this long it is drawn by the library, which knows the larger ones. */
    private const LONGEST_OF_OUR_OWN = 213;

    public function __construct(private ShowsWhatToPayWith $shown, private PaymentReturnsToItsStorefront $storefront, private QrCode $codes)
    {
    }

    public function isFor(Attempt $attempt): bool
    {
        return $attempt->state !== PaymentState::CREATED && !$attempt->state->isMoneyTaken() && $this->shown->shownOf($attempt) !== null;
    }

    /** @return array<string, mixed> what the page draws */
    public function of(Attempt $attempt, PaymentRequest $payment): array
    {
        $shown = $this->shown->shownOf($attempt);
        $endsAt = self::endOf(shown: $shown, market: $attempt->route->market);
        $stands = $this->standingOf(state: $attempt->state, endsAt: $endsAt);
        $isWaiting = $stands === self::WAITING;

        return [
            'attempt' => $attempt,
            'stands' => $stands,
            'shown' => $shown,
            'programme' => $shown->programme === null ? null : self::nameOfTheProgramme($shown->programme),
            'qr' => $isWaiting && $shown->as === ShownToPay::QR && $shown->text !== null ? $this->drawn($shown->text) : null,
            'link' => $isWaiting && $shown->as === ShownToPay::LINK && self::isAnAddressOfThePublicWeb($shown->text) ? $shown->text : null,
            'endsAt' => $endsAt,
            'market' => StorefrontChoice::isTold($attempt->route->market) ? StorefrontChoice::nameOf($attempt->route->market) : null,
            'otherForms' => $isWaiting ? $this->shown->otherFormsOf($attempt) : [],
            'wayOn' => $this->wayOn(attempt: $attempt, payment: $payment),
            'isInTheApp' => $payment->payment_platform === 'app',
        ];
    }

    public static function addressOf(Attempt $attempt): string
    {
        return route(StartsAPayment::RETURN, ['attempt' => $attempt->id]);
    }

    /** A company or a network by its own name in the language of the page; one nobody has named yet is read as it is written. */
    public static function nameOfTheProgramme(string $programme): string
    {
        $key = 'programme_' . $programme;
        $named = translateIfKnown($key);

        return $named === $key ? ucwords(str_replace('_', ' ', $programme)) : $named;
    }

    private function standingOf(PaymentState $state, ?Carbon $endsAt): string
    {
        return match (true) {
            $state === PaymentState::FAILED => self::REFUSED,
            $state === PaymentState::CANCELLED => self::CANCELLED,
            $state === PaymentState::EXPIRED => self::ENDED,
            $state === PaymentState::IN_REVIEW => self::LOOKED_AT,
            $endsAt?->isPast() === true => self::LATE,
            default => self::WAITING,
        };
    }

    /** On the clock of the market the payment belongs to, wherever the customer and the server are. */
    private static function endOf(ShownToPay $shown, string $market): ?Carbon
    {
        try {
            $endsAt = $shown->endsAt === null ? null : Carbon::parse($shown->endsAt);
        } catch (InvalidFormatException) {
            return null;
        }

        return $endsAt?->setTimezone(config('gcc.storefronts.countries.' . strtoupper($market) . '.timezone') ?: config('app.timezone'));
    }

    private function drawn(string $text): string
    {
        $own = strlen($text) <= self::LONGEST_OF_OUR_OWN ? $this->codes->svg(text: $text, size: 232) : null;

        return $own ?? (string) (new DNS2D())->getBarcodeSVG($text, 'QRCODE,M', 4, 4);
    }

    private static function isAnAddressOfThePublicWeb(?string $address): bool
    {
        return str_starts_with(strtolower((string) $address), 'https://');
    }

    /** Where somebody goes whose payment ended without money: to what they were paying for. The app is told by the page it already knows. */
    private function wayOn(Attempt $attempt, PaymentRequest $payment): string
    {
        $inItsShop = $this->storefront->parametersFor(payment: $payment);

        return match (true) {
            $payment->payment_platform === 'app' => route('payments.attempt.leave', ['attempt' => $attempt->id]),
            $payment->attribute === 'add_funds_to_wallet' => route('wallet', $inItsShop),
            $payment->attribute === 'order' => route('checkout-payment', $inItsShop),
            default => route('account-oder', $inItsShop),
        };
    }
}
