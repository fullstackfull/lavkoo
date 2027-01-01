<?php

namespace App\Services\Geography\Directory;

use App\Enums\Geography\PlaceLevel;
use Illuminate\Container\Attributes\Scoped;

/** Which levels of a country a customer may stop at: where people live, unless the template of the country marks levels as `chosen`. */
#[Scoped]
final class ChosenLevels
{
    /** @var array<string, list<string>> */
    private array $levels = [];

    public function __construct(private readonly CountryForms $forms)
    {
    }

    /** @return list<string> */
    public function of(string $country): array
    {
        return $this->levels[$country] ??= array_column(array_filter($this->forms->template($country)['levels'], static fn (array $level): bool => (bool) ($level['chosen'] ?? false)), 'code')
            ?: array_values(array_filter(PlaceLevel::codes(), self::isLivedIn(...)));
    }

    public function isChosen(string $country, string $level): bool
    {
        return in_array($level, $this->of($country), true);
    }

    /** Whether a division is among them, as where the areas of a town are its second division. */
    public function hasDivisions(string $country): bool
    {
        return array_filter($this->of($country), static fn (string $code): bool => !self::isLivedIn($code)) !== [];
    }

    public static function isLivedIn(string $level): bool
    {
        return PlaceLevel::from($level)->isLivedIn();
    }

    public function forget(): void
    {
        $this->levels = [];
    }
}
