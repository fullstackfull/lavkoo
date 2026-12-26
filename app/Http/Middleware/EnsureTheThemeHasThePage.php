<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Some addresses of the website draw a page that only another theme has. In a theme without it nothing is there: 404, and not a failure while a
 * page that does not exist is being drawn. A theme that brings the page opens the address.
 */
class EnsureTheThemeHasThePage
{
    /** @param string $page a name in the theme's `file_names.php`, or the view itself */
    public function handle(Request $request, Closure $next, string $page): Response
    {
        abort_unless(view()->exists(VIEW_FILE_NAMES[$page] ?? $page), Response::HTTP_NOT_FOUND);

        return $next($request);
    }
}
