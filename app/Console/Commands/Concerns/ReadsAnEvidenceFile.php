<?php

namespace App\Console\Commands\Concerns;

use App\Services\Wallet\Reconciliation\ReconciliationOptions;

/**
 * Reads the `--explained` file of a reconciliation command: one id per line, a # starts a comment. A line that is not an id refuses the whole file, because
 * a difference that was meant to be explained and is not, or the other way round, changes what the report says.
 */
trait ReadsAnEvidenceFile
{
    /**
     * @param string $pattern what a line has to look like to be an id
     * @param string $what what the ids are of, in the plural
     * @param string $wrongLine how the sentence about a line that is not an id ends
     * @return list<string>|string the ids, or what is wrong with the file
     */
    private function idsTheEvidenceNames(string $pattern, string $what, string $wrongLine): array|string
    {
        $path = (string) $this->option('explained');
        if ($path === '') {
            return [];
        }
        if (!is_file($path) || !is_readable($path)) {
            return '--explained must name a file that can be read.';
        }

        $ids = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $number => $line) {
            $line = trim(preg_replace('/\s*#.*$/', '', $line) ?? '');
            if ($line === '') {
                continue;
            }
            if (preg_match($pattern, $line) !== 1) {
                return sprintf('Line %d of the evidence file %s', $number + 1, $wrongLine);
            }
            $ids[] = $line;
        }

        $ids = array_values(array_unique($ids));

        return count($ids) > ReconciliationOptions::MAX_EXPLAINED
            ? sprintf('The evidence file names %d %s; the most it may name is %d.', count($ids), $what, ReconciliationOptions::MAX_EXPLAINED)
            : $ids;
    }
}
