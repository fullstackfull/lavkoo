<?php

namespace Tests\Support;

/**
 * Reads the P0 closure map: one row per SEC id, whose last cell is the state the id is in.
 *
 * Three documents say what became of those ids: the map, the public triage and the register of deferred risks. Two guards hold them to
 * each other -- {@see \Tests\Unit\Ci\TheSecurityTriageCarriesTheClosureMapTest} the triage, and
 * {@see \Tests\Unit\Ci\DeferredRiskRegisterIsReachableTest} the register -- and the reading of the map belongs to neither of them.
 */
trait ReadsTheP0ClosureMap
{
    protected const CLOSURE_MAP = 'docs/gcc/audits/2026-11-25-p0-security-id-closure-map.md';

    /** The one state that ends an id: its fix is in the tree and a named test holds it. */
    protected const CLOSED_WITH_TEST = 'CLOSED-WITH-TEST';

    /** @return array<string, string> id => the state its row ends with */
    protected function closureMapStates(): array
    {
        $states = [];
        foreach ($this->securityIdRowsOf(file: self::CLOSURE_MAP) as $cells) {
            $states[$cells[0]] = (string) end($cells);
        }

        return $states;
    }

    /** @return list<list<string>> the cells of every row of every pipe table whose first cell is a SEC id */
    protected function securityIdRowsOf(string $file): array
    {
        $rows = [];
        foreach (explode("\n", (string) file_get_contents(dirname(__DIR__, 2) . '/' . $file)) as $line) {
            if (str_starts_with($line, '| SEC-')) {
                $rows[] = array_map('trim', explode('|', trim(trim($line), '|')));
            }
        }

        return $rows;
    }
}
