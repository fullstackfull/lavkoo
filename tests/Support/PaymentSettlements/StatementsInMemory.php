<?php

namespace Tests\Support\PaymentSettlements;

use App\Services\Payments\Settlements\Contracts\ProviderStatements;
use App\Services\Payments\Settlements\Data\ProviderLine;
use App\Services\Payments\Settlements\Data\ProviderTransfer;
use App\Services\Payments\Settlements\Enums\LineKind;

/** The general import as this part sees it, held in memory: statements with their lines, the transfers announced for them, and what the bank shows. */
final class StatementsInMemory implements ProviderStatements
{
    /** @var array<int, array<string, array{lines: list<ProviderLine>, transfers: array<string, ProviderTransfer>}>> */
    private array $kept = [];

    /** @param list<array{0: LineKind, 1: string, 2?: string|null, 3?: array<string, mixed>}> $lines kind, amount, what the provider calls the payment, more */
    public function state(int $source, string $statement, array $lines, string $currency = 'AED', string $on = '2026-12-05'): void
    {
        $this->kept[$source][$statement] = ['transfers' => $this->kept[$source][$statement]['transfers'] ?? [], 'lines' => array_map(
            static fn (array $line, int $number): ProviderLine => new ProviderLine(...($line[3] ?? []) + [
                'key' => $statement . '-' . $number, 'statement' => $statement, 'kind' => $line[0], 'currency' => $currency, 'amount' => $line[1], 'happenedOn' => $on, 'providerReference' => $line[2] ?? null,
            ]),
            $lines,
            array_keys($lines),
        )];
    }

    public function transfer(int $source, string $statement, string $amount, ?string $arrived = null, string $key = 'T1', string $currency = 'AED', string $on = '2026-12-06', ?string $part = null): void
    {
        $this->kept[$source][$statement]['transfers'][$key] = new ProviderTransfer(
            key: $key, reference: 'PAYOUT-' . $key, currency: $currency, amount: $amount, part: $part ?? $amount, arrived: $arrived ?? '0', announcedOn: $on,
            arrivedOn: $arrived === null ? null : '2026-12-07', bankReference: $arrived === null ? null : 'BANK-' . $key,
        );
    }

    public function takeBack(int $source, string $statement): void
    {
        unset($this->kept[$source][$statement]);
    }

    public function of(int $source): array
    {
        return array_keys($this->kept[$source] ?? []);
    }

    public function lines(string $statement): array
    {
        return $this->find($statement)['lines'] ?? [];
    }

    public function transfers(string $statement): array
    {
        return array_values($this->find($statement)['transfers'] ?? []);
    }

    /** @return array{lines: list<ProviderLine>, transfers: array<string, ProviderTransfer>}|null */
    private function find(string $statement): ?array
    {
        foreach ($this->kept as $statements) {
            if (isset($statements[$statement])) {
                return $statements[$statement];
            }
        }

        return null;
    }
}
