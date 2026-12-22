<?php

namespace App\Enums\Bnpl;

/**
 * The life of one buy-now-pay-later attempt as THIS application sees it (D2-09).
 *
 * Deliberately not any provider's vocabulary. Tabby, Tamara and every other instalment provider name their states
 * differently, and an adapter's job is to translate into these. These describe what this platform is allowed to do
 * next, which is the only question the core asks.
 *
 * The difference from {@see \App\Enums\MyFatoorah\AttemptStatus}, and the reason this enum exists rather than reusing
 * it, is the SPLIT BETWEEN AUTHORISED AND CAPTURED. A card payment through MyFatoorah is one event: the money moved
 * or it did not, and `paid` is the whole story. A buy-now-pay-later payment is at least two: the provider authorises
 * -- it commits to pay the shop and starts collecting instalments from the customer -- and the shop captures, once or
 * in parts, as it ships. Between those two the money is promised and not received, which is a state `is_paid` cannot
 * express and the criterion names as the one an order may be created in.
 *
 * `Mismatch` is kept, with the same meaning and for the same reason: the provider says it authorised, but not the
 * amount or the currency this attempt asked for. The promise is real, so it can be neither ignored nor relied on, and
 * no order is released on it.
 */
enum AttemptStatus: string
{
    /** Row written, nothing sent to the provider yet. */
    case Created = 'created';

    /** The customer is at the provider, deciding. Nothing is promised yet. */
    case Redirected = 'redirected';

    /** The provider has the request and has not finished with it. */
    case Pending = 'pending';

    /**
     * The provider has committed to pay, for the amount and currency this attempt asked for, verified
     * server-to-server. **The only status that may release an order**, and no money has arrived yet.
     */
    case Authorised = 'authorised';

    /** Part of the authorised amount has been captured. More may still be, unless the rest was given up, which is an operation's record. */
    case PartlyCaptured = 'partly_captured';

    /** The whole authorised amount has been captured. Nothing further is owed to the shop. */
    case Captured = 'captured';

    /** The authorisation was given up before anything of it was captured. */
    case Cancelled = 'cancelled';

    /** The authorisation lapsed before anything of it was captured. */
    case Expired = 'expired';

    /** The provider refused. */
    case Failed = 'failed';

    /**
     * Authorised at the provider for an amount, a currency or a reference that is not this attempt's.
     * Needs a person: the promise exists, so it can be neither ignored nor acted on.
     */
    case Mismatch = 'mismatch';

    /** Nothing further will happen to this attempt on its own. */
    public function isTerminal(): bool
    {
        return in_array($this, [self::Captured, self::Cancelled, self::Expired, self::Failed, self::Mismatch], true);
    }

    /** Should reconciliation keep asking the provider about this attempt? */
    public function isInFlight(): bool
    {
        return in_array($this, [self::Created, self::Redirected, self::Pending], true);
    }

    /**
     * Is the shop owed money it has not taken yet? True from the authorisation until the last capture, and the
     * question a capture sweep asks.
     */
    public function isCapturable(): bool
    {
        return in_array($this, [self::Authorised, self::PartlyCaptured], true);
    }

    /**
     * May the provider still owe something on this attempt that could be given up? Whether anything is left of it is the
     * amounts' to say ({@see \App\Models\BnplPaymentAttempt::hasSomethingToGiveUp()}). `Mismatch` is here because the promise is real.
     */
    public function mayStillBeOwed(): bool
    {
        return $this->isCapturable() || $this === self::Mismatch;
    }

    /** Does this say that money was taken? */
    public function saysMoneyWasTaken(): bool
    {
        return in_array($this, [self::PartlyCaptured, self::Captured], true);
    }

    /**
     * May an order be created on the strength of this status? Authorised and beyond, never before.
     *
     * `PartlyCaptured` and `Captured` answer true as well, because an attempt can reach them in one provider
     * notification -- authorise and capture together -- and an order that was never released then would be money
     * taken with nothing shipped.
     */
    public function mayReleaseAnOrder(): bool
    {
        return in_array($this, [self::Authorised, self::PartlyCaptured, self::Captured], true);
    }

    /**
     * Statuses a confirmed promise may NOT be moved away from. A late refusal for an attempt already verified as
     * authorised is a stale notice, not a reversal: the provider's own later cancel or expiry arrives as an
     * operation with its own record ({@see \App\Services\Payments\Bnpl\BnplAuthorisation::askAgain()}), not as a downgrade of this field.
     */
    public function isLockedAgainstDowngrade(): bool
    {
        return in_array($this, [self::Authorised, self::PartlyCaptured, self::Captured], true);
    }
}
