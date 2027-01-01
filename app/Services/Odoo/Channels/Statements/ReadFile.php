<?php

namespace App\Services\Odoo\Channels\Statements;

/** What a file holds and what stands against taking it. Nothing was written down for it. */
final readonly class ReadFile
{
    /**
     * @param list<ReadStatement> $statements
     * @param array<string, string> $columns the field, and the name of the column it was found under
     * @param list<string> $unused names of columns nothing was read from
     * @param list<string> $refusals why it cannot be taken, for a person; empty when it can
     * @param array<string, int> $unknown labels nobody has said the meaning of yet, and how often each stands there
     */
    public function __construct(
        public array $statements,
        public array $columns,
        public array $unused,
        public array $refusals,
        public array $unknown,
        public string $contentKey,
        public string $sha256,
    ) {
    }

    public function canBeTaken(): bool
    {
        return $this->refusals === [] && $this->statements !== [];
    }
}
