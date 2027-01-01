<?php

namespace App\Services\Payments\Engine\Accounts;

use App\Enums\Payments\PaymentChannel;
use App\Services\Payments\Engine\Data\ContractTerms;
use App\Services\Payments\Engine\EngineTables;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use DomainException;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Carbon;

/** What a person types of a contract with a gateway, as it is stored with the account, or the first thing that is not right about it. */
#[Singleton]
final class WritesAContract
{
    private const COUNTRIES = ['contract_country', 'merchant_country'];

    private const DAYS = ['contract_starts_at', 'contract_ends_at'];

    private const TEXTS = ['contract_reference' => 191, 'branch_code' => 100];

    public function __construct(private readonly EngineTables $tables)
    {
    }

    /**
     * @param array<string, mixed> $given columns of the account, those that change
     * @return array<string, mixed>
     * @throws DomainException
     */
    public function written(array $given): array
    {
        if ($given === []) {
            return [];
        }
        if (!$this->tables->hasColumn('payment_gateway_accounts', 'contract_terms')) {
            throw new DomainException('the_tables_of_payments_are_not_installed_yet');
        }
        foreach ($given as $column => $value) {
            $given[$column] = match (true) {
                blank($value) => null,
                in_array($column, self::COUNTRIES, true) => $this->country(code: $value),
                in_array($column, self::DAYS, true) => Carbon::parse($value),
                isset(self::TEXTS[$column]) => mb_substr(trim((string) $value), 0, self::TEXTS[$column]),
                $column === 'contract_terms' => $this->terms(given: $value) ?: null,
                default => $this->money(given: $value),
            };
        }

        $this->refuseToGuessBetweenCurrencies(written: $given);

        return $given;
    }

    /** An answer without a currency can be taken for one currency only where the contract takes no other. @param array<string, mixed> $written */
    private function refuseToGuessBetweenCurrencies(array $written): void
    {
        $silent = $written['contract_terms']['silent_currencies'] ?? [];
        if ($silent !== [] && $silent !== array_keys($written['agreed_currencies'] ?? [])) {
            throw new DomainException('the_currency_is_taken_as_told_only_where_the_contract_has_this_one_alone');
        }
    }

    /** @param ContractTerms|array<string, mixed> $given @return array<string, list<string>> */
    private function terms(ContractTerms|array $given): array
    {
        $terms = $given instanceof ContractTerms ? $given : ContractTerms::of($given);
        array_map($this->country(...), $terms->orderCountries);
        array_map($this->currency(...), [...$terms->displayCurrencies, ...$terms->silentCurrencies]);
        if (array_filter($terms->channels, static fn (string $channel): bool => PaymentChannel::tryFrom($channel) === null) !== []) {
            throw new DomainException('choose_where_it_is_offered');
        }

        return $terms->toArray();
    }

    /**
     * The money it takes and the limits in each, in the shape {@see \App\Services\Payments\GatewayAgreements} reads for the accounts of one country.
     *
     * @param array<string, array<string, mixed>> $given
     * @return array<string, array{minimum: ?string, maximum: ?string, confirmed_by: string, confirmed_on: string, reference: ?string}>
     */
    private function money(array $given): array
    {
        $agreed = [];
        foreach ($given as $code => $facts) {
            $minimum = $this->amount($facts['minimum'] ?? null);
            $maximum = $this->amount($facts['maximum'] ?? null);
            if ($minimum !== null && $maximum !== null && BigDecimal::of($maximum)->isLessThan($minimum)) {
                throw new DomainException('the_amounts_from_and_to_are_not_right');
            }
            $on = (string) ($facts['confirmed_on'] ?? '');
            if (blank($facts['confirmed_by'] ?? null) || !Carbon::canBeCreatedFromFormat($on, 'Y-m-d') || $on > now()->toDateString()) {
                throw new DomainException('say_who_confirmed_this_currency_and_on_which_day');
            }
            $agreed[$this->currency($code)] = [
                'minimum' => $minimum, 'maximum' => $maximum, 'confirmed_by' => trim((string) $facts['confirmed_by']), 'confirmed_on' => $on,
                'reference' => trim((string) ($facts['reference'] ?? '')) ?: null,
            ];
        }
        ksort($agreed);

        return $agreed;
    }

    private function amount(mixed $written): ?string
    {
        if (blank($written)) {
            return null;
        }
        try {
            $amount = BigDecimal::of((string) $written);
        } catch (MathException) {
            throw new DomainException('the_amounts_from_and_to_are_not_right');
        }

        return $amount->isNegative() ? throw new DomainException('the_amounts_from_and_to_are_not_right') : (string) $amount;
    }

    private function country(mixed $code): string
    {
        $code = strtoupper(trim((string) $code));

        return preg_match('/^[A-Z]{2}$/', $code) === 1 ? $code : throw new DomainException('name_the_countries_by_their_two_letters');
    }

    private function currency(mixed $code): string
    {
        $code = strtoupper(trim((string) $code));

        return preg_match('/^[A-Z]{3}$/', $code) === 1 ? $code : throw new DomainException('name_the_currencies_and_their_limits_rightly');
    }
}
