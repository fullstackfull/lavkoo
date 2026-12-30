<?php

namespace App\Services\Localization;

use App\Services\Storefront\StorefrontResolver;
use App\Services\Theme\LocalisedSettings;
use App\Utils\RequestArea;
use Illuminate\Http\Request;

/**
 * The language the address of a page names: `?language=en` is the address a search engine is given for the English of a page, so the page opens in English for
 * somebody who was never here, and the shop stays in English from there on, as after a choice in the header.
 *
 * It opens so for somebody who read the shop in another language too. A choice in the header still holds on such a page, because the header opens it again at
 * its address without this word (`openAgainInTheChosenLanguage()` of front-end/js/custom.js).
 */
final class LanguageOfAnAddress
{
    public const WORD = 'language';

    /** Only where a page is opened: what a page asks for behind it, and what a form sends, belong to the page that is open already. */
    public function openThePageInIt(Request $request): void
    {
        $code = $request->query(self::WORD);

        if (!is_string($code) || !$request->isMethod('GET') || $request->ajax() || $request->expectsJson() || RequestArea::isPanel()) {
            return;
        }

        $language = $this->offered(code: $code, request: $request);

        if ($language !== null) {
            readTheWebsiteIn(language: $language);
        }
    }

    /** Whether the address of this page names the language the page is shown in. */
    public function isTheOneShown(Request $request): bool
    {
        return $request->query(self::WORD) === getDefaultLanguage();
    }

    /** @return array<string, mixed>|null the language the header offers under this code, in the market this address belongs to */
    private function offered(string $code, Request $request): ?array
    {
        $language = collect(webConfigList(name: 'language'))->first(
            static fn (mixed $listed): bool => is_array($listed) && ($listed['code'] ?? null) === $code && ($listed['status'] ?? 1),
        );

        if ($language === null) {
            return null;
        }

        $presented = StorefrontResolver::fromConfig()->contextForRequest(request: $request)
            ->serve(callback: static fn (): ?string => LocalisedSettings::localeOfferedToVisitor(requested: $code));

        return $presented === null || $presented === $code ? $language : null;
    }
}
