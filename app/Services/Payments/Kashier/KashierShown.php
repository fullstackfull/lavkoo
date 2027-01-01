<?php

namespace App\Services\Payments\Kashier;

use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ShownToPay;

/** Keeps what the customer was shown with the attempt, so that the same QR or code is shown when the page is opened again and no second one is made. */
final class KashierShown
{
    private const AS = 'shown_as';

    private const TEXT = 'shown_text';

    private const ENDS_AT = 'shown_ends_at';

    private const PROGRAMME = 'shown_programme';

    /** @return array<string, string|null> */
    public static function toKeep(ShownToPay $shown): array
    {
        return [self::AS => $shown->as, self::TEXT => $shown->text, self::ENDS_AT => $shown->endsAt, self::PROGRAMME => $shown->programme];
    }

    public static function of(Attempt $attempt): ?ShownToPay
    {
        $as = $attempt->kept[self::AS] ?? null;

        return $as === null ? null : new ShownToPay(
            as: (string) $as,
            text: $attempt->kept[self::TEXT] ?? null,
            endsAt: $attempt->kept[self::ENDS_AT] ?? null,
            programme: $attempt->kept[self::PROGRAMME] ?? null,
        );
    }
}
