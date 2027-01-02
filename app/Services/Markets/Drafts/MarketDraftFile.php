<?php

namespace App\Services\Markets\Drafts;

use App\Enums\Markets\CustomerEmail;
use App\Services\Localization\LanguageOfAFolder;
use Illuminate\Container\Attributes\Singleton;
use RuntimeException;

/**
 * The markets one shop may lay as drafts, read from a folder that is never carried to another shop. Without the folder there is no draft, no page and nothing
 * to lay, which is what every shop but one is.
 */
#[Singleton]
final class MarketDraftFile
{
    /** Named here and in scripts/ci/drift-from-the-core.php, which says so where another shop has it. */
    public const FOLDER = 'database/data/only-in-this-shop';

    private const FILE = 'markets.json';

    /** What a row of the register is given by a draft. Anything else in the file is left alone. */
    private const ATTRIBUTES = [
        'code', 'country', 'path', 'currency', 'decimals', 'name', 'names', 'timezone', 'default_language', 'languages', 'phone', 'postal_code_pattern', 'address_places',
    ];

    /** @var array<string, array<string, mixed>>|null */
    private ?array $drafts = null;

    private readonly string $folder;

    public function __construct(?string $folder = null)
    {
        $this->folder = $folder ?? base_path(self::FOLDER);
    }

    public function exists(): bool
    {
        return $this->all() !== [];
    }

    /** @return array<string, array<string, mixed>> the drafts, by the code of their market */
    public function all(): array
    {
        if ($this->drafts !== null) {
            return $this->drafts;
        }

        $file = $this->folder . '/' . self::FILE;

        if (!is_file($file)) {
            return $this->drafts = [];
        }

        $said = json_decode((string) file_get_contents($file), true);

        if (!is_array($said) || !is_array($said['markets'] ?? null)) {
            throw new RuntimeException('The file of the drafts of markets cannot be read.');
        }

        return $this->drafts = array_column($said['markets'], null, 'code');
    }

    /** @return array<string, mixed> what the register is told of the market */
    public function attributesOf(string $code): array
    {
        return array_intersect_key($this->all()[$code] ?? [], array_flip(self::ATTRIBUTES));
    }

    /** @return array{regions: string, cities: string}|null the files of its governorates and cities */
    public function placesOf(string $code): ?array
    {
        $places = $this->all()[$code]['places'] ?? null;

        return is_array($places) ? ['regions' => $this->folder . '/' . $places['regions'], 'cities' => $this->folder . '/' . $places['cities']] : null;
    }

    /** Whether a draft says of its currency that it was given a new unit and kept its code. */
    public function hasTwoUnits(string $currency): bool
    {
        return collect($this->all())->contains(static fn (array $draft): bool => $draft['currency'] === strtoupper($currency) && ($draft['currency_has_two_units'] ?? false) === true);
    }

    /** What the draft says of the customer's e-mail address, or null where it says nothing. */
    public function customerEmailOf(string $code): ?CustomerEmail
    {
        return CustomerEmail::tryFrom((string) ($this->all()[$code]['customer_email'] ?? ''));
    }

    public function nameOf(string $code): string
    {
        $draft = $this->all()[$code];

        return $this->inTheLanguageOfThePage($draft['names'] ?? []) ?? $draft['name'];
    }

    /** @return list<string> what whoever prepares the market has to know, in the language of the page */
    public function notesOf(string $code): array
    {
        return array_values(array_filter(array_map($this->inTheLanguageOfThePage(...), $this->all()[$code]['notes'] ?? [])));
    }

    /** @param array<string, string> $words by the folder of a language; the Arabic of one folder is the Arabic of every shop */
    private function inTheLanguageOfThePage(array $words): ?string
    {
        $folder = getDefaultLanguage();
        $alike = array_filter($words, static fn (string $code): bool => LanguageOfAFolder::of($code) === LanguageOfAFolder::of($folder), ARRAY_FILTER_USE_KEY);

        return $words[$folder] ?? (reset($alike) ?: ($words['en'] ?? null));
    }
}
