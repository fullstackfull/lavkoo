<?php

namespace Tests\Support\Odoo;

/** Who asks, and in which companies: what Odoo calls the environment of a call. */
final readonly class FakeOdooEnv
{
    /**
     * @param list<int> $companies the companies of the context, the first of which is the one worked in
     * @param array<string, mixed> $context
     */
    public function __construct(public string $login, public int $userId, public array $companies, public array $context, public bool $isRoot = false)
    {
    }

    public function company(): int
    {
        return $this->companies[0];
    }

    public function asRoot(): self
    {
        return new self($this->login, $this->userId, $this->companies, $this->context, true);
    }

    public function in(int $company): self
    {
        return new self($this->login, $this->userId, [$company, ...array_values(array_diff($this->companies, [$company]))], $this->context, $this->isRoot);
    }

    public function says(string $name, mixed $otherwise = null): mixed
    {
        return $this->context[$name] ?? $otherwise;
    }
}
