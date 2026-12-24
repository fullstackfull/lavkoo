<?php

namespace App\Console\Commands\Concerns;

/**
 * Reads the `--explained` file of the balance commands: the users whose difference against the ledger an operator has looked at and
 * written down with evidence (class E of docs/gcc/WALLET-RECONCILE.md), one id per line.
 *
 * Shared because the reconciliation and the backfill have to read the same file the same way: a backfill that accepted a difference the
 * reconciliation would not, or refused one it would, would be deciding for itself which money is explained.
 */
trait ReadsExplainedUserIds
{
    use ReadsAnEvidenceFile;

    /** @return list<int>|string the user ids the evidence file names, or what is wrong with the file */
    private function explainedUserIds(): array|string
    {
        $ids = $this->idsTheEvidenceNames(
            pattern: '/^\d{1,18}$/',
            what: 'users',
            wrongLine: 'is not a user id: one whole number per line, a # starts a comment.',
        );

        return is_string($ids) ? $ids : array_values(array_unique(array_map(static fn (string $id): int => (int) $id, $ids)));
    }
}
