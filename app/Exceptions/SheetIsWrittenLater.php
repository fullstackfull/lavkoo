<?php

namespace App\Exceptions;

use App\Services\Documents\LongSheets;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** A list is too long to be written while its reader waits. Its answer is the page the file is fetched from. */
final class SheetIsWrittenLater extends RuntimeException
{
    public function __construct(private readonly int $lines)
    {
        parent::__construct(message: 'The sheet is written in the background.');
    }

    public function report(): bool
    {
        return true;
    }

    public function render(Request $request): Response
    {
        return app(LongSheets::class)->ask(request: $request, lines: $this->lines);
    }
}
