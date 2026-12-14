<?php

namespace App\Services\Identity;

use Carbon\Carbon;
use Illuminate\Container\Attributes\Singleton;

/**
 * How soon after one one-time code a customer may ask for the next, in seconds (A2-05).
 *
 * The two questions beside this one already have owners -- `OneTimeCodeBlock` for how long a block lasts and
 * `OneTimeCodeLifetime` for how long a code is good for -- and this one had none. `otp_resend_time` was read at 46 sites with
 * **three different fallbacks for the same setting**:
 *
 *  - `?? 60` at 15 reads, one of which is `RestAPI/v1/ConfigController`, the figure the mobile apps are TOLD;
 *  - `getWebConfig(...) > 0 ? getWebConfig(...) : 0` at 12 reads, which answer nought where there is no row;
 *  - `?? 1` at 7 reads, five of them the server paths that actually enforce the interval.
 *
 * An installation with no row of its own is not the exception: `installation/backup/database.sql`, the baseline every fresh
 * install is built from, carries no `otp_resend_time` row at all (measured by grep, 2026-12-14), and the only code that writes one
 * unasked is `UpdateClass`'s `if ($versionNumber == '14.0')` branch, which is an UPGRADE path. So on a fresh install the app
 * counted down from sixty while the server let the next code be asked for after ONE second, and twelve further reads let it be
 * asked for at once: advertised against enforced, on the default installation.
 *
 * **Sixty is the figure kept here**, because it is the one already published to the apps and the one the operator's own screen
 * suggests ("we suggest using a minimum of 60 seconds to resend otp time for firebase auth"). That is a change in the no-row case
 * only, and it is in the stricter direction. An installation that DID take the 14.0 branch holds a row of `0` -- the seed writes
 * nought, not a working figure -- and on it all three shapes already answered nought (`0 ?? 60` is `0`, because `??` catches only
 * null) and this reader answers nought still.
 *
 * **A stored zero is answered as zero.** It is not read as "use the default": `TheOtpThrottleFiguresAreCheckedTest` pins what a
 * zero does to these gates and names the decision as the owner's, and this class does not take it instead.
 *
 * The figure is SECONDS. Two sites carried a `//minute` comment beside arithmetic that compared it against
 * `Carbon::parse(...)->diffInSeconds()` and rendered it with `CarbonInterval::seconds(...)`; the comment was wrong and the
 * arithmetic was right, and there is now one place for a reader to learn which.
 *
 * The arithmetic the figure is put to is owned here too, as of card #289. Fourteen call sites each wrote
 * `Carbon::parse($row->created_at)->diffInSeconds() < $interval` and `$interval - Carbon::parse($row->created_at)->diffInSeconds()`
 * by hand, and Carbon 3.12.3 signs and **floats** that difference (measured: `30.001262` for a row thirty seconds old), so the
 * remainder was `29.998738`. Five of the fourteen concatenated it straight into a sentence -- "please try again after 29.998738
 * seconds" -- and the other nine handed it to `CarbonInterval::seconds(...)->cascade()->forHumans()`, which truncates and said
 * "29 seconds" where the wait is a hair under thirty. {@see self::remainingSecondsAfter()} rounds UP for the reason given there.
 *
 * SEVEN further reads of the same setting are deliberately left where they are: they ask whether `maximum_otp_hit` attempts all
 * landed inside this window, which is a block-arming question and not a resend question, and
 * `OneTimeCodeAttemptLimitTest::test_current_behaviour_attempts_spread_wider_than_the_resend_window_never_reach_the_block` is an
 * explicit characterisation of them. Naming that window "too soon to resend" would be a rename of something else.
 */
#[Singleton]
final class OneTimeCodeResendInterval
{
    /**
     * The interval an installation with no figure of its own gets: the one `RestAPI/v1/ConfigController` publishes to the apps,
     * so that what a customer is told to wait and what the server makes them wait are the same number.
     */
    public const WHAT_THE_APPS_ARE_TOLD = 60;

    /**
     * The operator's interval in seconds, as stored. Absent or empty is the published figure; a stored zero stays zero.
     *
     * Floored at nought, which is what the twelve `getWebConfig(...) > 0 ? getWebConfig(...) : 0` sites did and what the fifteen
     * `?? 60` sites did not: a stored negative answered there as a negative interval, and `$interval - $elapsed` on it is a
     * countdown that reads as already over at every site and as a negative `resend_time` at the three that return the figure to
     * a client. Nothing may store one now (`OtpSetupRequest`), but a row written before that still can.
     */
    public function seconds(): int
    {
        $configured = getWebConfig(name: 'otp_resend_time');

        return max(0, (int) ($configured === null || $configured === '' ? self::WHAT_THE_APPS_ARE_TOLD : $configured));
    }

    /**
     * Whole seconds a customer must still wait after a code issued at $issuedAt, and 0 once the next one may be asked for.
     *
     * Rounded UP, which is the only rounding that cannot lie. The gate opens when the elapsed count reaches the interval, so a
     * remainder of 29.998738 is a wait of thirty whole seconds: truncating it to 29, as `CarbonInterval::cascade()->forHumans()`
     * did at nine sites, tells a customer to come back while the gate is still shut.
     *
     * A row with NO issue time answers nought rather than the full interval. `Carbon::parse(null)` and `Carbon::parse('')` both
     * return the present moment (measured), so the fourteen sites this replaces read such a row as "issued just now" on EVERY
     * call and never let the code be asked for again -- a lock-out with no way out, since only a resend would write the missing
     * timestamp. Nought is the looser answer and it is the deliberate one: a row with no timestamp is no evidence of a recent
     * send, the attempt counter (`maximum_otp_hit`) is a separate gate, and the resend itself repairs the row.
     */
    public function remainingSecondsAfter(mixed $issuedAt): int
    {
        if ($issuedAt === null || $issuedAt === '') {
            return 0;
        }

        $remaining = $this->seconds() - Carbon::parse($issuedAt)->diffInSeconds();

        return $remaining > 0 ? (int) ceil($remaining) : 0;
    }

    /**
     * Whether a code issued at $issuedAt is still inside the interval, so the next may not be asked for yet.
     *
     * The same test the fourteen sites made with `$elapsed < $interval`: a code issued exactly the interval ago may be replaced.
     */
    public function tooSoonAfter(mixed $issuedAt): bool
    {
        return $this->remainingSecondsAfter($issuedAt) > 0;
    }
}
