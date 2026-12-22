<?php

namespace App\Services\Notification;

use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Container\Attributes\Singleton;

/**
 * Which markets the employee at the screen may choose from, answered ONCE for every screen that asks.
 *
 * The rule is small and the cost of two copies of it is not: a screen that offers a market the employee's country scope does not grant is
 * a restricted employee writing another country's wording, and a screen that offers too few is an operator told their own market does not
 * exist. {@see BroadcastMarkets} asked it first, for the audience of a broadcast; the wording screens ask the same question about the
 * market whose words are being written, so the answer lives here and both read it.
 *
 * **An unrestricted employee is offered every configured market and may also choose none**, which on every screen means "the platform's
 * own" -- the broadcast that reaches every market, the wording every market falls back to. A RESTRICTED employee is offered their own
 * markets and may not choose none, because "the platform's own" is a reach their scope does not grant.
 *
 * While storefronts are off there are no markets to choose and this answers an empty list: a one-market platform has one set of words.
 */
#[Singleton]
final class OperatorMarkets
{
    /**
     * The markets this employee may choose, in the order they were configured.
     *
     * @return list<string>
     */
    public function choices(): array
    {
        if (!(bool) config('gcc.storefronts.enabled', false)) {
            return [];
        }

        $configured = StorefrontResolver::fromConfig()->configuredCountries();
        $allowed = app(StaffCountryScope::class)->countriesOf(admin: auth('admin')->user());

        return $allowed === null ? $configured : array_values(array_intersect($configured, $allowed));
    }

    /** Whether this employee may act for the platform rather than for one market: true for an employee no country scope restricts. */
    public function mayActForThePlatform(): bool
    {
        return app(StaffCountryScope::class)->countriesOf(admin: auth('admin')->user()) === null;
    }

    /**
     * Whether every one of these markets is the employee's to act for: what they may change of something that is for a set of markets.
     *
     * @param list<string> $markets
     */
    public function mayActForEveryOneOf(array $markets): bool
    {
        return array_diff($markets, $this->choices()) === [];
    }

    /**
     * The ONE market a form value names, or null for the platform's own.
     *
     * A value this employee may not choose -- another country's market, a code that is not a market, or a list where one code belongs --
     * is answered as NULL, the platform's own, which is the screen every employee with this permission already has. So a query string
     * cannot reach a market the employee's scope does not grant, and nobody is locked out of a screen they use today.
     *
     * **Who may edit the PLATFORM's wording is deliberately not changed here.** Every employee who may open this screen could already
     * write the words every market falls back to, and narrowing that is a permissions decision for the owner (G1-class), not a
     * consequence of adding a market chooser. What is new -- writing ONE market's wording -- is narrowed from the start.
     */
    public function oneOf(mixed $chosen): ?string
    {
        $asked = strtoupper(trim((string) (is_array($chosen) ? '' : $chosen)));

        return $asked !== '' && in_array($asked, $this->choices(), true) ? $asked : null;
    }
}
