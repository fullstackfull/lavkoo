<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Security\PageSourceReports;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** What a browser says of a page whose sources are watched. It always answers 204, so nothing is learnt from it. */
class PageSourceReportController extends Controller
{
    public function __invoke(Request $request, PageSourceReports $reports): Response
    {
        // A body that says it is too long is not read at all.
        if ((int) $request->headers->get('Content-Length') <= PageSourceReports::LONGEST_REPORT) {
            $reports->note(body: $request->getContent());
        }

        return response()->noContent();
    }
}
