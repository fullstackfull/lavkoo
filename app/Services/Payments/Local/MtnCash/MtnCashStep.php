<?php

namespace App\Services\Payments\Local\MtnCash;

use App\Services\Payments\Engine\Data\ProviderAnswer;

/** What one step on the page of MTN Cash came to: words for the customer, and, where the invoice was read, what the engine has to hear. */
final readonly class MtnCashStep
{
    /** @param array<string, string> $keep */
    public function __construct(public string $words, public ?ProviderAnswer $answer = null, public bool $isDone = false, public array $keep = [])
    {
    }
}
