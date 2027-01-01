<?php

namespace App\Services\Odoo\Documents\Register;

use App\Enums\Odoo\FinancialDecision;
use App\Services\Odoo\Data\FinancialEventKind;

/** The register as the page `docs/odoo/financial-events.md`. It is written by `php artisan odoo:financial-events` and never by hand. */
final class FinancialEventPage
{
    public const PATH = 'docs/odoo/financial-events.md';

    private const UNSTATED = 'the part has not said';

    private const DECISIONS = [
        'CreatesADocument' => ['makes a document', 'One document in Odoo, tied first to what is there already.'],
        'TiesToADocument' => ['ties to a document', 'It belongs to a document another event makes, or that Odoo or the bank has. None is made.'],
        'MatchedOnly' => ['matched only', 'Shown and compared. It books nothing.'],
        'HeldWithAReason' => ['held', 'Nothing is told until the reason is settled. It is shown as open.'],
    ];

    public function __construct(private readonly FinancialEventRegister $register)
    {
    }

    public function text(): string
    {
        return implode("\n", [
            ...$this->opening(),
            ...$this->events(),
            ...$this->held(),
            ...$this->words(),
            ...$this->tables(),
        ]) . "\n";
    }

    /** @return list<string> */
    private function opening(): array
    {
        $count = array_count_values(array_map(static fn (FinancialEventKind $kind): string => $kind->decision->name, $this->register->kinds()));
        $decisions = array_map(
            static fn (FinancialDecision $decision): string => '| ' . self::DECISIONS[$decision->name][0] . ' | ' . ($count[$decision->name] ?? 0) . ' | ' . self::DECISIONS[$decision->name][1] . ' |',
            FinancialDecision::cases(),
        );

        return [
            '# Every event that moves money, and what Odoo is told of it',
            '',
            'Written by `php artisan odoo:financial-events` from the declarations in code. Do not edit it: change the declaration and write it again.',
            '',
            '- A part declares its kinds in a class tagged `odoo.financial_events` (`DeclaresFinancialEvents`). It takes the place of the line proposed for it here when the code is the same.',
            '- The same class may state company, currency and days (`StatesFactsOfEvents`), name tables that are a second record or move nothing (`NamesMoneyPlaces`), and name the words of a ledger (`NamesLedgerWords`).',
            '- `tests/Unit/Architecture/EveryMoneyMovementHasADecisionTest.php` fails for a table with an amount, a ledger word or a payment purpose that has no line here.',
            '- This page says what each event **is**. It does not say that it is built or switched on: that is in the page of its part.',
            '- No account number, tax rate or registration is assumed anywhere below.',
            '',
            '| Decision | Kinds | Meaning |',
            '|---|---|---|',
            ...$decisions,
            '',
        ];
    }

    /** @return list<string> */
    private function events(): array
    {
        $byPart = [];
        foreach ($this->register->kinds() as $kind) {
            $byPart[$this->register->factsOf(code: $kind->code)?->part ?? self::UNSTATED][] = $kind;
        }
        ksort($byPart);

        $lines = ['## The events'];
        foreach ($byPart as $part => $kinds) {
            $lines = [...$lines, '', "### {$part}", '', '| Event | One source here | Decision | In Odoo | Why, and what keeps it from being counted twice | Company | Currency | Days | Taken back by |', '|---|---|---|---|---|---|---|---|---|'];
            foreach ($kinds as $kind) {
                $facts = $this->register->factsOf(code: $kind->code);
                $lines[] = $this->row([
                    "`{$kind->code}`", "`{$kind->source}`", self::DECISIONS[$kind->decision->name][0], $kind->odooModel === null ? 'nothing' : "`{$kind->odooModel}`", $kind->why,
                    $facts->company ?? self::UNSTATED, $facts->currency ?? self::UNSTATED, $facts->dates ?? self::UNSTATED, $facts->takenBackBy ?? self::UNSTATED,
                ]);
            }
        }

        return [...$lines, ''];
    }

    /** @return list<string> */
    private function held(): array
    {
        $held = array_filter($this->register->kinds(), static fn (FinancialEventKind $kind): bool => $kind->decision === FinancialDecision::HeldWithAReason);

        return [
            '## Not told, and why',
            '',
            'Each of these needs a decision of accounting, of tax or of the owner. None is guessed.',
            '',
            ...array_values(array_map(static fn (FinancialEventKind $kind): string => "- `{$kind->code}`: {$kind->why}", $held)),
            '',
        ];
    }

    /** @return list<string> */
    private function words(): array
    {
        $lines = ['## The words of the ledgers', '', '| Ledger | Word | Event |', '|---|---|---|'];
        foreach ($this->register->words() as $ledger => $words) {
            foreach ($words as $word => $code) {
                $lines[] = $this->row([$ledger, "`{$word}`", "`{$code}`"]);
            }
        }

        return [...$lines, ''];
    }

    /** @return list<string> */
    private function tables(): array
    {
        $lines = ['## Tables that hold an amount and are not the source', '', '| Table | A second record of |', '|---|---|'];
        foreach ($this->register->secondRecords() as $table => $codes) {
            $lines[] = $this->row(["`{$table}`", '`' . implode('`, `', $codes) . '`']);
        }

        $lines = [...$lines, '', '## Tables whose figures move nothing', '', '| Table | Why |', '|---|---|'];
        foreach ($this->register->tablesWithoutMovement() as $table => $why) {
            $lines[] = $this->row(["`{$table}`", $why]);
        }

        return [
            ...$lines,
            '',
            '## Looked for and not found in the shop',
            '',
            'Gift cards, vouchers bought for money, cash back, paid subscriptions (`subscriptions` is the newsletter), instalments the shop itself grants, bad debts and discounts for paying early, exchange differences, '
            . 'transfers between two companies, taxes withheld, a cash drawer that is counted. None has a table or a service here. The first that is built fails the guard until it has a line above.',
        ];
    }

    /** @param list<string> $cells */
    private function row(array $cells): string
    {
        return '| ' . implode(' | ', array_map(static fn (string $cell): string => str_replace('|', '\|', $cell), $cells)) . ' |';
    }
}
