<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Http\Controllers\Controller;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\Marketplace\SellerLedgerStatementService;
use App\Services\Marketplace\SellerStatementFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The seller's account, line by line.
 *
 * Until now a seller saw four totals and none of the entries behind them. A total nobody can take
 * apart is a number you either believe or do not; this is the version that can be checked.
 */
class SellerStatementController extends Controller
{
    public function __construct(private readonly SellerLedgerStatementService $statements, private readonly SellerStatementFile $file)
    {
    }

    #[ApiDoc(
        summary: 'Every line in the seller\'s account',
        description: 'The ledger, newest first, with the running balance each line left behind — read '
            . 'from the entry rather than recomputed, so it is what the balance actually was at the '
            . 'time. Each line traces backwards to the order that earned it and forwards to the payout '
            . 'or settlement that took it out. Filter by entry_type, status, from and to. The bucket '
            . 'totals returned alongside are the whole account, never the filtered range: a seller '
            . 'narrowing to last week still needs to know what they can withdraw today.',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::STABLE,
        since: 'v3',
        idempotent: true,
        group: 'vendors',
    )]
    public function index(Request $request): JsonResponse
    {
        $sellerId = $request->seller->id;
        $filters = SellerStatementFile::filtersOf($request);

        $entries = $this->statements->statement(
            sellerId: $sellerId,
            filters: $filters,
            perPage: $this->limit($request),
            page: $this->page($request),
        );

        return response()->json([
            'total_size' => $entries->total(),
            'limit' => $entries->perPage(),
            'offset' => $entries->currentPage(),
            'entry_types' => $this->statements->entryTypes(),
            'statuses' => $this->statements->statuses(),
            'summary' => $this->statements->summary($sellerId, $filters),
            'entries' => $this->statements->rows($entries->items()),
        ], 200);
    }

    #[ApiDoc(
        summary: 'The statement as a CSV',
        description: 'The same lines the statement returns, under the same filters, as a file — so a '
            . 'seller can reconcile a payout in a spreadsheet against their own books rather than '
            . 'reading a phone screen. Capped at the most recent 5,000 lines; narrow the range for '
            . 'more.',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::STABLE,
        since: 'v3',
        idempotent: true,
        group: 'vendors',
    )]
    public function export(Request $request): StreamedResponse
    {
        return $this->file->download(sellerId: $request->seller->id, filters: SellerStatementFile::filtersOf($request));
    }

    private function limit(Request $request): int
    {
        return max(1, min((int) $request->query('limit', 25), 100));
    }

    private function page(Request $request): int
    {
        return max(1, (int) $request->query('offset', 1));
    }
}
