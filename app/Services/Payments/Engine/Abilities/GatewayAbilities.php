<?php

namespace App\Services\Payments\Engine\Abilities;

use App\Enums\Payments\PaymentChannel;
use App\Models\PaymentGatewayAbility;
use App\Services\Approvals\AnotherPerson;
use App\Services\Payments\Engine\Contracts\KnowsAbilities;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\GatewayAbility;
use App\Services\Payments\Engine\EngineTables;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * What each gateway can do in each country: what the code ships with its source, and over it the newest version a person wrote. A country of a known
 * interface and a known region is added here from the panel without new code; what is true is only ever added to, so an attempt can name the version that
 * was in force when it began.
 *
 * Asked anew every time, because another process may have written the next version.
 */
final class GatewayAbilities
{
    /** @param iterable<KnowsAbilities> $shipped */
    public function __construct(private readonly iterable $shipped, private readonly PaymentConnectors $connectors, private readonly EngineTables $tables)
    {
    }

    /**
     * The version in force of every country and region, also the withdrawn and the merely announced ones.
     *
     * @param list<string> $gateways empty for all
     * @return list<GatewayAbility>
     */
    public function inForce(array $gateways = []): array
    {
        $found = [];
        foreach ([...$this->asShipped(), ...$this->written(gateways: $gateways)] as $ability) {
            if ($gateways === [] || in_array($ability->gateway, $gateways, true)) {
                $found[implode('|', [$ability->gateway, $ability->country, $ability->region])] = $ability;
            }
        }
        ksort($found);

        return array_values($found);
    }

    /** @return list<GatewayAbility> the newest first */
    public function versions(string $gateway, string $country, ?string $region): array
    {
        return array_reverse(array_values(array_filter(
            [...$this->asShipped(), ...$this->written(gateways: [$gateway])],
            static fn (GatewayAbility $one): bool => $one->isOf(gateway: $gateway, country: $country, region: $region),
        )));
    }

    /**
     * What would be written, as it would be written: for a page that asks a second person before anything counts.
     *
     * @throws DomainException with the first thing that is not right
     */
    public function checked(GatewayAbility $ability): GatewayAbility
    {
        $ability = $this->clean(ability: $ability);
        $problem = $this->whyNot(ability: $ability);

        return $problem === null ? $ability : throw new DomainException($problem);
    }

    /**
     * Writes the next version of a country and region, whatever version the given one says it is. A proof opens a country to payments, so it is written when
     * two people read it. What is taken back or only announced opens nothing, and one person is enough.
     *
     * @param int|null $approvedBy the other person, who read the proof as well
     * @throws DomainException with the first thing that is not right
     */
    public function write(GatewayAbility $ability, ?int $by, ?int $approvedBy = null): GatewayAbility
    {
        if (!$this->tables->hasColumn('payment_gateway_abilities', 'approved_by')) {
            throw new DomainException('the_tables_of_payments_are_not_installed_yet');
        }
        $ability = $this->checked(ability: $ability);
        if ($ability->isProved() && !AnotherPerson::mayApprove(writtenBy: $by, approvedBy: $approvedBy)) {
            throw new DomainException(AnotherPerson::REFUSED);
        }
        $newest = $this->versions(gateway: $ability->gateway, country: $ability->country, region: $ability->region)[0]->version ?? 0;
        try {
            return PaymentGatewayAbility::query()->create([
                'gateway' => $ability->gateway, 'country_code' => $ability->country, 'region' => (string) $ability->region, 'version' => $newest + 1,
                'order_countries' => $ability->orderCountries, 'currencies' => $ability->currencies, 'channels' => $ability->channels,
                'products' => $ability->products, 'protocol' => $ability->protocol, 'source' => $ability->source, 'proved_on' => $ability->provedOn,
                'is_withdrawn' => $ability->isWithdrawn, 'written_by' => $by, 'approved_by' => $approvedBy,
            ])->toAbility();
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('somebody_changed_this_country_just_now_so_look_at_it_again');
        }
    }

    /** What is known of a provider beside what its connector can speak: both, or a new connector is needed first. */
    public function isSpoken(GatewayAbility $ability): bool
    {
        $gateway = $this->connectors->describe($ability->gateway);

        return $gateway !== null
            && ($gateway->protocols === [] || in_array($ability->protocol, $gateway->protocols, true))
            && ($gateway->regions === [] ? $ability->region === null : isset($gateway->regions[$ability->region]));
    }

    private function whyNot(GatewayAbility $ability): ?string
    {
        $isACountry = static fn (string $code): bool => preg_match('/^[A-Z]{2}$/', $code) === 1;
        $has = $this->connectors->describe($ability->gateway);

        return match (true) {
            $has === null || $has->key !== $ability->gateway => 'no_payment_can_be_started_with_this_gateway',
            !$isACountry($ability->country) || $ability->orderCountries === [] || array_filter($ability->orderCountries, $isACountry) !== $ability->orderCountries
                => 'name_the_countries_by_their_two_letters',
            // A name and never an address: where a region is, only the connector says.
            $ability->region !== null && preg_match('/^[a-z0-9_-]{1,32}$/', $ability->region) !== 1 => 'a_region_is_a_short_name_and_not_an_address',
            $ability->currencies === [] || !$this->areCurrencies(currencies: $ability->currencies) => 'name_the_currencies_and_their_limits_rightly',
            $ability->channels === [] || array_filter($ability->channels, static fn (string $channel): bool => PaymentChannel::tryFrom($channel) === null) !== []
                => 'choose_where_it_is_offered',
            $ability->protocol === '' || mb_strlen($ability->protocol) > 32 => 'say_which_version_of_its_interface_this_is_true_of',
            $ability->source === '' || mb_strlen($ability->source) > 500 => 'say_where_the_provider_says_so',
            $ability->provedOn !== null && !self::isADayThatCame(day: $ability->provedOn) => 'the_day_it_was_proved_is_not_right',
            default => null,
        };
    }

    private function clean(GatewayAbility $ability): GatewayAbility
    {
        $codes = static fn (array $list, callable $as): array => array_values(array_unique(array_filter(array_map(static fn (mixed $one): string => $as(trim((string) $one)), $list))));
        $currencies = [];
        foreach ($ability->currencies as $code => $limits) {
            $currencies[strtoupper(trim((string) $code))] = array_filter(array_map(strval(...), array_intersect_key((array) $limits, ['least' => 0, 'greatest' => 0])), strlen(...));
        }

        return new GatewayAbility(
            gateway: $this->connectors->describe($ability->gateway)?->key ?? $ability->gateway,
            country: strtoupper(trim($ability->country)),
            region: trim((string) $ability->region) ?: null,
            orderCountries: $codes($ability->orderCountries, strtoupper(...)),
            currencies: $currencies,
            channels: $codes($ability->channels, strtolower(...)),
            protocol: trim($ability->protocol),
            source: trim($ability->source),
            provedOn: trim((string) $ability->provedOn) ?: null,
            products: $codes($ability->products, strval(...)),
            isWithdrawn: $ability->isWithdrawn,
        );
    }

    /** @param array<string, array{least?: string, greatest?: string}> $currencies */
    private function areCurrencies(array $currencies): bool
    {
        foreach ($currencies as $code => $limits) {
            try {
                $least = BigDecimal::of($limits['least'] ?? 0);
                $greatest = BigDecimal::of($limits['greatest'] ?? $least);
            } catch (MathException) {
                return false;
            }
            if (preg_match('/^[A-Z]{3}$/', (string) $code) !== 1 || $least->isNegative() || $greatest->isLessThan($least)) {
                return false;
            }
        }

        return true;
    }

    private static function isADayThatCame(string $day): bool
    {
        return Carbon::canBeCreatedFromFormat($day, 'Y-m-d') && $day <= now()->toDateString();
    }

    /** @return list<GatewayAbility> */
    private function asShipped(): array
    {
        $found = [];
        foreach ($this->shipped as $source) {
            $found = [...$found, ...$source->abilities()];
        }

        return $found;
    }

    /** @param list<string> $gateways @return list<GatewayAbility> the oldest first */
    private function written(array $gateways): array
    {
        return $this->tables->has('payment_gateway_abilities')
            ? PaymentGatewayAbility::query()->when($gateways !== [], static fn ($rows) => $rows->whereIn('gateway', $gateways))->orderBy('version')->orderBy('id')->get()
                ->map(static fn (PaymentGatewayAbility $row): GatewayAbility => $row->toAbility())->all()
            : [];
    }
}
