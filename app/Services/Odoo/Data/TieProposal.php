<?php

namespace App\Services\Odoo\Data;

/** One record of the shop and the record of Odoo it seems to be. A name alone is never certain. */
final readonly class TieProposal
{
    /** @param string $because a stable code: `same_barcode`, `same_code`, `same_reference`, `same_tax_number`, `same_name`, `more_than_one`, `none` */
    public function __construct(
        public LocalRef $local,
        public string $localName,
        public ?RemoteRef $remote = null,
        public string $remoteName = '',
        public string $because = 'none',
        public bool $isCertain = false,
    ) {
    }
}
