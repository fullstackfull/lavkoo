<?php

namespace App\Services\Storefront;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Throwable;

/**
 * Whether this shop sells in more than one country, as a person with the authority decided it in the panel.
 *
 * A shop of one country is what every installation starts as: nobody is asked for a country, no address carries one, and every switch below is off. Selling in a
 * second country used to need several environment values and a deploy. This puts the decision in the panel, recorded with who made it, when and why, in the same
 * transaction as its audit line ({@see StorefrontDecisionRecord}). Which switches it turns on is a list in the configuration (`gcc.multi_country.turns_on`).
 *
 * **It only ever turns a switch on, and only one the server left off.** A value the environment sets to true is true whatever is recorded here, and what this turned
 * on it remembers (`gcc.multi_country.turned_on`), so that a configuration cached while the mode was on, or a worker that ran through the change, goes back to
 * what the server says once the mode is off.
 *
 * **It opens no country.** Every country but the shop's own stays closed until its papers are complete and a person opens it, as before.
 *
 * Two refusals: it is not turned on while the shop's own country would stop selling by it, because then a shop that sold this morning refuses its orders; and it is
 * not turned off while another country holds products or orders, or still offers a way of sending, of paying or a coupon ({@see LegacyModeSafety}), because
 * with the switches off those rows are read as the shop's own.
 */
#[Singleton]
final class MultiCountryMode
{
    public const SETTING = 'multi_country_mode';

    private const MASTER_SWITCH = 'gcc.storefronts.enabled';

    private const TURNED_ON = 'gcc.multi_country.turned_on';

    private const SCHEMA_ANSWER_KEY = '_schema_has_business_settings';

    private const SCHEMA_ANSWER_SECONDS = 21600;

    public function __construct(
        private readonly StorefrontDecisionRecord $decisions,
        private readonly LegacyModeSafety $safety,
    ) {
    }

    /** Puts the recorded decision in force for this process: called from the application's boot, before anything asks which countries there are, and before each job. */
    public function applyToConfig(): void
    {
        $this->putInForce(isOn: $this->isRecordedOn());
    }

    public function isOn(): bool
    {
        return (bool) config(self::MASTER_SWITCH);
    }

    /**
     * What an app is told as it starts: it offers its customer a country, and its seller a market, only where there are several. Said while there is one as well, so
     * that an app can tell a shop of one country from a server that does not know the question.
     *
     * @return array{sells_in_several_countries: bool}
     */
    public function toldToTheApps(): array
    {
        return ['sells_in_several_countries' => $this->isOn()];
    }

    /** Whether the server's own configuration sells in several countries, in which case the panel cannot take it back. */
    public function isSetByTheServer(): bool
    {
        return $this->isOn() && !in_array(self::MASTER_SWITCH, (array) config(self::TURNED_ON), true);
    }

    /** @return array{by: string, at: string, reason: string}|null who turned it on or off last, for the screen */
    public function lastDecision(): ?array
    {
        $record = $this->record();

        return $record === null ? null : ['by' => (string) ($record['changed_by'] ?? ''), 'at' => (string) ($record['changed_at'] ?? ''), 'reason' => (string) ($record['reason'] ?? '')];
    }

    /** @throws InvalidArgumentException with the reason, when it cannot be turned on */
    public function turnOn(string $by, string $reason): void
    {
        $this->refuse($this->isOn() ? translate('selling_in_several_countries_is_already_on') : null);
        $this->refuse($this->refusalOfTheWords(by: $by, reason: $reason));

        $this->putInForce(isOn: true);

        try {
            $this->refuse($this->refusalToTurnOn());
            $this->write(isOn: true, by: $by, reason: $reason);
        } catch (Throwable $refused) {
            $this->putInForce(isOn: false);

            throw $refused;
        }

        $this->forgetWhatWasCached();
    }

    /** @throws InvalidArgumentException with the reason, when it cannot be turned off */
    public function turnOff(string $by, string $reason): void
    {
        $this->refuse(match (true) {
            !$this->isOn() => translate('selling_in_several_countries_is_already_off'),
            $this->isSetByTheServer() => translate('selling_in_several_countries_is_set_on_the_server_and_can_only_be_turned_off_there'),
            default => $this->refusalOfTheWords(by: $by, reason: $reason) ?? $this->refusalToTurnOff(),
        });

        $this->write(isOn: false, by: $by, reason: $reason);
        $this->putInForce(isOn: false);
        $this->forgetWhatWasCached();
    }

    /** What was cached for another country outlives a change of its products made while the mode was off, and would be served again once it is on. */
    private function forgetWhatWasCached(): void
    {
        rescue(static fn (): bool => Cache::flush());
    }

    private function refusalToTurnOn(): ?string
    {
        $storefronts = StorefrontResolver::fromConfig();
        $home = $storefronts->defaultCountry();
        $lifecycle = app(StorefrontLifecycle::class);
        $missing = app(StorefrontPreflight::class)->unmet(country: $home, currencyCode: $storefronts->currencyOf($home));

        return match (true) {
            $missing !== [] => translate('the_shops_own_country_would_stop_selling_because_it_still_needs') . ': ' . implode(', ', array_map(StorefrontPreflight::label(...), $missing)),
            !$lifecycle->isOpenForSale($home) => translate('the_shops_own_country_is_paused_so_open_it_first'),
            default => null,
        };
    }

    private function refusalToTurnOff(): ?string
    {
        if ($this->safety->tablesThatCouldNotBeRead() !== []) {
            return translate('whether_another_country_holds_products_or_orders_cannot_be_read_right_now_so_nothing_was_changed');
        }

        $countries = array_keys($this->safety->rowsOfOtherMarkets());
        $offers = $countries === [] ? $this->offersOfOtherCountries() : [];

        return match (true) {
            $countries !== [] => translate('these_countries_hold_products_or_orders_so_pause_them_instead_of_turning_this_off') . ': ' . implode(', ', $countries),
            $offers !== [] => translate('this_is_still_offered_for_another_country_so_turn_it_off_first') . ': ' . sideBySide($offers),
            default => null,
        };
    }

    /** @return list<string> what other countries still offer their customers and shops, in words: a courier of 1.500 dinars would cost 1.50 of the shop's own money, with the switch off */
    private function offersOfOtherCountries(): array
    {
        $rows = app(StorefrontMarketRows::class);
        $storefronts = StorefrontResolver::fromConfig();
        $others = array_diff($storefronts->configuredCountries(), [$storefronts->defaultCountry()]);
        $offers = [];

        foreach ([
            ['shipping_methods', 'status', translate('shipping_methods')],
            ['offline_payment_methods', 'status', translate('offline_payment_methods')],
            ['withdrawal_methods', 'is_active', translate('withdrawal_methods')],
            ['coupons', 'status', translate('coupons')],
            ['add_fund_bonus_categories', 'is_active', translate('wallet_bonus')],
            ['redirects', 'is_active', translate('Redirects')],
        ] as [$table, $isOffered, $name]) {
            $countries = array_filter($others, static fn (string $country): bool => $rows->marketOwnsRows(table: $table, country: $country, activeColumn: $isOffered));
            $offers[] = $countries === [] ? '' : "$name (" . implode(', ', $countries) . ')';
        }

        return array_values(array_filter($offers));
    }

    private function refusalOfTheWords(string $by, string $reason): ?string
    {
        $longest = max(mb_strlen(trim($by)), mb_strlen(trim($reason)));

        return match (true) {
            trim($by) === '' || trim($reason) === '' => translate('write_why_this_is_changed'),
            StorefrontDecisionRecord::namesATool($by) => translate('only_a_person_may_change_this'),
            $longest > StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH => translate('the_reason_is_too_long'),
            default => null,
        };
    }

    private function write(bool $isOn, string $by, string $reason): void
    {
        $this->decisions->write(
            setting: self::SETTING,
            record: ['on' => $isOn, 'reason' => trim($reason), 'changed_by' => trim($by), 'changed_at' => now()->toIso8601String()],
            action: $isOn ? 'storefront.multi_country.turned_on' : 'storefront.multi_country.turned_off',
            country: HomeCountry::code(),
        );
    }

    private function putInForce(bool $isOn): void
    {
        foreach ((array) config(self::TURNED_ON) as $switch) {
            config([$switch => false]);
        }

        $turnedOn = $isOn ? array_values(array_filter((array) config('gcc.multi_country.turns_on'), static fn (string $switch): bool => !config($switch))) : [];
        config([...array_fill_keys($turnedOn, true), self::TURNED_ON => $turnedOn]);
    }

    private function isRecordedOn(): bool
    {
        return ($this->record()['on'] ?? false) === true;
    }

    /** @return array<string, mixed>|null null as well when the record cannot be read: a shop of one country is what an unreadable answer leaves */
    private function record(): ?array
    {
        try {
            $record = $this->settingsTableExists() ? $this->decisions->of(setting: self::SETTING) : null;

            return is_array($record) ? $record : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Only a yes is remembered: a no is given while the shop is being installed, and would outlive the installation. */
    private function settingsTableExists(): bool
    {
        if (Cache::get(self::SCHEMA_ANSWER_KEY)) {
            return true;
        }

        $exists = Schema::hasTable('business_settings');
        if ($exists) {
            Cache::put(self::SCHEMA_ANSWER_KEY, true, self::SCHEMA_ANSWER_SECONDS);
        }

        return $exists;
    }

    private function refuse(?string $refusal): void
    {
        if ($refusal !== null) {
            throw new InvalidArgumentException($refusal);
        }
    }
}
