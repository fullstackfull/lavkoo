<?php

namespace App\Services\Fulfillment\Support;

/** The rates of another source, each asked once: for one reading of many amounts, never for a service that lives longer than that. */
final class RatesReadOnce implements CurrencyRateSource
{
    /** @var array<string, mixed> */
    private array $answers = [];

    public function __construct(private readonly CurrencyRateSource $source)
    {
    }

    public function model(): string
    {
        return $this->once(question: 'model', ask: $this->source->model(...));
    }

    public function rate(string $code): ?float
    {
        return $this->once(question: 'rate:' . $code, ask: fn (): ?float => $this->source->rate($code));
    }

    public function defaultCode(): ?string
    {
        return $this->once(question: 'default', ask: $this->source->defaultCode(...));
    }

    public function decimals(): int
    {
        return $this->once(question: 'decimals', ask: $this->source->decimals(...));
    }

    private function once(string $question, callable $ask): mixed
    {
        if (!array_key_exists($question, $this->answers)) {
            $this->answers[$question] = $ask();
        }

        return $this->answers[$question];
    }
}
