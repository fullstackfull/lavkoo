<?php

namespace App\Services\Payments\Fawry;

use App\Services\Payments\Local\ProviderReply;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use SensitiveParameter;

/**
 * What Fawry signs and wants signed: the SHA-256 of fields written one after the other with the secure key at the end, in an order that differs from page to
 * page (developers.fawrystaging.com, read 1 January 2027; the pages are listed in docs/payments/fawrypay.md).
 */
final class FawrySignature
{
    public static function of(#[SensitiveParameter] string $secureKey, string ...$fields): string
    {
        return hash('sha256', implode('', $fields) . $secureKey);
    }

    /**
     * The hosted page: merchant, reference, the profile of the customer (none is sent), address to come back to, then each line by its number.
     *
     * @param list<array{itemId: string, price: string, quantity: string}> $lines
     */
    public static function ofAPage(#[SensitiveParameter] string $secureKey, string $merchant, string $reference, string $returnTo, array $lines): string
    {
        usort($lines, static fn (array $one, array $other): int => strcmp($one['itemId'], $other['itemId']));

        return self::of($secureKey, $merchant, $reference, $returnTo, ...array_map(static fn (array $line): string => $line['itemId'] . $line['quantity'] . $line['price'], $lines));
    }

    /** The notification V2 over its own fields. An empty key vouches for nothing. */
    public static function holds(ProviderReply $notification, #[SensitiveParameter] ?string $secureKey): bool
    {
        $signed = self::signedTextOf(notification: $notification);

        return $secureKey !== null && $secureKey !== '' && $signed !== null
            && hash_equals(self::of($secureKey, $signed), strtolower($notification->text('messageSignature')));
    }

    /** What the signature is over, or null where a field is missing that it needs. */
    public static function signedTextOf(ProviderReply $notification): ?string
    {
        $said = static fn (string $name): string => $notification->text($name);
        $paid = self::twoPlaces($said('paymentAmount'));
        $ordered = self::twoPlaces($said('orderAmount'));

        return $paid === null || $ordered === null || $said('fawryRefNumber') === '' || $said('merchantRefNumber') === '' || $said('orderStatus') === ''
            ? null
            // The reference of the payment is spelled as Fawry spells it.
            : $said('fawryRefNumber') . $said('merchantRefNumber') . $paid . $ordered . $said('orderStatus') . $said('paymentMethod') . $said('paymentRefrenceNumber');
    }

    private static function twoPlaces(string $amount): ?string
    {
        return preg_match('/^\d+(\.\d+)?$/', $amount) === 1 ? (string) BigDecimal::of($amount)->toScale(2, RoundingMode::HALF_UP) : null;
    }
}
