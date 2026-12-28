<?php

namespace App\Http\Controllers\Seller;

use App\Models\Product;
use App\Models\SellerInsight;
use App\Services\SellerCenter\Lists\IssueList;
use App\Services\SellerCenter\TableFilters;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The full issue backlog with triage; the Control Tower is its today-view (handoff 07.3).
 *
 * A direct visit to an issue renders the full-page layout with the same blocks the drawer shows,
 * so a deep link from a notification and a click from the list arrive at the same content.
 */
class IssueController extends SellerCenterController
{
    /** How many products an issue shows by face before it leads to their list. */
    private const TOUCHED = 12;

    public function __construct(private readonly IssueList $issues)
    {
    }

    public function index(Request $request): View
    {
        $sellerId = $this->sellerId($request);
        $filters = new TableFilters($request, $this->issues->filterFields(), route('seller.issues.index'));
        $issues = $this->issues->paginate($sellerId, $request);
        $view = $this->issues->view($request);

        return view('seller-views.issues.index', [
            'issues' => $issues,
            'filters' => $filters,
            'views' => $this->issues->views($sellerId, $request, route('seller.issues.index')),
            'currentView' => $view,
            'emptyCopy' => $this->issues->emptyCopy($view),
            'state' => $issues === null
                ? 'empty'
                : $this->listState($issues->total(), $filters->isFiltered()),
        ]);
    }

    public function show(Request $request, int $issueId): View
    {
        $issue = SellerInsight::forSeller($this->sellerId($request))->find($issueId);

        abort_if($issue === null, 404);

        return view('seller-views.issues.show', ['issue' => $issue, 'touched' => $this->touched($issue)]);
    }

    /**
     * What an issue touches, so that it is read by name and face and not by number.
     *
     * @return array{products: Collection<int, Product>, pictures: array<int, mixed>, orders: list<int>}
     */
    private function touched(SellerInsight $issue): array
    {
        $params = $issue->action_params ?? [];
        $idsOf = static fn (string $one, string $many): array => array_values(array_unique(array_filter(array_map('intval', [
            ...(array) ($params[$many] ?? []), $params[$one] ?? 0, $issue->entity_type === substr($one, 0, -3) ? $issue->entity_id : 0,
        ]))));

        $products = Product::withoutGlobalScope('translate')
            ->where(['added_by' => 'seller', 'user_id' => $issue->seller_id])
            ->whereIn('id', $idsOf('product_id', 'product_ids'))
            ->limit(self::TOUCHED)
            ->get(['id', 'name', 'current_stock']);

        return ['products' => $products, 'pictures' => $this->picturesOf($products->pluck('id')), 'orders' => $idsOf('order_id', 'order_ids')];
    }
}
