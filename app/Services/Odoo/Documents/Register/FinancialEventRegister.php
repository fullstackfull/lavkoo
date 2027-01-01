<?php

namespace App\Services\Odoo\Documents\Register;

use App\Services\Odoo\Contracts\DeclaresFinancialEvents;
use App\Services\Odoo\Data\FinancialEventKind;
use LogicException;

/** Every kind of event that moves money in the shop, from whichever part declares it, and every table and ledger word with the kind it belongs to. */
final class FinancialEventRegister
{
    /** @var array<string, FinancialEventKind> */
    private array $kinds = [];

    /** @var array<string, EventFacts> */
    private array $facts = [];

    /** @var array<string, list<string>> */
    private array $places = [];

    /** @var array<string, string> */
    private array $still = [];

    /** @var array<string, array<string, string>> */
    private array $words = [];

    /** @param iterable<DeclaresFinancialEvents> $declared by the parts; it goes before what the register proposes for them */
    public function __construct(iterable $declared, ?DeclaresFinancialEvents $proposed = null)
    {
        foreach ($declared as $declaration) {
            foreach ($declaration->kinds() as $kind) {
                if (isset($this->kinds[$kind->code])) {
                    throw new LogicException("Two parts declare the financial event {$kind->code}.");
                }
                $this->kinds[$kind->code] = $kind;
            }
            $this->take(declaration: $declaration);
        }

        if ($proposed !== null) {
            foreach ($proposed->kinds() as $kind) {
                $this->kinds[$kind->code] ??= $kind;
            }
            $this->take(declaration: $proposed);
        }

        ksort($this->kinds);
        ksort($this->places);
        ksort($this->still);
        ksort($this->words);
    }

    /** @return array<string, FinancialEventKind> by code */
    public function kinds(): array
    {
        return $this->kinds;
    }

    public function factsOf(string $code): ?EventFacts
    {
        return $this->facts[$code] ?? null;
    }

    /** @return list<string> the codes of the kinds a table belongs to: as their one source, or as a second record */
    public function kindsOfTable(string $table): array
    {
        $asSource = array_keys(array_filter($this->kinds, static fn (FinancialEventKind $kind): bool => $kind->source === $table));

        return array_values(array_unique([...$asSource, ...($this->places[$table] ?? [])]));
    }

    public function whyNothingMovesIn(string $table): ?string
    {
        return $this->still[$table] ?? null;
    }

    /** @return array<string, list<string>> */
    public function secondRecords(): array
    {
        return $this->places;
    }

    /** @return array<string, string> */
    public function tablesWithoutMovement(): array
    {
        return $this->still;
    }

    /** @return array<string, array<string, string>> */
    public function words(): array
    {
        return $this->words;
    }

    /** @return list<string> what does not hold together: a place or a word that names a kind nobody declares, a table said to move nothing that is a source */
    public function contradictions(): array
    {
        $found = [];
        foreach ($this->places as $table => $codes) {
            foreach (array_diff($codes, array_keys($this->kinds)) as $code) {
                $found[] = "table {$table} names {$code}, which nobody declares";
            }
        }
        foreach ($this->words as $ledger => $words) {
            foreach (array_diff($words, array_keys($this->kinds)) as $word => $code) {
                $found[] = "{$ledger} `{$word}` names {$code}, which nobody declares";
            }
        }
        foreach (array_keys($this->still) as $table) {
            if ($this->kindsOfTable(table: $table) !== []) {
                $found[] = "table {$table} is said to move nothing and is named by " . implode(', ', $this->kindsOfTable(table: $table));
            }
        }

        return $found;
    }

    private function take(DeclaresFinancialEvents $declaration): void
    {
        if ($declaration instanceof StatesFactsOfEvents) {
            $this->facts += $declaration->facts();
        }
        if ($declaration instanceof NamesMoneyPlaces) {
            foreach ($declaration->recordsBesideTheSource() as $table => $codes) {
                $this->places[$table] = array_values(array_unique([...($this->places[$table] ?? []), ...$codes]));
            }
            $this->still += $declaration->holdNoMovement();
        }
        if ($declaration instanceof NamesLedgerWords) {
            foreach ($declaration->words() as $ledger => $words) {
                $this->words[$ledger] = ($this->words[$ledger] ?? []) + $words;
            }
        }
    }
}
