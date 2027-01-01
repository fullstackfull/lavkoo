<?php

namespace App\Services\Odoo\Channels\Statements;

use App\Services\Odoo\Channels\MovementKind;
use App\Services\Odoo\Channels\SourceKind;

/** How the file of one source is read: the names its columns go by, which of them hold an amount of a known kind, and what its labels mean. */
final readonly class StatementTemplate
{
    /**
     * @param array<string, list<string>> $columns a field, and the names it is known by, as `StatementSheet::nameOf()` writes them
     * @param array<string, array{0: MovementKind, 1?: MovementKind}> $amounts the fields that hold an amount of their own, with its kind and what it is the tax of
     * @param array<string, MovementKind> $labels patterns that come before the ones all sources share
     * @param list<list<string>> $needs the fields without which the file is of another shape; of each group one is enough
     * @param list<array<string, string>> $example invented lines, for the page that says what the file needs
     * @param bool $feesTurnWithTheRow a fee is always written without its sign: it is taken from what is sold and given back with what is returned
     * @param string|null $checkedOn the day its columns were compared with the page of the source itself; null while nobody could
     */
    public function __construct(
        public string $key,
        public SourceKind $kind,
        public ?string $provider,
        public array $columns,
        public array $needs,
        public array $example,
        public array $amounts = [],
        public array $labels = [],
        public bool $feesTurnWithTheRow = false,
        public ?string $checkedOn = null,
    ) {
    }

    public function inWords(): string
    {
        return translate('statement_template_' . $this->key);
    }
}
