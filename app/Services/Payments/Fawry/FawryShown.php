<?php

namespace App\Services\Payments\Fawry;

use App\Enums\Payments\PaymentChannel;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Local\ProviderReply;
use Carbon\CarbonImmutable;

/**
 * What the customer pays with outside the shop, kept with the attempt so that a page opened again shows the same and asks Fawry for nothing new.
 */
final class FawryShown
{
    public const WAY = 'fawry_way';
    public const NUMBER = 'fawry_number';
    public const END = 'fawry_ends_at_ms';
    public const QR = 'fawry_qr';
    public const LINK = 'fawry_link';

    private const TIME_OF_EGYPT = 'Africa/Cairo';

    /** @return array<string, string|int> what is kept of the answer to the start, beside the way and the end that were asked for */
    public static function keptOf(ProviderReply $said): array
    {
        // The table of myFawry names its two fields otherwise than its example, so either is read.
        $qr = $said->text('walletQr') ?: $said->text('paymentQr') ?: $said->text('qrCode');
        $link = $said->text('paymentDeepLink') ?: $said->text('deepLink');

        return array_filter([
            self::NUMBER => FawryReference::numberIn(said: $said->text('referenceNumber')),
            self::END => $said->whole('expirationTime'),
            self::QR => self::isAPicture(text: $qr) ? $qr : null,
            self::LINK => self::opensMyFawry(link: $link) ? $link : null,
        ], static fn (mixed $one): bool => $one !== null);
    }

    public static function wayOf(Attempt $attempt): ?FawryWay
    {
        return FawryWay::tryFrom((string) ($attempt->kept[self::WAY] ?? '')) ?? FawryWay::of(way: $attempt->route->way);
    }

    /** Null for a way that is paid on a page of Fawry, and where there is nothing to show yet. */
    public static function of(Attempt $attempt): ?ShownToPay
    {
        $kept = static fn (string $name): ?string => isset($attempt->kept[$name]) ? (string) $attempt->kept[$name] : null;
        $isInAnApp = in_array($attempt->route->channel, [PaymentChannel::ANDROID->value, PaymentChannel::IOS->value], true);

        [$as, $text] = match (self::wayOf(attempt: $attempt)) {
            FawryWay::NUMBER => [ShownToPay::CODE, $kept(self::NUMBER)],
            FawryWay::WALLET => [ShownToPay::QR, $kept(self::QR)],
            // On the phone the link opens myFawry; elsewhere the phone reads the picture.
            FawryWay::APP => $kept(self::LINK) !== null && ($isInAnApp || $kept(self::QR) === null) ? [ShownToPay::LINK, $kept(self::LINK)] : [ShownToPay::QR, $kept(self::QR)],
            default => [null, null],
        };

        return $text === null ? null : new ShownToPay(
            as: $as,
            text: $text,
            endsAt: $kept(self::END) === null ? null : CarbonImmutable::createFromTimestampMs((int) $kept(self::END), self::TIME_OF_EGYPT)->toIso8601String(),
            programme: $as === ShownToPay::CODE ? 'fawry' : null,
        );
    }

    /** The answer with what the attempt will show once the answer is kept. */
    public static function beside(Attempt $attempt, ProviderAnswer $answer): ProviderAnswer
    {
        $after = new Attempt(...[...get_object_vars($attempt), 'kept' => [...$attempt->kept, ...$answer->keep]]);

        return new ProviderAnswer(...[...get_object_vars($answer), 'shown' => self::of(attempt: $after)]);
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
