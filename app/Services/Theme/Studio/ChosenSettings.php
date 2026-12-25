<?php

namespace App\Services\Theme\Studio;

/** The settings of a section as they count: one that stands behind a choice that was not made says nothing, and one left empty says what it starts with. */
final readonly class ChosenSettings
{
    /**
     * @param  array<string, array<string, mixed>>  $schema
     * @param  array<string, mixed>  $settings
     */
    public function __construct(private array $schema, private array $settings)
    {
    }

    /** @param  string|null  $screen  `mobile`, `tablet` or `app`: only what was set for that screen, and null when nothing was */
    public function number(string $key, ?string $screen = null): ?int
    {
        $value = $screen === null ? $this->value($key) : ($this->counts($key) ? ($this->settings["{$key}_{$screen}"] ?? null) : null);

        return is_numeric($value) && $value > 0 ? (int) $value : null;
    }

    /** null as well for `theme`, which is "as the look says" */
    public function text(string $key): ?string
    {
        $value = $this->value($key);

        return is_scalar($value) && !is_bool($value) && $value !== '' && $value !== 'theme' ? (string) $value : null;
    }

    public function isOn(string $key): bool
    {
        return filter_var($this->value($key), FILTER_VALIDATE_BOOLEAN);
    }

    /** @param  array<string, array<int, string>>  $choices  in the words of `depends_on` */
    public function fulfil(array $choices): bool
    {
        foreach ($choices as $key => $accepted) {
            if (!in_array((string) $this->held($key), array_map(strval(...), $accepted), true)) {
                return false;
            }
        }

        return true;
    }

    private function counts(string $key): bool
    {
        return isset($this->schema[$key]) && $this->fulfil($this->schema[$key]['depends_on'] ?? []);
    }

    private function value(string $key): mixed
    {
        return $this->counts($key) ? $this->held($key) : null;
    }

    private function held(string $key): mixed
    {
        $value = $this->settings[$key] ?? null;

        return $value === null || $value === '' ? ($this->schema[$key]['default'] ?? null) : $value;
    }
}
