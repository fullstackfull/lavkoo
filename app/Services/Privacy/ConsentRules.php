<?php

namespace App\Services\Privacy;

use App\Services\Analytics\Support\AnalyticsPolicy;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Platform\Policy;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;

/**
 * Whether a person is asked before the shop measures them, advertises to them or writes to them: one rule for each country, decided in the panel.
 *
 * The country is the one the shop stands in: that of the storefront being served where there are several, and the home country everywhere else. Three answers:
 *
 *   ask_first                  nothing is measured, no advertising tag is loaded and no marketing is sent before a yes
 *   tell_and_allow_to_refuse   it goes on until the person says no
 *   do_not_ask                 nobody is asked, and a no that was said all the same is kept
 *
 * In the countries of {@see ALWAYS_ASKED} the first is fixed and no setting moves it. Elsewhere the owner chooses, and a country nobody chose for is asked first.
 *
 * The rule is in force once its row is stored, which its migration does. Code that runs before its migration, and an installation without the row, goes on by
 * what stood before it: the one switch of the analytics settings and the environment of the marketing consent.
 */
final class ConsentRules
{
    /** The name of the rule in {@see \App\Services\Platform\PolicyRegistry}. */
    public const RULE = 'consent_rule_by_country';

    public const ASK_FIRST = 'ask_first';
    public const TELL = 'tell_and_allow_to_refuse';
    public const DO_NOT_ASK = 'do_not_ask';

    /** The European Union, the rest of the European Economic Area and the United Kingdom. */
    public const ALWAYS_ASKED = [
        'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO',
        'SE', 'SI', 'SK', 'IS', 'LI', 'NO', 'GB',
    ];

    public function __construct(private readonly Policy $policy, private readonly AnalyticsPolicy $visits)
    {
    }

    public function isInForce(): bool
    {
        return $this->policy->isSet(self::RULE);
    }

    public static function isFixedIn(string $country): bool
    {
        return in_array(strtoupper(trim($country)), self::ALWAYS_ASKED, true);
    }

    public static function inWords(string $answer): string
    {
        return match ($answer) {
            self::TELL => translate('tell_and_allow_to_refuse'),
            self::DO_NOT_ASK => translate('do_not_ask'),
            default => translate('ask_first'),
        };
    }

    /** @param string $storefront the key of a shop, which is its country for every shop but a second one */
    public function of(string $storefront): string
    {
        $country = StorefrontCountry::of($storefront);

        return match (true) {
            self::isFixedIn($country) => self::ASK_FIRST,
            $this->isInForce() => $this->policy->get(self::RULE)[$country] ?? self::ASK_FIRST,
            default => $this->visits->requireConsent() ? self::ASK_FIRST : self::TELL,
        };
    }

    /** The rule of the shop this request is served by. */
    public function ofThisShop(): string
    {
        return $this->of(storefront: StorefrontCatalog::storefront() ?? HomeCountry::code());
    }

    /** Whether marketing messages follow this rule: it is in force, or one of the shop's countries leaves nothing to decide. */
    public function decidesMarketing(): bool
    {
        return $this->isInForce() || array_filter(self::countries(), self::isFixedIn(...)) !== [];
    }

    /**
     * What an app is told, so that it can ask in its own window: whether to ask, whether it may begin before the answer, and the header it brings the answer
     * in. Nothing where no rule is in force, which leaves the answer of such a server as it was.
     *
     * @return array{privacy_consent?: array{ask: bool, starts_before_the_answer: bool, header: string, accepted: string, refused: string, days: int}}
     */
    public function toldToTheApps(): array
    {
        $rule = $this->ofThisShop();

        return !$this->decidesMarketing() ? [] : ['privacy_consent' => [
            'ask' => $rule !== self::DO_NOT_ASK,
            'starts_before_the_answer' => $rule !== self::ASK_FIRST,
            'header' => PrivacyGate::APP_HEADER,
            'accepted' => PrivacyGate::ACCEPTED,
            'refused' => PrivacyGate::REFUSED_BY_AN_APP,
            'days' => PrivacyGate::DAYS_AN_ANSWER_IS_KEPT,
        ]];
    }

    /** @return list<string> the countries this shop sells in, which are those the owner is asked about */
    public static function countries(): array
    {
        return StorefrontResolver::fromConfig()->isEnabled() ? HomeCountry::with(StorefrontCountry::served()) : [HomeCountry::code()];
    }
}
