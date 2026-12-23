<?php

namespace App\Exceptions;

use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** A migration nobody has rehearsed on a copy, stopped before its first statement (`m:998`). */
class MigrationNotRehearsedException extends RuntimeException
{
    /** @param list<string> $migrations */
    public function __construct(public readonly array $migrations)
    {
        parent::__construct(
            'Not run: no rehearsal on a copy of this database is recorded for ' . implode(', ', $migrations)
            . '. Rehearse with gcc:migrations:rehearse, record it, and run it then (GCC_MIGRATIONS_ONLY_REHEARSED).',
        );
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $message = translate('this_database_change_was_not_rehearsed_on_a_copy_so_it_was_not_run') . ' ' . implode(', ', $this->migrations);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => false, 'message' => $message], 409);
        }

        ToastMagic::error($message);

        return back();
    }
}
