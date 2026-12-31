<?php

namespace App\Http\Controllers\Seller;

use App\Models\Product;
use App\Services\Marketplace\FeeSimulatorService;
use App\Services\Marketplace\SellerLedgerStatementService;
use App\Services\Marketplace\SellerReconciliationService;
use App\Services\Marketplace\SellerStatementFile;
use App\Services\SellerCenter\TableFilters;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The money of a shop taken apart: every line of its account, whether what it sold came in, and what a sale would cost it. */
class FinanceController extends SellerCenterController
{
    /** How many products the simulator offers to choose from. */
    private const TO_CHOOSE_FROM = 300;

    public function statements(Request $request, SellerLedgerStatementService $statements): View
    {
        $filters = SellerStatementFile::filtersOf($request);
        $sellerId = $this->sellerId($request);
        $asked = new TableFilters($request, $this->questionsOf($statements), route('seller.finance.statements'));

        [$entries, $rows, $summary, $currencies] = $this->held($request, function () use ($statements, $sellerId, $filters, $request): array {
            $entries = $statements->statement(sellerId: $sellerId, filters: $filters, perPage: $this->rowsOfAPage($request), page: max(1, (int) $request->query('page', 1)));

            return [$entries, $statements->rows($entries->items()), $statements->summary($sellerId, $filters), $statements->currenciesOf(collect($entries->items()))];
        });

        return view('seller-views.finance.statements', [
            'entries' => $entries->withPath($request->url())->withQueryString(),
            'days' => collect($rows)->groupBy(static fn (array $row): string => $row['created_at']?->toDateString() ?? ''),
            'summary' => $summary,
            'currencies' => $currencies,
            'filters' => $asked,
            'state' => $this->listState(count: $entries->total(), filtered: $asked->isFiltered()),
        ]);
    }

    public function export(Request $request, SellerStatementFile $file): StreamedResponse
    {
        return $this->held($request, fn (): StreamedResponse => $file->download(sellerId: $this->sellerId($request), filters: SellerStatementFile::filtersOf($request)));
    }

    public function reconciliation(Request $request, SellerReconciliationService $reconciliation): View
    {
        $asked = SellerStatementFile::filtersOf($request);
        $window = ['sellerId' => $this->sellerId($request), 'from' => $asked['from'], 'to' => $asked['to']];

        return view('seller-views.finance.reconciliation', $this->held($request, static fn (): array => [
            'found' => $reconciliation->forSeller(...$window),
            'currency' => $reconciliation->currencyOfTheWindow(...$window),
        ]));
    }

    public function fees(Request $request, FeeSimulatorService $simulator): View
    {
        $asked = $request->validate([
            'product_id' => 'nullable|integer',
            'unit_price' => 'nullable|numeric|min:0',
            'quantity' => 'nullable|integer|min:1|max:10000',
            'discount' => 'nullable|numeric|min:0',
            'discount_type' => 'nullable|in:percent,flat',
        ]);
        $sellerId = $this->sellerId($request);
        $isAsked = filled($asked['product_id'] ?? null) || filled($asked['unit_price'] ?? null);

        return view('seller-views.finance.fees', [
            'asked' => $asked,
            'answer' => $isAsked ? $this->held($request, static fn (): array => $simulator->simulate(sellerId: $sellerId, input: $asked)) : null,
            'products' => Product::withoutGlobalScope('translate')->ofSeller(sellerId: $sellerId)->orderByDesc('id')->limit(self::TO_CHOOSE_FROM)->get(['id', 'name']),
        ]);
    }

    /** @return array<string, array<string, mixed>> */
    private function questionsOf(SellerLedgerStatementService $statements): array
    {
        $choices = static fn (array $values): array => array_map(static fn (string $value): array => ['value' => $value, 'label' => translate($value)], $values);

        return [
            'entry_type' => ['label' => 'type', 'type' => 'enum', 'options' => $choices($statements->entryTypes())],
            'status' => ['label' => 'status', 'type' => 'enum', 'options' => $choices($statements->statuses())],
            'from' => ['label' => 'from', 'type' => 'date'],
            'to' => ['label' => 'to', 'type' => 'date'],
        ];
    }
}
