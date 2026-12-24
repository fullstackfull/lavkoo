<?php

namespace App\Services\Marketing;

/**
 * The names a consent decision is filed under, in one place, so a sender and the gate can never disagree by a typo.
 *
 * A CHANNEL is how the message travels. A PURPOSE is what the message is for. Both are part of the key, because
 * agreeing to a newsletter is not agreeing to a WhatsApp template, and agreeing to be reminded about a cart is not
 * agreeing to a campaign.
 *
 * All four channels are listed, not only the three that have a gated sender today: a decision is stored against the
 * channel it was given for, and MarketingUnsubscribeLink refuses a token naming anything outside these lists. SMS has
 * no marketing sender on main at all, so it is listed and ungated. PUSH has exactly one send with a person to ask
 * about -- the referral notice, gated by SendReferralRegistrationNotificationListener -- and one without: the admin's
 * topic broadcast goes to a global topic, so there is no recipient to look a decision up for (tracker I1-05).
 */
final class MarketingConsent
{
    public const CHANNEL_EMAIL = 'email';

    public const CHANNEL_SMS = 'sms';

    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const CHANNEL_PUSH = 'push';

    public const CHANNELS = [self::CHANNEL_EMAIL, self::CHANNEL_SMS, self::CHANNEL_WHATSAPP, self::CHANNEL_PUSH];

    public const PURPOSE_NEWSLETTER = 'newsletter';

    public const PURPOSE_ABANDONED_CART = 'abandoned_cart';

    public const PURPOSE_CART_MARKETING = 'cart_marketing';

    public const PURPOSE_BROADCAST = 'broadcast';

    /**
     * The push that tells a referrer their code was used: a marketing message about one person's own referral, which is not any of the four
     * above. A fifth purpose rather than a fourth overloaded, because a purpose is half the key a decision is filed under: filing it as
     * `broadcast` would make withdrawing from the admin's campaign also stop this notice, and agreeing to one agreeing to the other.
     */
    public const PURPOSE_REFERRAL = 'referral';

    public const PURPOSES = [
        self::PURPOSE_NEWSLETTER,
        self::PURPOSE_ABANDONED_CART,
        self::PURPOSE_CART_MARKETING,
        self::PURPOSE_BROADCAST,
        self::PURPOSE_REFERRAL,
    ];

    public const POLICY_OPT_IN = 'opt_in';

    public const POLICY_OPT_OUT = 'opt_out';

    /**
     * The six markets, spelled the one way they are stored.
     *
     * A PHP constant cannot be computed, so this list cannot literally BE AddressCountry's: it is the five
     * GCC_SPELLINGS keys plus Saudi Arabia, which AddressCountry answers from its own SAUDI list. What keeps the two
     * from drifting is a test, not a comment — MarketingMarketTest::test_the_six_markets_are_the_markets_the_address_book_knows.
     */
    public const MARKETS = ['SA', 'AE', 'KW', 'QA', 'BH', 'OM'];

    public const SOURCE_REGISTRATION = 'registration';

    public const SOURCE_ACCOUNT_PAGE = 'account_page';

    public const SOURCE_NEWSLETTER_FORM = 'newsletter_form';

    public const SOURCE_UNSUBSCRIBE_LINK = 'unsubscribe_link';

    /**
     * A market spelled the one way it is stored and compared: an upper-case ISO code.
     *
     * THERE IS ONE RULE AND IT LIVES HERE, because the two engines disagree about the rest. The column is utf8mb4
     * with a case-INSENSITIVE collation on MySQL and MariaDB, where 'sa' finds a row stored as 'SA'; SQLite compares
     * text BINARY, where it does not. Normalising on the write and leaving the read alone would therefore have made
     * the same call answer differently on the two engines — found by self-review, not by a failing test, because no
     * caller passes a lower-case market today.
     */
    public static function market(string $market): string
    {
        return mb_strtoupper(trim($market));
    }

    /**
     * Is this one of the six markets?
     *
     * Asked wherever a market arrives from outside this application — a deployment's own configuration, a token out of
     * an e-mail — because `market` is char(2): a longer value is SILENTLY TRUNCATED by a non-strict MySQL and RAISES
     * under the strict-mode job, and a truncated market is never found again by the read that normalised it, so a
     * recorded withdrawal stops being honoured. Measured on MariaDB 10.11.14 by an independent review: a home market
     * of 'Saudi Arabia' was asked about as 'SAUDI ARABIA', stored as 'SA', and never matched again.
     */
    public static function isMarket(string $market): bool
    {
        return in_array(self::market($market), self::MARKETS, true);
    }
}
