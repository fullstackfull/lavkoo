<?php

namespace App\Services\Marketing;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\URL;

/**
 * The unsubscribe link a marketing message carries, and how to read one back.
 *
 * It names the shop's market and the channel the message came on, and opening it withdraws that channel in that market. The
 * purpose it also names is the message it was printed in.
 *
 * IT NAMES THE PERSON BY EVERY NAME THE MESSAGE USED. A message to an account's e-mail address names the account and the
 * address, because the two part: the account may move to another address, and the mailbox that said stop is still a mailbox.
 *
 * A LINK WRITTEN BEFORE A SHOP WAS THE KEY names the country of its reader's address, and nothing in it says which shop wrote.
 * It carries no version, which is how it is told apart, and it stops every shop, as it did on the day it was sent.
 *
 * TWO INDEPENDENT BARRIERS, because one is not enough for a link that is sent to a stranger and opened without a
 * login:
 *
 *  1. The URL is SIGNED (URL::signedRoute, the same mechanism the abandoned-cart recovery link already uses and the
 *     `signed` middleware verifies). The signature covers the whole URL, so a visitor who holds one valid link cannot
 *     edit any part of it — not the subject, not the channel, not the purpose — and still be let in.
 *  2. The token itself is ENCRYPTED with the application key, so it is opaque. There is no account id and no address
 *     in it to read, and nothing sequential to walk: the next id is not the next token, because there are no ids.
 *
 * What an attacker holding one valid link can therefore do is unsubscribe the person that link was written for, from
 * the one channel and market it names. That is what an unsubscribe link is for.
 *
 * THE SIGNATURE DOES NOT EXPIRE, deliberately. People unsubscribe from old mail, and an unsubscribe link that has
 * timed out is a legal problem rather than a security one: the link can only ever REMOVE consent, never add it, so
 * there is nothing for a stale one to be abused for.
 */
final class MarketingUnsubscribeLink
{
    public const ROUTE = 'marketing.unsubscribe';

    /** The first version whose market is the market of a shop. A token that names no version is older. */
    private const NAMES_ITS_SHOP = 2;

    /** What a WhatsApp template's variable is mapped to when the link takes its place. */
    public const TEMPLATE_FIELD = 'marketing.unsubscribe_url';

    /**
     * Whether a template mapping has a place for the link. A template is approved with its variables at the provider and the link can only take
     * the place of one of them, so a mapping that names it nowhere, or for a variable the approved text does not have, is a message nobody can
     * refuse.
     *
     * @param array<int|string, string|null>|null $variableMapping
     * @param string|null $templateText the approved text, where the caller has read it
     */
    public static function hasAPlaceIn(?array $variableMapping, ?string $templateText = null): bool
    {
        $variable = array_search(self::TEMPLATE_FIELD, $variableMapping ?? [], true);

        return $variable !== false && ($templateText === null || str_contains($templateText, '{{' . $variable . '}}'));
    }

    /** @param string|null $sentTo the address the message goes to, when it goes to one */
    public static function forCustomer(int $customerId, string $market, string $channel, string $purpose, ?string $sentTo = null): string
    {
        return self::url(
            subjectHash: MarketingSubject::forCustomer(customerId: $customerId),
            addressHash: $sentTo === null ? null : MarketingSubject::forEmail(email: $sentTo),
            customerId: $customerId,
            market: $market,
            channel: $channel,
            purpose: $purpose,
        );
    }

    public static function forEmail(string $email, string $market, string $channel, string $purpose): string
    {
        return self::url(
            subjectHash: MarketingSubject::forEmail(email: $email),
            addressHash: null,
            customerId: null,
            market: $market,
            channel: $channel,
            purpose: $purpose,
        );
    }

    /**
     * What a token says, or null when it says nothing this application wrote.
     *
     * The one try/catch in this class, and it has a recovery: a token that was tampered with, truncated by a mail
     * client or encrypted under a previous application key is answered with the same neutral page as any other, so the
     * answer never tells a visitor whether a subject exists.
     *
     * `markets` is what the link stops, and `market` the one it names, which is all of it for a link that names its shop.
     *
     * @return array{subject_hash: string, address_hash: string|null, market: string, markets: list<string>, channel: string, purpose: string,
     *     customer_id: int|null}|null
     */
    public static function read(string $token): ?array
    {
        $padded = strtr($token, '-_', '+/');
        $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);

        try {
            $payload = json_decode(Crypt::decryptString($padded), true);
        } catch (DecryptException) {
            return null;
        }

        if (!is_array($payload)) {
            return null;
        }

        foreach (['subject_hash', 'market', 'channel', 'purpose'] as $required) {
            if (!isset($payload[$required]) || !is_string($payload[$required]) || $payload[$required] === '') {
                return null;
            }
        }

        if (!in_array($payload['channel'], MarketingConsent::CHANNELS, true)) {
            return null;
        }

        if (!in_array($payload['purpose'], MarketingConsent::PURPOSES, true)) {
            return null;
        }

        // A market this application does not sell in is not acted on: `market` is char(2), so a longer one would be
        // truncated on the write and never found by the read. Each of these three is a guard of its own, because a
        // mutation that removed only the purpose half of the single condition they used to share stayed green.
        if (!MarketingConsent::isMarket($payload['market'])) {
            return null;
        }

        $market = MarketingConsent::market($payload['market']);
        $namesItsShop = ($payload['version'] ?? null) === self::NAMES_ITS_SHOP;

        return [
            'subject_hash' => $payload['subject_hash'],
            'address_hash' => $payload['address_hash'] ?? null,
            'market' => $market,
            'markets' => $namesItsShop ? [$market] : array_values(array_unique([$market, ...MarketingMarket::ofEveryShop()])),
            'channel' => $payload['channel'],
            'purpose' => $payload['purpose'],
            'customer_id' => isset($payload['customer_id']) ? (int) $payload['customer_id'] : null,
        ];
    }

    private static function url(
        string $subjectHash,
        ?string $addressHash,
        ?int $customerId,
        string $market,
        string $channel,
        string $purpose,
    ): string {
        $token = Crypt::encryptString((string) json_encode([
            'version' => self::NAMES_ITS_SHOP,
            'subject_hash' => $subjectHash,
            ...($addressHash === null ? [] : ['address_hash' => $addressHash]),
            'customer_id' => $customerId,
            'market' => MarketingConsent::market($market),
            'channel' => $channel,
            'purpose' => $purpose,
        ]));

        return URL::signedRoute(self::ROUTE, ['token' => rtrim(strtr($token, '+/', '-_'), '=')]);
    }
}
