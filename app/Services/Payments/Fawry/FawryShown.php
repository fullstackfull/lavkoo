<?php

namespace App\Services\Payments\Fawry;

use App\Enums\Payments\PaymentChannel;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Local\ProviderReply;
use Carbon\CarbonImmutable;

/** What the customer pays with outside the shop. The engine keeps the first one, so a page opened again shows the same and asks Fawry for nothing new. */
final class FawryShown
{
    /** The end that was asked for, kept so that a number found after a lost answer is shown with it. */
    public const END = 'fawry_ends_at_ms';

    private const TIME_OF_EGYPT = 'Africa/Cairo';

    /** Null where the answer holds nothing the customer could pay with. */
    public static function of(ProviderReply $said, FawryWay $way, Attempt $attempt, ?int $endsAtMs): ?ShownToPay
    {
        // The table of myFawry names its two fields otherwise than its example, so either is read.
        $link = $said->text('paymentDeepLink') ?: $said->text('deepLink');
        $opens = self::opensMyFawry(link: $link);
        $isInAnApp = in_array($attempt->route->channel, [PaymentChannel::ANDROID->value, PaymentChannel::IOS->value], true);
        $picture = array_values(array_filter([$said->text('walletQr'), $said->text('paymentQr'), $said->text('qrCode')], self::isAPicture(...)))[0] ?? null;
        $ends = self::timeOf(ms: $said->whole('expirationTime') ?? $endsAtMs);

        return match (true) {
            $way === FawryWay::NUMBER => self::number(number: FawryReference::numberIn(said: $said->text('referenceNumber')), endsAtMs: $endsAtMs),
            $way === FawryWay::WALLET && $attempt->paysFrom !== null => new ShownToPay(
                as: ShownToPay::REQUEST_SENT,
                text: $attempt->paysFrom->masked(),
                endsAt: $ends,
                programme: $attempt->route->way?->programme,
            ),
            // On the phone the link opens myFawry; elsewhere the phone reads the picture.
            $way === FawryWay::APP && $opens && ($isInAnApp || $picture === null) => new ShownToPay(as: ShownToPay::LINK, text: $link, endsAt: $ends),
            $picture !== null && !$way->isPaidOnItsPage() => new ShownToPay(as: ShownToPay::QR, text: $picture, endsAt: $ends, programme: $attempt->route->way?->programme),
            default => null,
        };
    }

    public static function number(?string $number, ?int $endsAtMs): ?ShownToPay
    {
        return $number === null ? null : new ShownToPay(as: ShownToPay::CODE, text: $number, endsAt: self::timeOf(ms: $endsAtMs), programme: 'fawry');
    }

    private static function timeOf(?int $ms): ?string
    {
        return $ms === null ? null : CarbonImmutable::createFromTimestampMs($ms, self::TIME_OF_EGYPT)->toIso8601String();
    }

    private static function isAPicture(string $text): bool
    {
        return preg_match('~^data:image/png;base64,[A-Za-z0-9+/=]+$~Di', $text) === 1
            || (parse_url($text, PHP_URL_SCHEME) === 'https' && in_array(parse_url($text, PHP_URL_HOST), ['atfawry.fawrystaging.com', 'www.atfawry.com', 'atfawry.com'], true));
    }

    private static function opensMyFawry(string $link): bool
    {
        return parse_url($link, PHP_URL_SCHEME) === 'https' && in_array(parse_url($link, PHP_URL_HOST), ['www.myfawry.com', 'myfawry.com'], true);
    }
}
