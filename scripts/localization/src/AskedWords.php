<?php

namespace Lavkoo\Localization;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** Every literal text the code asks `translate()` for, sorted by who reads it, against what each language file holds. */
final class AskedWords
{
    public const LANGUAGES = ['sa', 'ae', 'ks', 'en', 'bd', 'es', 'in'];

    /** A text read by several is counted for the first of these who reads it. */
    public const READERS = ['customer', 'seller', 'shared', 'staff', 'developer', 'not reached'];

    private const FOLDERS = ['app', 'Modules', 'resources/views', 'resources/themes'];

    /** The auction add-on is in no checkout and the installer runs once, before there is a reader. */
    private const PATHS = [
        'not reached' => '~/auction|Auction|^resources/views/installation|InstallController|layouts/blank~',
        'developer' => '~telemetry/developer|DeveloperPortal~i',
        'customer' => '~^resources/themes|^app/Http/Controllers/(Customer|Web|RestAPI/v[12]|Payment)|^resources/views/(email-templates|web-views|payment|customer|errors|partials/address|storefront|components/storefront|web)|Requests/(Web|Customer|API/v[12])|^Modules/\w+/(resources/views/(web|theme|frontend)|app/Http/Controllers/(Web|Customer|API|Api))~',
        'seller' => '~^resources/views/(seller-views|vendor-views|layouts/vendor|layouts/seller|components/sc|seller|vendor)|^app/Http/Controllers/(Seller|Vendor|RestAPI/v3)|Requests/(Vendor|Seller)|Services/(SellerCenter|Vendor)|^Modules/.*/[vV]endor~',
        'staff' => '~^resources/views/(admin-views|layouts/admin|file-exports)|^app/Http/Controllers/RestAPI/PlatformAdmin|Services/(Monitoring|PlatformAdmin|Admin)|/admin|Admin/|PlatformAdmin|Console/~',
    ];

    private const OWN_LETTERS = [
        'sa' => '/\p{Arabic}/u', 'ae' => '/\p{Arabic}/u', 'ks' => '/\p{Arabic}/u',
        'bd' => '/\p{Bengali}/u', 'in' => '/\p{Devanagari}/u',
    ];

    /** @var array<string, array<string, string>> */
    private array $texts = [];

    /** @var array<string, string>|null */
    private ?array $asked = null;

    public function __construct(private readonly string $root)
    {
        foreach (self::LANGUAGES as $language) {
            $folder = "$root/resources/lang/$language";
            $this->texts[$language] = (include "$folder/messages.php") + (include "$folder/new-messages.php");
        }
    }

    /** @return array<string, string> key => who reads it first */
    public function asked(): array
    {
        if ($this->asked !== null) {
            return $this->asked;
        }

        $readersOf = [];
        foreach (self::FOLDERS as $folder) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$this->root/$folder", FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->getExtension() === 'php') {
                    $reader = self::readerOf(path: substr($file->getPathname(), strlen($this->root) + 1));
                    foreach (self::keysIn(source: file_get_contents($file->getPathname())) as $key) {
                        $readersOf[$key][$reader] = true;
                    }
                }
            }
        }

        $first = static fn(array $readers): string => current(array_filter(self::READERS, static fn(string $reader): bool => isset($readers[$reader])));

        return $this->asked = array_map($first, $readersOf);
    }

    public static function readerOf(string $path): string
    {
        foreach (self::PATHS as $reader => $pattern) {
            if (preg_match($pattern, $path)) {
                return $reader;
            }
        }

        return 'shared';
    }

    /** @return list<string> the keys as `translate()` looks them up */
    public static function keysIn(string $source): array
    {
        $withoutComments = preg_replace('/\{\{--.*?--\}\}/s', '', $source);
        preg_match_all('/translate\(\s*(?:key:\s*)?(\'(?:[^\'\\\\]|\\\\.)*\'|"[^"$]*")\s*\)/', $withoutComments, $calls);
        $keys = array_map(static fn(string $literal): string => str_replace(['"', ' '], ['', '_'], stripslashes(substr($literal, 1, -1))), $calls[1]);

        return array_values(array_filter($keys, static fn(string $key): bool => $key !== ''));
    }

    /** @return array<string, string> key => reader, of what this language holds no text for */
    public function withoutTextIn(string $language): array
    {
        return array_diff_key($this->asked(), $this->texts[$language]);
    }

    /** @return array<string, string> key => reader, of what this language holds in English words; empty for English */
    public function inEnglishIn(string $language): array
    {
        if ($language === 'en') {
            return [];
        }

        return array_filter(
            $this->asked(),
            fn(string $reader, int|string $key): bool => isset($this->texts[$language][$key]) && $this->isEnglish(language: $language, key: (string) $key),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * @param array<string, string> $keys key => reader
     * @return array<string, int> reader => how many
     */
    public static function countByReader(array $keys): array
    {
        return array_replace(array_fill_keys(self::READERS, 0), array_count_values($keys));
    }

    private function isEnglish(string $language, string $key): bool
    {
        $text = $this->texts[$language][$key];
        if (!preg_match('/[a-z]{2}/i', $text)) {
            return false;
        }

        return isset(self::OWN_LETTERS[$language])
            ? !preg_match(self::OWN_LETTERS[$language], $text)
            : $text === ($this->texts['en'][$key] ?? null);
    }
}
