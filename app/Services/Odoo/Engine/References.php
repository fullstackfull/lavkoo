<?php

namespace App\Services\Odoo\Engine;

use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use InvalidArgumentException;

class References implements NamesReferences
{
    /** Below this a digest would be short enough for two records to share one. */
    private const SHORTEST = 24;

    private const OF_THE_COMPANY = ['customer', 'customer_address', 'supplier', 'seller', 'creator'];

    public function __construct(private readonly Installation $installation)
    {
    }

    public function referenceOf(OdooScope $scope, LocalRef $local, int $longest = 64, bool $withVersion = false): string
    {
        if ($longest < self::SHORTEST) {
            throw new InvalidArgumentException('A reference needs room for ' . self::SHORTEST . ' characters.');
        }
        // A customer is one partner in a company, whatever market they bought in; an order is of one scope.
        $of = in_array($local->type, self::OF_THE_COMPANY, true) ? 'C' . $scope->companyId : strtoupper(base_convert((string) $scope->id, 10, 36));
        $where = $this->installation->rowOrNew()->code . '-' . $of . '-';
        $record = strtoupper($local->type) . '-' . $local->id . ($local->line === '' ? '' : '.' . $local->line)
            . ($withVersion && $local->version !== '' ? '-' . strtoupper(substr(hash('sha256', $local->version), 0, 8)) : '');
        $isPlain = preg_match('/^[A-Z0-9_.-]+$/i', $record) === 1;

        return $isPlain && strlen($where . $record) <= $longest
            ? $where . $record
            : $where . strtoupper(substr(hash('sha256', $record), 0, min(32, $longest - strlen($where))));
    }
}
