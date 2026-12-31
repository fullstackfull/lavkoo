<?php

namespace App\Http\Controllers\Admin\Marketplace;

use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeMarketplaceToStaffCountries;
use App\Services\Approvals\SecondApproverSettings;
use App\Services\Platform\PolicyRegistry;
use App\Services\Platform\Policy;
use App\Models\Admin;
use App\Models\BusinessSetting;
use App\Models\SettlementCalendar;
use App\Models\VendorLedgerEntry;
use App\Models\VendorSettlement;
use App\Services\Marketplace\BankFileOfSettlements;
use App\Services\Marketplace\CalendarOfSettlements;
use App\Services\Marketplace\CommissionInvoices;
use App\Services\Marketplace\SellerLedgerStatementService;
use App\Services\Marketplace\SettlementCurrency;
use App\Services\Marketplace\SettlementDays;
use App\Services\Marketplace\SettlementEngine;
use App\Services\Marketplace\ShopsByName;
use App\Services\Marketplace\VendorLedger;
use App\Services\Storefront\StorefrontCurrency;
use Carbon\CarbonImmutable;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * The operator's view of the financial core (Phase 3, Stage B).
 *
 * Everything below this was reachable only through the service layer and a console command. A
 * financial core the operator cannot see or act on is worth much less than one they can, so this is
 * the surface: what is waiting to be settled, what each settlement contains, and the two actions
 * that move money — approve, then pay.
 *
 * The controller holds no financial logic of its own. Every calculation, claim and state change goes
 * through SettlementEngine, so the rules the tests cover are the same rules the buttons trigger —
 * there is no second implementation behind the UI to drift from the first.
 */
class SettlementController extends BaseController
{
    public function __construct(
        private readonly SettlementEngine $engine,
        private readonly VendorLedger $ledger,
        private readonly SettlementCurrency $currency,
        private readonly SecondApproverSettings $guardedSettings,
        private readonly SellerLedgerStatementService $statements,
        private readonly CalendarOfSettlements $calendar,
        private readonly BankFileOfSettlements $bankFile,
        private readonly CommissionInvoices $invoices,
    ) {
        // Slice 5 of the staff country scopes (GCC-14c): a settlement is a seller's money across every market -- the vendor ledger is
        // keyed by seller, currency and legal entity and not by market -- and the two platform controls on this page, the separation of
        // duties and the payment terms, change what happens in all of them. A restricted employee is answered like for a page that does
        // not exist rather than shown or allowed to move money they cannot be accountable for. Inert while the switch is off.
        $this->middleware(ScopeMarketplaceToStaffCountries::class);
    }

    public function index(Request|null $request, ?string $type = null): View
    {
        $status = $request?->get('status');

        $asked = VendorSettlement::query()
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($request?->get('seller_id'), fn ($q) => $q->where('seller_id', $request->get('seller_id')));

        $settlements = $asked->clone()
            ->latest('id')
            ->paginate(20)
            ->appends($request?->all() ?? []);

        return view('admin-views.marketplace.settlements.index', [
            'settlements' => $settlements,
            'status' => $status,
            'shops' => ShopsByName::of(sellerIds: $settlements->pluck('seller_id')),
            // The strip of time the periods are laid over is the same on every page of the list.
            'stretch' => ['from' => $asked->clone()->min('period_start'), 'to' => $asked->clone()->max('period_end')],
            'counts' => $this->statusCounts(),
            'waiting' => $this->waitingToSettle(),
            'bankFile' => $this->bankFile->ready(),
            'settlementCurrency' => $this->currency,
            'makerChecker' => (bool) getWebConfig(name: 'settlement_maker_checker'),
            // The marketplace's payment terms, on the page that owns settlement. They sat as a
            // constant, a settings key nothing wrote and two values with no home at all, so
            // changing what the platform promises its sellers about when they are paid was a
            // deploy.
            'terms' => app(Policy::class)->all('finance'),
            'termFields' => PolicyRegistry::GROUPS['finance']['policies'],
            'termsAskASecondPerson' => $this->guardedSettings->oneIsOnAmong(keys: PolicyRegistry::keysIn('finance')),
        ]);
    }

    /**
     * Switch the approver≠payer separation-of-duties control on or off. Off by default so a
     * single-admin shop can approve and pay; on, the two actions must be performed by different admins,
     * and switching it off waits for one of the others (`SecondApproverSettings`).
     */
    public function toggleMakerChecker(Request $request): RedirectResponse
    {
        $enabled = $request->boolean('status');
        $waits = $this->guardedSettings->whyTheMakerCheckerStays(request: $request, enabled: $enabled);

        if ($waits !== null) {
            ToastMagic::warning($waits);

            return back();
        }

        BusinessSetting::updateOrCreate(['type' => 'settlement_maker_checker'], ['value' => $enabled ? '1' : '0']);
        clearWebConfigCacheKeys();

        ToastMagic::success($enabled ? translate('separation_of_duties_enabled') : translate('separation_of_duties_disabled'));

        return back();
    }

    /** The payment-terms block on this page, saved through the policy service so it is audited. */
    public function updateTerms(Request $request, Policy $policy): RedirectResponse
    {
        $terms = $request->validate($policy->rules('finance'));
        $waits = $this->guardedSettings->whyThePoliciesStay(request: $request, values: $terms);

        if ($waits !== null) {
            ToastMagic::warning($waits);

            return back()->withInput($terms);
        }

        $policy->save($terms);

        ToastMagic::success(translate('the_payment_terms_were_saved'));

        return back();
    }

    public function show(int $id): View|RedirectResponse
    {
        $settlement = VendorSettlement::find($id);

        if (!$settlement) {
            ToastMagic::error(translate('settlement_not_found'));

            return redirect()->route('admin.marketplace.settlements.index');
        }

        $invoice = $this->invoices->of($settlement);

        return view('admin-views.marketplace.settlements.show', [
            'invoicesCommission' => $this->invoices->isOn() && $settlement->status !== VendorSettlement::STATUS_CANCELLED,
            'commissionInvoice' => $invoice,
            'whyNoInvoice' => $invoice === null && $this->invoices->isOn() ? $this->invoices->whyNone($settlement) : null,
            'settlement' => $settlement,
            'entries' => $settlement->entries()->orderBy('id')->get(),
            'shop' => ShopsByName::of(sellerIds: [$settlement->seller_id])[$settlement->seller_id] ?? null,
            'approver' => $settlement->approved_by ? Admin::query()->whereKey($settlement->approved_by)->value('name') : null,
            'settlementCurrency' => $this->currency,
            'balances' => $this->ledger->balances($settlement->seller_id, $settlement->seller_is),
        ]);
    }

    /** Calculate settlements for everyone with money waiting. Never pays anybody. */
    public function calculate(Request $request): RedirectResponse
    {
        $settlements = $request->get('seller_id')
            ? $this->engine->calculateEachCurrency(sellerId: $request->get('seller_id'))
            : $this->engine->calculateForAll();

        if (!$settlements) {
            ToastMagic::error(translate('nothing_is_waiting_to_be_settled'));

            return back();
        }

        ToastMagic::success(strtr(translate(':settlements_were_calculated_and_wait_for_your_approval'), [':settlements' => countOf(of: 'settlement', count: count($settlements))]));

        return back();
    }

    public function approve(int $id): RedirectResponse
    {
        $settlement = VendorSettlement::findOrFail($id);

        // The engine refuses anything already locked, so approving twice cannot re-stamp who did it.
        if (!$this->engine->approve($settlement, approvedBy: auth('admin')->id())) {
            ToastMagic::error(translate('this_settlement_can_no_longer_be_approved'));

            return back();
        }

        $this->invoices->afterApproval($settlement);
        ToastMagic::success(translate('settlement_approved'));

        return back();
    }

    /**
     * Mark a settlement paid. The engine refuses anything not approved — paying what nobody approved
     * is exactly the control the maker-checker split exists to enforce.
     */
    public function markPaid(Request $request, int $id): RedirectResponse
    {
        $settlement = VendorSettlement::findOrFail($id);
        $adminId = auth('admin')->id();

        // Separation of duties (opt-in via the settlement_maker_checker setting, off by default so a
        // single-admin shop is unaffected): the admin who approved a settlement may not also mark it
        // paid — the maker and the checker must be different people.
        if (getWebConfig(name: 'settlement_maker_checker')
            && $settlement->approved_by !== null
            && (int) $settlement->approved_by === (int) $adminId) {
            ToastMagic::error(translate('the_admin_who_approved_a_settlement_cannot_also_mark_it_paid'));

            return back();
        }

        if (!$this->engine->markPaid($settlement, payoutReference: $request->get('payout_reference'), paidBy: $adminId)) {
            ToastMagic::error(translate('only_an_approved_settlement_can_be_marked_paid'));

            return back();
        }

        ToastMagic::success(translate('settlement_marked_paid'));

        return back();
    }

    public function cancel(Request $request, int $id): RedirectResponse
    {
        $settlement = VendorSettlement::findOrFail($id);

        if (!$this->engine->cancel($settlement, note: $request->get('note'))) {
            ToastMagic::error(translate('an_approved_or_paid_settlement_cannot_be_cancelled'));

            return back();
        }

        ToastMagic::success(translate('settlement_cancelled_and_its_entries_released'));

        return back();
    }

    /** The vendor's ledger, which is where every figure above comes from. Each amount is in the currency of its entry, and no two are added. */
    public function ledger(Request $request, int $sellerId): View
    {
        $entries = VendorLedgerEntry::query()
            ->forSeller($sellerId)
            ->when($request->get('entry_type'), fn ($q) => $q->where('entry_type', $request->get('entry_type')))
            ->when($request->get('status'), fn ($q) => $q->where('status', $request->get('status')))
            ->latest('id')
            ->paginate(30)
            ->appends($request->all());

        return view('admin-views.marketplace.settlements.ledger', [
            'sellerId' => $sellerId,
            'shop' => ShopsByName::of(sellerIds: [$sellerId])[$sellerId] ?? null,
            'kinds' => VendorLedgerEntry::query()->forSeller($sellerId)->distinct()->orderBy('entry_type')->pluck('entry_type'),
            'account' => $this->ledger->account($sellerId),
            'entries' => $entries,
            'days' => $this->calendar->isOn() ? $this->daysOf($sellerId) : null,
            'currencies' => $this->statements->currenciesOf($entries->getCollection()),
            'ownBalances' => $this->statements->balancesOfTheirOwnCurrency($entries->getCollection()),
        ]);
    }

    /** @return array{own: ?SettlementCalendar, platform: SettlementDays, next: ?CarbonImmutable} */
    private function daysOf(int $sellerId): array
    {
        $own = $this->calendar->ofShop($sellerId);

        return ['own' => $own, 'platform' => $this->calendar->daysOfThePlatform(), 'next' => $this->calendar->daysOf($own)->nextAfter(CarbonImmutable::now())];
    }

    /** @return array<string, int> */
    private function statusCounts(): array
    {
        if (!Schema::hasTable('vendor_settlements')) {
            return [];
        }

        return VendorSettlement::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')->pluck('total', 'status')->toArray();
    }

    /**
     * What is eligible right now but not yet drawn into a settlement — the number that tells the
     * operator whether pressing Calculate will do anything. The engine answers it, so the figure and
     * the button cannot disagree about what a payout has already taken.
     *
     * The net is kept by currency so the page never adds two. While settlements are not drawn in one
     * currency there is the single figure the page always printed, under no currency.
     *
     * @return array{vendors: int, net: array<string, float>}
     */
    private function waitingToSettle(): array
    {
        $settlementsWaiting = collect($this->engine->waiting());
        $netOfEachCurrency = $this->currency->areToldApart()
            ? $settlementsWaiting->groupBy('currency')
                ->map(fn (Collection $ofOneCurrency): float => round((float) $ofOneCurrency->sum('net'), 4))
                ->sortKeys()
                ->all()
            : [SettlementCurrency::NOT_TOLD_APART => round((float) $settlementsWaiting->sum('net'), app(StorefrontCurrency::class)->finestDecimals())];

        return [
            'vendors' => $settlementsWaiting->unique('seller_id')->count(),
            'net' => $netOfEachCurrency ?: [SettlementCurrency::NOT_TOLD_APART => 0.0],
        ];
    }
}
