<?php

namespace App\Services\Installation;

use App\Services\Localization\LanguageOfAFolder;
use Illuminate\Http\Request;

/**
 * The words of the pages that stand before there is a shop. translate() asks the settings which language is spoken, and there is no database yet that could answer:
 * these pages speak the language the browser asks for, as far as the shop has it, and English else. Nothing is read but the language files.
 */
final readonly class OpeningWords
{
    private const SPOKEN = ['ar' => null, 'bn' => 'bd', 'en' => 'en', 'es' => 'es', 'fr' => 'fr', 'hi' => 'in', 'it' => 'it'];

    private function __construct(public string $code, private string $folder)
    {
    }

    public static function for(Request $request): self
    {
        foreach ($request->getLanguages() as $language) {
            $code = strtolower(substr($language, 0, 2));
            $folder = array_key_exists($code, self::SPOKEN) ? self::SPOKEN[$code] ?? LanguageOfAFolder::arabicWithoutAShopToAsk() : null;
            if ($folder !== null && is_dir(lang_path($folder))) {
                return new self(code: $code, folder: $folder);
            }
        }

        return new self(code: 'en', folder: 'en');
    }

    public function direction(): string
    {
        return $this->code === 'ar' ? 'rtl' : 'ltr';
    }

    /** @param array<string, string> $with */
    public function __invoke(string $key, array $with = []): string
    {
        foreach (['new-messages', 'messages'] as $group) {
            if (trans()->hasForLocale("$group.$key", $this->folder)) {
                return trans()->get("$group.$key", $with, $this->folder);
            }
        }

        return ucfirst(str_replace('_', ' ', $key));
    }
}
