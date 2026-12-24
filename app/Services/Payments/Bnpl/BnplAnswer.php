<?php

namespace App\Services\Payments\Bnpl;

use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One question to a buy-now-pay-later provider and what came back: its answer, or null when none did (D2-09).
 *
 * No answer is not a refusal. The request may have arrived and been carried out, so every caller has to say what it leaves open when it
 * hears nothing. Only the KIND of failure is logged and never its message: an HTTP client puts the request it was sending into that message,
 * and a request to one of these providers names a person and where they live.
 */
final class BnplAnswer
{
    /**
     * @param Closure(): BnplProviderOutcome $question
     * @param string $logged the event the silence is logged under
     * @param array<string, int|string|null> $about our own ids, which are all a log line about a silence may carry
     */
    public static function to(Closure $question, string $logged, array $about): ?BnplProviderOutcome
    {
        try {
            return $question();
        } catch (Throwable $failure) {
            Log::error($logged, $about + ['failure' => $failure::class]);

            return null;
        }
    }
}
