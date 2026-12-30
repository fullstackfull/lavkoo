<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\TheCountryOfThisShop;

/**
 * Every GCC switch with a boolean default ships OFF, and the four that do not are declared here with the reason (M3-14).
 *
 * The whole programme rests on one property: the GCC code is in the tree and dormant. Nothing on any installation changes until a
 * switch is turned on deliberately, which is what lets implementation land on a branch before G0 without touching a Saudi customer.
 * Dozens of individual tests assert "the switch ships off" for the switch they are about -- and that is the problem: a NEW switch
 * arrives with its own tests, and nothing anywhere asks whether it arrived off. One `true` in `config/gcc.php` is how this property
 * would end, in a file of over two thousand lines, under a sixty-line comment.
 *
 * So the config is read as source, every `env('GCC_…', true|false)` is found, and the default has to be `false` unless the switch is
 * named below. Four are:
 *
 *   - `GCC_SALE_GATE_AT_THE_TILL`, whose comment records the sweep the default rests on and, more importantly, why ON changes nothing
 *     today: while storefronts are off `StorefrontSellingGate::maySell()` answers true for every market, so a Saudi till is unchanged
 *     to the line;
 *   - `GCC_PLATFORM_ADMIN_MFA_REQUIRED`, which fails CLOSED. A second factor that shipped off would be a security default inverted,
 *     and its comment says only `false`, `0`, `off` or `no` switch it off so that a typo leaves it on;
 *   - `GCC_TEST_SILENT_COLUMN_READS_ARE_FAILURES`, which is not installation behaviour at all. It is read by
 *     `Tests\Support\RefusesASilentColumnRead` in a test's set-up and by nothing else -- no application code, route, screen or job
 *     can reach it -- and what it decides is whether the SUITE fails a test that read a column no table in its world declares.
 *     Shipping it off would be shipping the gate off, which is the whole of it. The property this guard protects is that nothing on
 *     an installation changes; a switch no installation can read does not touch it, and that is why this one is named rather than
 *     being an exception the rule has to grow a category for.
 *
 *   - `GCC_STOREFRONT_APP_WRITES_DECIMALS`, on by the owner's decision 1 of 2026-12-26 (F-045). It adds one field to an answer, which an older build of the
 *     app ignores, and changes how a price is written, never what it is.
 *
 * Each of those four has to keep a reasoned comment above it. A switch allowed to default on because somebody wrote its name in a test
 * is not a decision; a switch allowed to default on because the reason is written next to it is.
 *
 * The count is a floor as well, because a guard over a file whose switches were deleted passes perfectly.
 *
 * Teeth, each confirmed red before this was committed: `GCC_STOREFRONTS_ENABLED` flipped to a `true` default; the reasoning comment
 * above `at_the_till` cut to one line; the country of `config/home.php` changed away from the one the shop ships as.
 */
class EveryGccSwitchShipsOffUnlessItIsDeclaredOnTest extends TestCase
{
    private const CONFIG = 'config/gcc.php';

    private const RUNBOOK = 'docs/gcc/STOREFRONT_FLAG_RUNBOOK.md';

    /**
     * The only switches whose boolean default may be `true`, each with why. Adding a name here is the decision; the test then insists
     * the reason is in the file too, next to the line, where the next reader is.
     */
    private const MAY_SHIP_ON = [
        'GCC_SALE_GATE_AT_THE_TILL' => 'ON changes nothing while storefronts are off: the selling gate answers true for every market',
        'GCC_PLATFORM_ADMIN_MFA_REQUIRED' => 'a second factor fails closed; a security default that shipped off would be inverted',
        'GCC_DISCOUNT_SHARES' => 'the owner asked for it on 2026-12-26 (F-046), and nothing is taken from a shop without its consent only while it is on; '
            . 'it does nothing until its migration has run',
        'GCC_TEST_SILENT_COLUMN_READS_ARE_FAILURES' => 'read in a test set-up and nowhere else, so it is not installation behaviour; '
            . 'off is the gate off',
        'GCC_STOREFRONT_APP_WRITES_DECIMALS' => 'the owner decided it on 2026-12-26 (F-045): the app writes 13.99 where the website does; an older build ignores the field',
    ];

    /** Boolean-default switches counted on 2026-11-30. A floor: a config whose switches were deleted passes any rule about them. */
    private const SWITCHES = 66;

    /** The least reasoning a switch that ships on must carry immediately above it. */
    private const REASON_LENGTH = 300;

    public function test_every_switch_with_a_boolean_default_ships_off(): void
    {
        $defaults = $this->booleanDefaults();

        $this->assertGreaterThanOrEqual(
            self::SWITCHES,
            count($defaults),
            'Only ' . count($defaults) . ' switches with a boolean default were read out of ' . self::CONFIG . ', against '
            . self::SWITCHES . ' on 2026-11-30. Either the reader stopped matching the form they are written in, or they were '
            . 'deleted; both make every rule below vacuous.',
        );

        $on = [];
        foreach ($defaults as $switch => $default) {
            if ($default === 'true' && !array_key_exists($switch, self::MAY_SHIP_ON)) {
                $on[] = $switch;
            }
        }

        $this->assertSame(
            [],
            $on,
            'These switches ship ON and are not declared: ' . implode(', ', $on) . '. The GCC code is allowed to be in the tree before '
            . 'G0 because it is dormant; a switch that arrives on is behaviour on every installation, and nobody asked for it.',
        );
    }

    public function test_the_switches_that_ship_on_still_carry_the_reason_beside_the_line(): void
    {
        $source = $this->config();
        $defaults = $this->booleanDefaults();

        $unexplained = [];
        foreach (self::MAY_SHIP_ON as $switch => $why) {
            if (!array_key_exists($switch, $defaults)) {
                $unexplained[] = "{$switch}: no longer a boolean switch of " . self::CONFIG . ' (declared because: ' . $why . ')';
                continue;
            }
            if ($defaults[$switch] !== 'true') {
                continue;
            }

            $reason = $this->commentAbove($source, $switch);

            if (mb_strlen($reason) < self::REASON_LENGTH) {
                $unexplained[] = "{$switch}: " . mb_strlen($reason) . ' characters of comment above it, less than '
                    . self::REASON_LENGTH;
            }
        }

        $this->assertSame(
            [],
            $unexplained,
            "A switch defaults on because the reason is written next to it, not because its name is in a test:\n  "
            . implode("\n  ", $unexplained),
        );
    }

    public function test_the_country_a_request_falls_back_to_is_still_the_one_the_shop_ships_as(): void
    {
        $moved = 'The default country is the other half of dormancy: with the storefront switch off every request resolves to the shop\'s own '
            . 'country because this is what it falls back to. A different default would move live traffic without any switch being turned on.';

        $this->assertMatchesRegularExpression('/env\(\s*\'GCC_DEFAULT_COUNTRY\'\s*,\s*\$home\[\'country\'\]\s*\)/u', $this->config(), $moved);
        $this->assertMatchesRegularExpression(
            '/env\(\s*\'STORE_HOME_COUNTRY\'\s*,\s*\'' . TheCountryOfThisShop::SHIPPED . '\'\s*\)/u',
            (string) file_get_contents(dirname(__DIR__, 3) . '/config/home.php'),
            $moved,
        );
    }

    public function test_the_runbook_says_how_the_flag_is_turned_on_and_how_a_country_is_turned_off(): void
    {
        $path = dirname(__DIR__, 3) . '/' . self::RUNBOOK;
        $this->assertFileExists($path, 'The runbook for the switch that this whole dormancy rests on.');

        $runbook = (string) file_get_contents($path);

        foreach (['What the flag is', 'Before turning it on', 'Switching a country off', 'What to watch'] as $section) {
            $this->assertMatchesRegularExpression(
                '/^##[ \t]*' . preg_quote($section, '/') . '/mu',
                $runbook,
                'The runbook must still carry its "' . $section . '" section. Turning a market on is the one irreversible-feeling '
                . 'step in this programme and the runbook is the only thing that says how.',
            );
        }

        $this->assertNotEmpty(
            array_unique($this->matchesIn('/\bGCC_[A-Z0-9_]+/u', $runbook)),
            'The runbook has to name the switches it is about by their environment names, the way an operator sets them.',
        );
    }

    /**
     * Every `env('GCC_…', true|false)` of the config, by switch name.
     *
     * Only a literal boolean counts: a default of `10`, `'SA'` or a class constant is a setting rather than a switch, and a rule
     * about shipping off has nothing to say about it.
     *
     * @return array<string, string>
     */
    private function booleanDefaults(): array
    {
        preg_match_all(
            '/env\(\s*\'(GCC_[A-Z0-9_]+)\'\s*,\s*(true|false)\s*\)/u',
            $this->config(),
            $found,
            PREG_SET_ORDER,
        );

        $defaults = [];
        foreach ($found as $switch) {
            $defaults[$switch[1]] = $switch[2];
        }

        return $defaults;
    }

    /**
     * The run of `//` comment lines above the line that reads the switch, skipping the array keys that open a group.
     *
     * `GCC_PLATFORM_ADMIN_MFA_REQUIRED` is why the skip is there: its reasoning sits above `'mfa' => [`, one line further up than the
     * `'required' =>` that reads the switch, which is where a reader looking at that group would put it. A reader that stopped at the
     * first non-comment line called the best-documented switch in the file undocumented.
     */
    private function commentAbove(string $source, string $switch): string
    {
        $lines = explode("\n", $source);
        $at = null;

        foreach ($lines as $number => $line) {
            if (str_contains($line, "'" . $switch . "'")) {
                $at = $number;
                break;
            }
        }

        if ($at === null) {
            return '';
        }

        $comment = [];
        for ($number = $at - 1; $number >= 0; $number--) {
            if (preg_match('/^\s*\/\//', $lines[$number]) === 1) {
                $comment[] = trim(ltrim(trim($lines[$number]), '/'));
                continue;
            }
            if ($comment === [] && preg_match('/^\s*\'[a-z0-9_]+\'\s*=>\s*\[\s*$/u', $lines[$number]) === 1) {
                continue;
            }
            break;
        }

        return trim(implode(' ', array_reverse($comment)));
    }

    /** @return list<string> */
    private function matchesIn(string $pattern, string $subject): array
    {
        preg_match_all($pattern, $subject, $found);

        return $found[0];
    }

    private function config(): string
    {
        $path = dirname(__DIR__, 3) . '/' . self::CONFIG;
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
