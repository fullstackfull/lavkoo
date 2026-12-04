<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Each stage of a customer's journey -- cart, checkout, payment, order, refund, stop -- is exercised for every configured country, and
 * this says which test does it (M2-15).
 *
 * The matrix was asked for as one thing and was built as six. Nothing was wrong with that: the stages need different worlds, and the
 * refund can only be measured against the order a callback actually built, so the classes grew where the behaviour is. What was missing is
 * the join. The card recording this requirement said the journey existed "for the cart, the checkout, the order and the stop" and that
 * payment and refund were not part of it -- which had stopped being true when a replay and a refund of each of the six markets were added
 * -- and nothing in the repository could have corrected it. A reader had to find six classes and trust that between them they covered
 * six countries.
 *
 * So the matrix is declared here, stage by stage, as the class and the data provider that supply its cases, and the declaration is checked
 * against the configuration both ways:
 *
 *  - every configured country appears in every stage's cases, so a seventh country added to `config/gcc.php` makes this fail and name the
 *    stages that do not yet reach it -- which is the property the first criterion of M2-15 asks for and which these providers do not have
 *    on their own, since each writes its countries out as a list;
 *  - every declared provider is really used by a test method of its class, because a provider nothing drives proves nothing.
 *
 * What this does NOT claim, and what keeps M2-15's criterion open: a strict-mode run of these groups. `tests/Feature/Storefront` and
 * `tests/Feature/Payments` are declared in {@see CiStrictModeCoverageIsDeclaredTest}, and the journey has not been measured with
 * `ONLY_FULL_GROUP_BY` on. This guard reads declarations and runs no journey.
 */
class SixCountryJourneyMatrixTest extends TestCase
{
    /**
     * The stage of the journey => the class that drives it for every country, and the provider that makes its cases.
     *
     * The payment, the order and the refund are one class on purpose: the replay decides which order exists and the refund is worked out
     * from that order's own recorded market, currency and amount, so split apart the join -- where a market can be lost -- would be
     * covered by nothing.
     *
     * @var array<string, array{class: class-string, provider: string, what: string}>
     */
    private const JOURNEY = [
        'cart' => [
            'class' => \Tests\Feature\Storefront\StorefrontSixCountryIsolationTest::class,
            'provider' => 'everyOrderedPair',
            'what' => "a storefront's cart never takes another's product, and one customer's two carts do not show each other",
        ],
        'checkout' => [
            'class' => \Tests\Feature\Storefront\StorefrontCheckoutSnapshotTest::class,
            'provider' => 'theSixStorefronts',
            'what' => 'each storefront sells one order in its own currency, at the stored amounts of its own catalogue',
        ],
        'payment' => [
            'class' => \Tests\Feature\Payments\ARefundAndAReplayFinishInTheirOwnCountryTest::class,
            'provider' => 'theSixMarkets',
            'what' => "a replayed gateway callback of each market builds one order and it stays in that market",
        ],
        'order' => [
            'class' => \Tests\Feature\Payments\ARefundAndAReplayFinishInTheirOwnCountryTest::class,
            'provider' => 'theSixMarkets',
            'what' => "the order a market's callback built holds only that market's product",
        ],
        'refund' => [
            'class' => \Tests\Feature\Payments\ARefundAndAReplayFinishInTheirOwnCountryTest::class,
            'provider' => 'theSixMarkets',
            'what' => "a refund of each market's payment is given back in that market's money, to its own number of decimals",
        ],
        'stop' => [
            'class' => \Tests\Feature\Storefront\StorefrontStopJourneyTest::class,
            'provider' => 'everyStop',
            'what' => 'an earlier order is still served while its storefront is stopped, no new sale is taken, and it sells again when resumed',
        ],
    ];

    /** @return array<string, array{string}> */
    public static function theStages(): array
    {
        return array_combine(
            array_keys(self::JOURNEY),
            array_map(static fn (string $stage): array => [$stage], array_keys(self::JOURNEY)),
        );
    }

    public function test_the_configuration_still_names_the_six_countries_the_requirement_is_about(): void
    {
        $this->assertSame(
            ['SA', 'AE', 'KW', 'QA', 'BH', 'OM'],
            $this->configuredCountries(),
            'the configured countries are what every stage below is measured against; if they changed, the requirement changed',
        );
    }

    #[DataProvider('theStages')]
    public function test_the_stage_has_a_case_for_every_configured_country(string $stage): void
    {
        $covered = $this->countriesIn(cases: $this->casesOf(stage: $stage));

        $missing = array_values(array_diff($this->configuredCountries(), $covered));

        $this->assertSame(
            [],
            $missing,
            sprintf(
                'the %s stage (%s::%s) has no case for %s. It writes its countries out as a list, so a country added to config/gcc.php does not reach it by itself.',
                $stage,
                self::JOURNEY[$stage]['class'],
                self::JOURNEY[$stage]['provider'],
                implode(', ', $missing),
            ),
        );
    }

    #[DataProvider('theStages')]
    public function test_a_test_of_the_stage_really_runs_those_cases(string $stage): void
    {
        $provider = self::JOURNEY[$stage]['provider'];
        $driven = [];

        foreach ((new ReflectionClass(self::JOURNEY[$stage]['class']))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (!str_starts_with($method->getName(), 'test')) {
                continue;
            }

            foreach ($method->getAttributes(DataProvider::class) as $attribute) {
                if ($attribute->getArguments()[0] === $provider) {
                    $driven[] = $method->getName();
                }
            }
        }

        $this->assertNotEmpty(
            $driven,
            sprintf('no test of %s is driven by %s, so the cases of the %s stage are never run', self::JOURNEY[$stage]['class'], $provider, $stage),
        );
    }

    public function test_every_stage_of_the_journey_the_requirement_names_is_declared(): void
    {
        $this->assertSame(
            ['cart', 'checkout', 'payment', 'order', 'refund', 'stop'],
            array_keys(self::JOURNEY),
            'the six stages of M2-15 are the matrix; one dropped from this list is one nobody is looking for',
        );

        foreach (self::JOURNEY as $stage => $declaration) {
            $this->assertGreaterThan(40, strlen($declaration['what']), $stage . ' needs to say what is actually asserted, not a label');
        }
    }

    /** @return list<string> */
    private function configuredCountries(): array
    {
        return array_keys((array) config('gcc.storefronts.countries'));
    }

    /** @return array<string, array<int, mixed>> */
    private function casesOf(string $stage): array
    {
        $cases = call_user_func([self::JOURNEY[$stage]['class'], self::JOURNEY[$stage]['provider']]);

        $this->assertIsArray($cases, $stage . "'s provider answered no cases");
        $this->assertNotEmpty($cases, $stage . "'s provider answered an empty list, so the stage runs nothing");

        return $cases;
    }

    /**
     * The countries a provider's cases name: the two-letter configured codes among their arguments and in their case names, so a provider
     * that keys its cases by country ('Saudi Arabia' => ['SA', ...]) and one that names a pair in the key both read.
     *
     * @param  array<string, array<int, mixed>>  $cases
     * @return list<string>
     */
    private function countriesIn(array $cases): array
    {
        $configured = $this->configuredCountries();
        $found = [];

        foreach ($cases as $name => $arguments) {
            foreach ([...array_values($arguments), (string) $name] as $value) {
                if (!is_string($value)) {
                    continue;
                }

                foreach ($configured as $country) {
                    if ($value === $country || preg_match('/\b' . $country . '\b/', $value) === 1) {
                        $found[] = $country;
                    }
                }
            }
        }

        return array_values(array_unique($found));
    }
}
