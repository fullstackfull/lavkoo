<?php

namespace App\Services\Odoo\Data;

/**
 * Where one stream of work happens: this shop, one Odoo database, one company in it, one market and channel here. Never "the first company there is".
 *
 * `installation` names this shop for good and `database` the Odoo database itself, so that order 100 of two shops, or company 1 of two servers, are never one thing.
 */
final readonly class OdooScope
{
    public function __construct(
        public int $id,
        public string $installation,
        public int $accountId,
        public string $database,
        public int $companyId,
        public ?int $legalEntityId = null,
        public string $storefrontCountry = '',
        public string $channel = '',
    ) {
    }
}
