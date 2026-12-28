<?php

namespace App\Services\Fulfillment\Support;

use Closure;

/** The rates of the store as they stood when they were first asked for: for one piece of work that converts many amounts, which then all stand at the same rate. */
final class RatesReadOnce implements CurrencyRateSource
{
    /** @var array<string, mixed> */
    private array $answers = [];

    public function __construct(private readonly CurrencyRateSource $rates)
    {
    }

    public function model(): string
    {
        return $this->once(question: 'model', ask: $this->rates->model(...));
    }

    public function rate(string $code): ?float
    {
        return $this->once(question: 'rate of ' . $code, ask: fn (): ?float => $this->rates->rate($code));
    }

    public function defaultCode(): ?string
    {
        return $this->once(question: 'default code', ask: $this->rates->defaultCode(...));
    }

    public function decimals(): int
    {
        return $this->once(question: 'decimals', ask: $this->rates->decimals(...));
    }

    private function once(string $question, Closure $ask): mixed
    {
        if (!array_key_exists($question, $this->answers)) {
            $this->answers[$question] = $ask();
        }

        return $this->answers[$question];
    }
}
