<?php

namespace App\Exceptions;

use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Two products that may not stand on one card. The message is what the person who asked reads. */
final class CardCannotBeJoinedException extends RuntimeException
{
    public static function because(string $words): self
    {
        return new self(translate($words));
    }

    public function report(): bool
    {
        return true;
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->is('api/*')) {
            return response()->json(['errors' => [['code' => 'card', 'message' => $this->getMessage()]]], Response::HTTP_FORBIDDEN);
        }
        ToastMagic::error($this->getMessage());

        return back();
    }
}
