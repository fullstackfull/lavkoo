<?php

namespace App\Services\Payments\Iraq\Fib;

use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Local\ProviderReply;

/**
 * What FIB gives a customer to pay with: a QR it has drawn already, a code to type, and a link into each of its three apps. The names of the links are the
 * words on the buttons of the page a payment outside the shop has (docs/payments/doors.md).
 */
final class FibShown
{
    private const APPS = ['fib_personal' => 'personalAppLink', 'fib_business' => 'businessAppLink', 'fib_corporate' => 'corporateAppLink'];

    private const A_DRAWN_QR = '#^data:image/(?:png|jpe?g|gif|webp);base64,[A-Za-z0-9+/=]+$#D';

    private const A_CODE = '/^[A-Za-z0-9\-]{4,32}$/D';

    /** Null where the answer carries nothing anybody could pay with. */
    public static function in(ProviderReply $made): ?ShownToPay
    {
        $qr = self::only(pattern: self::A_DRAWN_QR, text: $made->text('qrCode'));
        $code = self::only(pattern: self::A_CODE, text: $made->text('readableCode'));
        $links = self::linksIn(made: $made);
        $shown = match (true) {
            $qr !== null => [ShownToPay::QR, $qr],
            $code !== null => [ShownToPay::CODE, $code],
            $links !== [] => [ShownToPay::LINK, $links[0]['url']],
            default => null,
        };

        return $shown === null ? null : new ShownToPay(
            as: $shown[0],
            text: $shown[1],
            endsAt: $made->text('validUntil') ?: null,
            programme: FibConnector::KEY,
            code: $code,
            links: $links,
        );
    }

    /** @return list<array{to: string, url: string}> */
    private static function linksIn(ProviderReply $made): array
    {
        $links = array_map(
            static fn (string $words, string $name): array => ['to' => $words, 'url' => $made->text($name)],
            array_keys(self::APPS),
            self::APPS,
        );

        return array_values(array_filter($links, static fn (array $link): bool => FibAccount::standsUnder(address: $link['url'], domains: config('fib.link_domains'))));
    }

    private static function only(string $pattern, string $text): ?string
    {
        return preg_match($pattern, $text) === 1 ? $text : null;
    }
}
