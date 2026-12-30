<?php

namespace App\Services\Notification;

use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontMarketingStop;
use App\Services\Storefront\StorefrontPushTopics;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use JsonException;

/**
 * Which markets one admin broadcast is for (I1-04, A1-17).
 *
 * The four questions a broadcast asks about markets are answered here once, because they have to agree with each other exactly: which
 * markets an operator may choose, what is stored, which push topics it is published to, and which customers' app inbox lists it. A second
 * copy of any of them is a broadcast that is published to Kuwait and listed in Saudi Arabia.
 *
 * **No market chosen means EVERY market**, which is the platform of today and every row an installation already has -- see the migration for
 * why that is the opposite of the convention the configuration tables use. A market chosen means that market and no other.
 *
 * **The topic a market's broadcast is published to is the market's own**, built by {@see StorefrontPushTopics} so that the server and the
 * app build one name in one place. A broadcast that names no market goes to the platform-wide topic, as it always has, AND to each market's
 * own: a device of a build older than the market topics holds only the first, and a device of a newer one only the second.
 *
 * **The platform-wide topic is the default market's**, because a build that holds nothing else shows nothing but the default shop. No other
 * market's broadcast ever goes to it. The default market's own goes to it as well while {@see SETTING_ON_BOTH_TOPICS} is on.
 *
 * **A device that holds several of these topics is told once** ({@see OnePushPerDevice}), so what this class hands out is a list of
 * messages and not a list of topics: published topic by topic, one broadcast would ring a phone twice.
 *
 * **A market that may not sell is not published to** (I1-07). A broadcast is classified `push`/`notification` = MARKETING by
 * {@see NotificationTypeRegistry}, and a marketing message to a market that cannot take an order invites a purchase nobody can make --
 * which is the whole reason {@see StorefrontMarketingStop} exists. That makes FIVE questions, not four, and the fifth is deliberately a
 * separate one: who a broadcast is AIMED at is what is stored, and {@see topicsToPublish()} answers where it may be published TODAY. They
 * are not the same question -- a broadcast's audience does not change because a market is paused for an afternoon -- and
 * {@see messagesToPublish()} is the one way out of this class, for the send and for the resend, so the stop cannot be asked on one and not
 * on the other.
 */
#[Singleton]
final class BroadcastMarkets
{
    public const COLUMN = 'storefront_countries';

    public const TABLE = 'notifications';

    /** What the registry classifies an admin broadcast as, and therefore what the marketing stop is asked about. */
    private const CHANNEL = NotificationTypeRegistry::PUSH;

    private const TYPE = 'notification';

    /** The switch that decides whether a broadcast asks the stop. Off as shipped; `config/gcc.php` says at length why it is its own. */
    private const SETTING = 'gcc.notifications.broadcast_asks_the_marketing_stop';

    /** The switch that keeps the default market's broadcasts on the platform-wide topic too. Off as shipped; `config/gcc.php` says until when. */
    private const SETTING_ON_BOTH_TOPICS = 'gcc.notifications.default_market_also_on_the_platform_topic';

    private ?bool $columnReady = null;

    public function __construct(private readonly StorefrontMarketingStop $marketingStop)
    {
    }

    /** Whether a broadcast can name markets at all: storefronts are on and the migration has run. */
    public function applies(): bool
    {
        return (bool) config('gcc.storefronts.enabled', false) && $this->columnExists();
    }

    /**
     * The markets an operator may choose from, narrowed to the employee's own.
     *
     * An employee restricted to Kuwait is offered Kuwait, so a broadcast of theirs can reach Kuwait and nothing else; the "every market"
     * choice is not theirs to make and the screen does not offer it (see {@see mayChooseEveryMarket()}).
     *
     * @return list<string>
     */
    public function choices(): array
    {
        // The rule itself is OperatorMarkets', because the wording screens ask the same question about the market whose words are being
        // written and a second copy of it would be a broadcast published to one market and wording written for another.
        return $this->applies() ? app(OperatorMarkets::class)->choices() : [];
    }

    /** Whether this employee may send a broadcast to every market. A restricted employee may not: their reach is their own markets. */
    public function mayChooseEveryMarket(): bool
    {
        return app(OperatorMarkets::class)->mayActForThePlatform();
    }

    /**
     * What to store for the markets a broadcast is for -- an already accepted list, so that the markets stored and the topics published to
     * are the same list and cannot drift.
     *
     * @param list<string> $markets
     * @return array{storefront_countries: string|null}|array{} the column to write, or nothing at all while the migration has not run
     */
    public function columnFor(array $markets): array
    {
        return $this->columnExists() ? [self::COLUMN => $this->encode($markets)] : [];
    }

    /**
     * Whether this employee may send a broadcast at all.
     *
     * An employee whose country scope grants them NO market reaches nobody, and an empty list of markets means "every market" -- so without
     * this question such an employee would send platform-wide, which is the widest reach on the platform and the exact opposite of what their
     * scope says. While storefronts are off nothing is narrowed and every employee may broadcast, as they always have.
     */
    public function mayBroadcast(): bool
    {
        return !$this->applies() || $this->mayChooseEveryMarket() || $this->choices() !== [];
    }

    /**
     * The markets of the chosen value that this employee may actually send to, in the order they were configured.
     *
     * An empty list is returned ONLY for an employee who may reach every market: that is what an unmarked broadcast has always been. For a
     * RESTRICTED employee the result is always one or more of their own markets, whatever the form carried -- nothing chosen, a market that
     * is not theirs, or a code that is not a market at all -- because "every market" is a reach they do not have and a form value must never
     * be able to widen it. An employee whose scope grants nothing is refused before this, by {@see mayBroadcast()}.
     *
     * @return list<string>
     */
    public function accepted(mixed $chosen): array
    {
        if (!$this->applies()) {
            return [];
        }

        $choices = $this->choices();
        $asked = array_values(array_filter(array_map(
            static fn (mixed $code): string => strtoupper(trim((string) $code)),
            is_array($chosen) ? $chosen : ($chosen === null || $chosen === '' ? [] : [$chosen]),
        )));
        $accepted = $asked === [] ? [] : array_values(array_intersect($choices, $asked));

        return $accepted !== [] || $this->mayChooseEveryMarket() ? $accepted : $choices;
    }

    /**
     * The markets a stored broadcast is for, as the row holds them.
     *
     * @return list<string> empty for every market
     */
    public function of(mixed $stored): array
    {
        if (!is_string($stored) || trim($stored) === '') {
            return [];
        }

        try {
            $decoded = json_decode($stored, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($decoded)
            ? array_values(array_filter(array_map(static fn (mixed $code): string => strtoupper(trim((string) $code)), $decoded)))
            : [];
    }

    /**
     * These markets as a person reads them: their names, or "every market" for none. Nothing in a shop of one country, where a message has one place to go.
     *
     * @param list<string> $markets
     */
    public function named(array $markets): string
    {
        return match (true) {
            array_filter($markets, StorefrontChoice::isTold(...)) !== [] => implode(Session::get('direction') === 'rtl' ? '، ' : ', ', array_map(StorefrontChoice::nameOf(...), $markets)),
            StorefrontResolver::fromConfig()->isEnabled() => translate('every_market'),
            default => '',
        };
    }

    /**
     * Whether this employee may open, change, switch, send again or delete a STORED broadcast: every market it is for is one of theirs.
     *
     * One that names no market is for every market, so it needs an employee who holds them all. It is refused rather than narrowed, because a
     * broadcast somebody sent to the whole platform must not become Kuwait's by being edited from Kuwait.
     */
    public function mayChange(mixed $stored): bool
    {
        if (!$this->applies() || $this->mayChooseEveryMarket()) {
            return true;
        }

        return app(OperatorMarkets::class)->mayActForEveryOneOf(
            markets: $this->of(stored: $stored) ?: StorefrontResolver::fromConfig()->configuredCountries(),
        );
    }

    /**
     * Narrows a query of the broadcasts to the ones this employee is listed: the ones that reach a market of theirs, which the ones that name
     * no market do. Untouched for an employee no scope restricts, and while a broadcast can name no market.
     */
    public function onlyListedForTheOperator(Builder $query): Builder
    {
        return $this->applies() && !$this->mayChooseEveryMarket() ? $this->onlyReachingAnyOf(query: $query, markets: $this->choices()) : $query;
    }

    /**
     * What is sent for one broadcast NOW, addressed so that a device holding several of its topics is told once.
     *
     * Both the send and the resend publish exactly this. An empty list is a fact the operator needs, not a quiet success: nobody may be
     * told, and the caller is expected to say so.
     *
     * @param list<string> $markets
     * @return list<array{topic: string}|array{condition: string}>
     */
    public function messagesToPublish(array $markets): array
    {
        return OnePushPerDevice::over(topics: $this->topicsToPublish(markets: $markets));
    }

    /**
     * The topics a broadcast may be published to NOW. Private, so that nobody publishes to them one by one ({@see messagesToPublish()}).
     *
     * While storefronts are off there is one shop, the default market's, and every device that hears it holds the platform-wide topic. A
     * broadcast that names no market is that shop's, and so is one that was sent for its market while there were several: sending it again
     * reaches the people it was for. One that names only other markets is for people the platform does not serve now.
     *
     * @param list<string> $markets
     * @return list<string>
     */
    private function topicsToPublish(array $markets): array
    {
        if (!(bool) config('gcc.storefronts.enabled', false)) {
            return $markets === [] || $this->namesTheDefaultMarket(markets: $markets) ? [StorefrontPushTopics::CUSTOMER_MARKETING] : [];
        }

        return $markets === [] ? $this->topicsOfEveryMarket() : $this->topicsOfTheMarketsNamed(markets: $markets);
    }

    /**
     * A broadcast that names no market: the platform-wide topic it has always gone to, and every market's own.
     *
     * The way to a market's own topic asks the stop whatever {@see SETTING} says: that way is new, and a market that cannot take an order
     * is better not told about offers. The platform-wide topic is asked about only once the operator has switched the stop on, and then for
     * the market it belongs to, the default one: another market that is paused is no reason to keep a broadcast from it.
     *
     * @return list<string>
     */
    private function topicsOfEveryMarket(): array
    {
        $selling = array_values(array_filter(StorefrontResolver::fromConfig()->configuredCountries(), $this->maySellNow(...)));

        return $this->topicsOf(
            markets: $selling,
            andThePlatformTopic: !$this->asksTheMarketingStop() || $this->namesTheDefaultMarket(markets: $selling),
        );
    }

    /**
     * A broadcast for these markets: their own topics, less the markets that may not sell while the stop is on (I1-07).
     *
     * When every market it names is stopped it goes NOWHERE, which is not what an empty list of markets means on the way in.
     *
     * @param list<string> $markets
     * @return list<string>
     */
    private function topicsOfTheMarketsNamed(array $markets): array
    {
        $publishable = $this->asksTheMarketingStop() ? array_values(array_filter($markets, $this->maySellNow(...))) : $markets;

        return $this->topicsOf(
            markets: $publishable,
            andThePlatformTopic: (bool) config(self::SETTING_ON_BOTH_TOPICS, false) && $this->namesTheDefaultMarket(markets: $publishable),
        );
    }

    /**
     * @param list<string> $markets
     * @return list<string> the platform-wide topic first, because it is the one a device that holds several is told through
     */
    private function topicsOf(array $markets, bool $andThePlatformTopic): array
    {
        return array_values(array_filter([
            $andThePlatformTopic ? StorefrontPushTopics::CUSTOMER_MARKETING : null,
            ...array_map(static fn (string $market): ?string => StorefrontPushTopics::customerMarketing(country: $market), $markets),
        ]));
    }

    /** @param list<string> $markets */
    private function namesTheDefaultMarket(array $markets): bool
    {
        return in_array(StorefrontResolver::fromConfig()->defaultCountry(), $markets, true);
    }

    private function maySellNow(string $market): bool
    {
        return !$this->marketingStop->skips(channel: self::CHANNEL, type: self::TYPE, country: $market);
    }

    /** Whether a broadcast asks the marketing stop at all. Off as shipped, which is the platform of today; see the setting for why. */
    public function asksTheMarketingStop(): bool
    {
        return (bool) config(self::SETTING, false);
    }

    /**
     * Narrows a query of the broadcasts to the ones a customer of the market in force should be shown: the ones that name their market and
     * the ones that name none.
     *
     * While storefronts are off, or before the migration has run, the query comes back untouched and the inbox is the one every customer has
     * always been shown.
     */
    public function onlyForTheMarketInForce(Builder $query): Builder
    {
        if (!$this->applies()) {
            return $query;
        }

        $market = strtoupper(trim(StorefrontContext::current()->storefront));

        return $this->onlyReachingAnyOf(query: $query, markets: [$market]);
    }

    /** @param list<string> $markets */
    private function onlyReachingAnyOf(Builder $query, array $markets): Builder
    {
        return $query->where(static function (Builder $scoped) use ($markets): void {
            $scoped->whereNull(self::COLUMN)
                ->orWhere(self::COLUMN, '')
                ->orWhere(self::COLUMN, '[]');

            // The stored list is a JSON array of two-letter codes, so a market's own code IN QUOTES cannot match a fragment of another: "KW"
            // is not a substring of any other code, and the quotes stop a future value from colliding with one. The column takes the server's
            // own `utf8mb4_unicode_ci` collation, so this match is case-INSENSITIVE -- which is the safe direction and is deliberate rather
            // than overlooked: it can only widen the match, never hide a market's own broadcast from it, and nothing but `accepted()` writes
            // the column, which upper-cases every code it stores.
            foreach ($markets as $market) {
                $scoped->orWhere(self::COLUMN, 'like', '%"' . $market . '"%');
            }
        });
    }

    /** Forgets what was read about the schema, for a test that adds the column after something has already asked. */
    public function flush(): void
    {
        $this->columnReady = null;
    }

    /**
     * @param list<string> $markets
     */
    private function encode(array $markets): ?string
    {
        if ($markets === []) {
            return null;
        }

        try {
            return json_encode(array_values(array_unique($markets)), JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
    }

    private function columnExists(): bool
    {
        return $this->columnReady ??= Schema::hasTable(self::TABLE) && Schema::hasColumn(self::TABLE, self::COLUMN);
    }
}
