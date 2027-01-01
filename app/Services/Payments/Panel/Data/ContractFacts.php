<?php

namespace App\Services\Payments\Panel\Data;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Data\ContractTerms;

/** What the contract behind a merchant account says, as a page shows it and as its form hands it in. No key of the account is among it. */
final readonly class ContractFacts
{
    private const END_OF_DAY = ' 23:59:59';

    /** @param array<string, array{minimum: ?string, maximum: ?string, confirmed_by: string, confirmed_on: string, reference: ?string}> $currencies the money it takes, by code */
    public function __construct(
        public ?string $contractCountry = null,
        public ?string $merchantCountry = null,
        public ?string $reference = null,
        public ?string $branch = null,
        public ?string $startsOn = null,
        public ?string $endsOn = null,
        public array $currencies = [],
        public ContractTerms $terms = new ContractTerms(),
    ) {
    }

    public static function of(PaymentGatewayAccount $account): self
    {
        return new self(
            contractCountry: $account->contract_country,
            merchantCountry: $account->merchant_country,
            reference: $account->contract_reference,
            branch: $account->branch_code,
            startsOn: $account->contract_starts_at?->toDateString(),
            endsOn: $account->contract_ends_at?->toDateString(),
            currencies: $account->agreed_currencies ?? [],
            terms: $account->contract(),
        );
    }

    /** @param array<string, mixed> $form a currency without a mark is not in the contract; who confirmed the money is said once for all of it */
    public static function fromForm(array $form): self
    {
        $confirmed = ['confirmed_by' => (string) ($form['confirmed_by'] ?? ''), 'confirmed_on' => (string) ($form['confirmed_on'] ?? ''), 'reference' => $form['reference'] ?? null];
        $currencies = array_map(
            static fn (array $row): array => ['minimum' => $row['minimum'] ?? null, 'maximum' => $row['maximum'] ?? null] + $confirmed,
            array_filter($form['currencies'] ?? [], static fn (array $row): bool => (bool) ($row['on'] ?? false)),
        );

        return new self(
            contractCountry: $form['contract_country'] ?? null,
            merchantCountry: $form['merchant_country'] ?? null,
            reference: $form['reference'] ?? null,
            branch: $form['branch'] ?? null,
            startsOn: $form['starts_on'] ?? null,
            endsOn: $form['ends_on'] ?? null,
            currencies: $currencies,
            terms: ContractTerms::of(array_map(
                static fn (mixed $list): array => is_string($list) ? preg_split('/[\s,،]+/u', $list, flags: PREG_SPLIT_NO_EMPTY) : array_merge(
                    ...array_map(static fn (?string $one): array => preg_split('/[\s,،]+/u', (string) $one, flags: PREG_SPLIT_NO_EMPTY), array_values((array) $list)),
                ),
                $form['terms'] ?? [],
            )),
        );
    }

    /** @return array<string, mixed> as the engine stores them */
    public function toFacts(): array
    {
        return [
            'contract_country' => $this->contractCountry,
            'merchant_country' => $this->merchantCountry,
            'contract_reference' => $this->reference,
            'branch_code' => $this->branch,
            'contract_starts_at' => $this->startsOn,
            'contract_ends_at' => $this->endsOn === null ? null : $this->endsOn . self::END_OF_DAY,
            'agreed_currencies' => $this->currencies,
            'contract_terms' => $this->terms->toArray(),
        ];
    }

    public function isWritten(): bool
    {
        return array_filter($this->toFacts()) !== [];
    }

    /** The one who confirmed the money of the contract last, and the day. @return array{by: ?string, on: ?string} */
    public function confirmed(): array
    {
        $newest = collect($this->currencies)->sortByDesc('confirmed_on')->first();

        return ['by' => $newest['confirmed_by'] ?? null, 'on' => $newest['confirmed_on'] ?? null];
    }
}
