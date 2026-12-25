<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Answers the words of a platform admin read in the language the operator reads (F-037).
 *
 * The app of the operator says it as any client does, in `Accept-Language`; which language of the shop that is, is what the customer API already works
 * out of its own `lang` header, so it is asked and not worked out again. A `lang` header that was sent is left as it is.
 */
final class AnswerInTheOperatorsLanguage
{
    public function __construct(private readonly APILocalizationMiddleware $languages)
    {
    }

    public function handle(Request $request, Closure $next): mixed
    {
        if (!$request->headers->has('lang')) {
            $request->headers->set('lang', strtolower(str_replace('_', '-', $request->getPreferredLanguage() ?? '')));
        }

        return $this->languages->handle(request: $request, next: $next);
    }
}
