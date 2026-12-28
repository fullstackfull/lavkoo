<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\VendorPayoutRequest;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\Marketplace\AccountInTheGrant;
use App\Services\Marketplace\PayoutService;
use App\Services\Marketplace\SellerMarketTotals;
use App\Services\Marketplace\VendorLedger;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

/**
 * Ledger-based payouts over the v3 seller API — the mobile twin of the web
 * Vendor\Marketplace\PayoutController. A request can only ask against the
 * token's own withdrawable balance; the service reserves it atomically.
 */
class SellerPayoutController extends Controller
{
    public function __construct(
        private readonly PayoutService             $payouts,
        private readonly VendorLedger              $ledger,
        private readonly SellerMarketTotals        $totals,
        private readonly AccountInTheGrant         $account,
    )
    {
    }

    #[ApiDoc(
        summary: 'Ledger balances, withdrawable amount and the seller\'s payout requests',
        description: 'Also reports whether a bank-change cooling period is in force and whether KYC currently '
            . 'allows a payout, so a client can explain a refusal before the seller submits one.',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::STABLE,
        since: 'v3',
        idempotent: true,
        group: 'wallet',
    )]
    public function index(Request $request): JsonResponse
    {
        $sellerId = $request->seller->id;
        $limit = (int) ($request['limit'] ?? 10);
        $offset = (int) ($request['offset'] ?? 1);

        $payoutRequests = $this->account
            ->ofThePayouts(payouts: VendorPayoutRequest::where(['seller_id' => $sellerId, 'seller_is' => 'seller']), sellerId: $sellerId)
            ->latest('id')
            ->paginate($limit, ['*'], 'page', $offset);

        // Same rule as the web form: offer a payout currency only on multi-currency stores.
        $payoutCurrencies = collect();
        if (getWebConfig(name: 'currency_model') === 'multi_currency' && Schema::hasTable('currencies')) {
            $payoutCurrencies = Currency::orderBy('code')->pluck('code');
        }

        $accounts = $this->account->ofTheBalances(balances: $this->payouts->accountsOf(sellerId: $sellerId), sellerId: $sellerId);

        return response()->json($this->balances($sellerId) + ($accounts === [] ? [] : ['accounts' => array_values($accounts)]) + [
            'payout_currencies' => $payoutCurrencies,
            'in_cooling_period' => $this->payouts->isHeldUp(sellerId: $sellerId, balances: $accounts),
            'payout_eligible' => $this->payouts->mayBePaidOut(sellerId: $sellerId, balances: $accounts),
            'total_size' => $payoutRequests->total(),
            'limit' => $limit,
            'offset' => $offset,
            'requests' => $payoutRequests->items(),
        ], 200);
    }

    /**
     * The balances the payout screen reads, and none of them when the account holds two currencies (K-04.2).
     *
     * `balances` and `withdrawable` both read 140 for a shop holding 100 riyals and 40 dirhams — and this is the screen a seller
     * asks for money from, so the figure is acted on directly. Where the account holds more than one currency both are withheld
     * with the reason, and each currency's own real figures are given. A seller of one currency, which is every seller today, is
     * answered the two keys of before.
     *
     * @return array<string, mixed>
     */
    private function balances(int|string $sellerId): array
    {
        $ledger = $this->ledger->readBy($this->account);
        $money = $this->totals->money($ledger->account($sellerId));

        if ($money['refused_because'] === null) {
            return [
                'balances' => $ledger->balances($sellerId),
                'withdrawable' => $ledger->withdrawable($sellerId),
            ];
        }

        return [
            'balances' => null,
            'withdrawable' => null,
            'balances_by_currency' => $money['by_currency'],
            'totals_refused_because' => $money['refused_because'],
        ];
    }

    #[ApiDoc(
        summary: 'Request a payout against the withdrawable ledger balance',
        description: 'Reserves the amount atomically. Refused with 403 when the amount exceeds the withdrawable '
            . 'balance, KYC is required but unmet, or bank details changed inside the cooling period. Large '
            . 'requests open a dual-control approval when a threshold is configured. While the list of payouts carries '
            . '`accounts`, a seller who has more than one names the one to be paid from in `account`, by its `key`.',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::STABLE,
        since: 'v3',
        emits: ['payout_requested'],
        group: 'wallet',
    )]
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:' . $this->payouts->smallestPayout(sellerId: $request->seller->id, account: $this->accountNamed($request)),
            'account' => 'nullable|string|max:60',
            'method' => 'nullable|string|max:40',
            'payout_currency' => 'nullable|string|max:10',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        // The seller id comes from the token, never the request — a seller cannot
        // request a payout against another seller's balance.
        $result = $this->payouts->requestPayout(
            sellerId: $request->seller->id,
            amount: (float) $request['amount'],
            method: $request['method'] ?? 'bank_transfer',
            methodDetails: (array) ($request['method_details'] ?? []),
            payoutCurrency: $request['payout_currency'] ?? null,
            account: $this->accountNamed($request),
        );

        if (!$result['ok']) {
            // Refused for want of a name, the seller is told each balance, so that an app of before the names can still show them.
            $accounts = $this->payouts->accountsOf(sellerId: $request->seller->id);

            return response()->json(['message' => translate($result['reason'])] + ($accounts === [] ? [] : ['accounts' => array_values($accounts)]), 403);
        }

        // Dual control on large payouts (spec item 83): above the marketplace's own threshold the
        // request is routed through the maker-checker approval engine and surfaces in the admin
        // approvals inbox. Opt-in — at zero nothing opens and the ordinary review path applies.
        $this->payouts->openApprovalIfLarge($result['request']);

        return response()->json([
            'status' => true,
            'message' => translate('payout_requested'),
            'request' => $result['request'],
        ], 200);
    }

    /** The balance the seller asked to be paid from, by its key. Whether it is one of theirs is the service's answer. */
    private function accountNamed(Request $request): ?string
    {
        return is_string($request['account']) && $request['account'] !== '' ? $request['account'] : null;
    }

    /** A seller may withdraw a request they made, as long as it has not been paid. */
    #[ApiDoc(
        summary: 'Cancel a payout request that has not been paid yet',
        description: 'Releases the reservation back to the available balance. Refused with 403 once the request '
            . 'is no longer open, and scoped to the token\'s own requests.',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::STABLE,
        since: 'v3',
        destructive: true,
        group: 'wallet',
    )]
    public function cancel(Request $request, int $id): JsonResponse
    {
        $payout = VendorPayoutRequest::where(['id' => $id, 'seller_id' => $request->seller->id])->first();

        if (!$payout || !$payout->isOpen() || !$this->payouts->mayBeCancelledByThem($payout)) {
            return response()->json(['message' => translate('this_payout_can_no_longer_be_cancelled')], 403);
        }

        $this->payouts->releaseReservation($payout, VendorPayoutRequest::STATUS_REJECTED, note: VendorPayoutRequest::NOTE_OF_THE_SELLER);

        return response()->json(['status' => true, 'message' => translate('payout_request_cancelled')], 200);
    }
}
