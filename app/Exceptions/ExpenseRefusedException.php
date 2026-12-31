<?php

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

/** An act on an expense that is not allowed, or not possible as things stand. The reason is a key of the language files; what it names is filled in by the reader. */
class ExpenseRefusedException extends RuntimeException implements ShouldntReport
{
    /** @param array<string, string> $facts what the sentence names, by the mark it carries: `:amount` */
    public function __construct(public readonly string $reason, private readonly array $facts = [])
    {
        parent::__construct($reason);
    }

    public function said(): string
    {
        return strtr((string) translate($this->reason), $this->facts);
    }
}
