<?php

namespace App\Services\Payments\Iraq\Wayl;

use App\Enums\Payments\PaymentMethodKind;

/**
 * What the customer really paid with on the page of Wayl, kept beside an attempt that stays Wayl's. Empty until Wayl says it.
 *
 * Wayl publishes no list of the names in `paymentMethod`. Its own word is always kept; the three it spells elsewhere in its interface are kept by our names as
 * well, so that the settlements find the charge that was agreed for them. Any other is not guessed at.
 */
final class WaylPaidWith
{
    public const SAID = 'wayl_paid_with';

    private const WAY = 'paid_way';

    private const PROGRAMME = 'paid_programme';

    private const KNOWN = [
        'qicard' => [PaymentMethodKind::CARD, 'qi_card'],
        'fib' => [PaymentMethodKind::PROVIDER_APP, 'fib'],
        'zaincash' => [PaymentMethodKind::MOBILE_WALLET, 'zaincash'],
    ];

    /** @return array<string, string> */
    public static function of(string $said): array
    {
        $said = mb_substr($said, 0, 60);
        [$way, $programme] = self::KNOWN[(string) preg_replace('/[^a-z]/', '', strtolower($said))] ?? [null, null];

        return array_filter([self::SAID => $said, self::WAY => $way?->value, self::PROGRAMME => $programme]);
    }
}
