<?php

namespace App\Services\Identity;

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
 * What this class deliberately does **not** own yet is the arithmetic the figure is put to. Fourteen call sites still write
 * `Carbon::parse($row->created_at)->diffInSeconds() < $interval` and `$interval - Carbon::parse($row->created_at)->diffInSeconds()`
 * by hand, and seven more reuse the same figure for a different question -- the window in which `maximum_otp_hit` attempts must
 * land for a temporary block to be armed. Collapsing the first fourteen is not a rename: Carbon 3 signs and *floats* that
 * difference, so the subtraction yields a float, and the three sites that concatenate it tell a customer to "please try again
 * after 29.998738 seconds" (measured, 2026-12-14). Rounding that is a change to what a customer reads and wants a test that
 * names it, so it is a card of its own and not a quiet side-effect of giving the setting a reader.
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
}
