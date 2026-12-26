<?php

namespace App\Http\Middleware;

use App\Services\Theme\StorefrontThemeRenderer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/** Draws one previewed page in the language Theme Studio asks for, and leaves the session in the language it came with. */
class PreviewThemeInLanguage
{
    public const QUERY_KEY = 'studio_language';

    public function __construct(private readonly StorefrontThemeRenderer $storefront)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $asked = $request->isMethod('get') ? $request->query(self::QUERY_KEY) : null;
        $language = is_string($asked) ? collect(webConfigList(name: 'language'))->keyBy('code')->get($asked) : null;

        if ($language === null || !$this->storefront->isPreviewing()) {
            return $next($request);
        }

        $session = $request->session();
        $before = $session->only(['local', 'direction', 'locale']);
        $locale = App::getLocale();

        $session->put(['local' => $language['code'], 'direction' => $language['direction'] ?? 'ltr']);
        App::setLocale($language['code']);

        try {
            return $next($request);
        } finally {
            $session->forget(['local', 'direction', 'locale']);
            $session->put($before);
            App::setLocale($locale);
        }
    }
}
