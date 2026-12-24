<?php

namespace App\Services\Marketplace;

use App\Models\VendorBankChangeLog;
use App\Services\Platform\Policy;
use App\Services\Staff\SensitiveAdminAction;
use App\Models\VendorLedgerEntry;
use App\Models\VendorPayoutRequest;
use App\Services\Marketplace\ExchangeRateService;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seller-initiated payouts over the ledger, with the security controls the phase asks for
 * (Phase 3, Stage B).
 *
 * The existing `withdraw_requests` flow runs over `seller_wallets` and validates nothing against a
 * real available balance. This runs over the ledger:
 *
 *   - A payout can only ask for what the ledger reports as **available**. Money still inside the
 *     return window (`pending`), or already reserved for another payout, is not requestable.
 *   - Requesting **reserves** the amount as a ledger debit with status `reserved`, so the same money
 *     cannot be requested twice, and a settlement cannot pay it out from under a live request.
 *   - Rejecting or failing a request **releases** the reservation — a credit that puts the money
 *     back — so nothing is lost when a payout does not go through.
 *   - Paying converts the reservation into a `paid` debit.
 *
 * ## The bank-change cooling period
 *
 * The control the specification names: changing a seller's bank details is logged and opens a
 * cooling window during which payouts are refused. It is the standard defence against an account
 * takeover that immediately redirects the money — the delay gives the real seller time to notice a
 * payout they did not make. `requestPayout()` refuses while the window is open.
 *
 * ## One payout, one chain (E-17.2)
 *
 * With `gcc.ledgers.keyed_by_entity_and_currency` on, a payout is drawn from one chain of the ledger: the money
 * one company owes in one currency. A seller with one chain is asked nothing. A seller with more says which,
 * and can take no more than that chain holds; its reservation, its release, a failed transfer and a payout sent
 * again stay in it.
 */
class PayoutService
{
    private const REFERENCE_OF_A_RESERVATION = 'payout_reserve';

    private const REFERENCE_OF_A_FAILED_TRANSFER = 'payout_failed';

    private const REFERENCE_OF_A_RELEASE = 'payout_release';

    /** A withdrawal asked for in the old way, out of the shop's wallet, as the ledger records it once it is paid. */
    public const REFERENCE_OF_AN_OLD_WITHDRAWAL = 'legacy_withdraw';

    /** What the entries of a payout say they are: the amount taken off the account, and the same amount given back to it. */
    public const REFERENCES_OF_A_PAYOUT = [self::REFERENCE_OF_A_RESERVATION, self::REFERENCE_OF_A_FAILED_TRANSFER, self::REFERENCE_OF_A_RELEASE];

    /** The credits that give the amount back, each of which names the payout it was. */
    public const REFERENCES_OF_MONEY_GIVEN_BACK = [self::REFERENCE_OF_A_FAILED_TRANSFER, self::REFERENCE_OF_A_RELEASE];

    public function __construct(
        private readonly VendorLedger $ledger,
        private readonly SensitiveAdminAction $sensitive,
        private readonly SellerMoney $money,
        private readonly LegalEntityRegistry $companies,
        private readonly AccountsPerMarket $accounts,
        private readonly PayoutDestinations $destinations,
    ) {
    }

    /**
     * What a seller may be paid out of each chain their ledger holds, by the key a request names it with. Empty while chains are not told apart, when a
     * seller has the one account they always had.
     *
     * @return array<string, array{key: string, currency: string, company: string|null, market: string|null, withdrawable: float}>
     */
    public function accountsOf(int|string $sellerId, string $sellerIs = 'seller'): array
    {
        if (!LedgerChain::areKeptApart()) {
            return [];
        }

        $accounts = array_map(function (LedgerChain $chain) use ($sellerId, $sellerIs): array {
            $company = $chain->company() === null ? null : $this->companies->byId($chain->company());

            return [
                'key' => $chain->key(),
                'currency' => $chain->currency,
                'company' => $company?->trade_name ?: $company?->legal_name,
                'market' => AccountsPerMarket::isOn() ? $this->countryOfTheMoney(sellerId: $sellerId, chain: $chain, currency: $chain->currency) : $company?->country,
                'withdrawable' => $this->ledger->withdrawable(sellerId: $sellerId, sellerIs: $sellerIs, chain: $chain),
            ];
        }, $this->ledger->chainsOfSeller(sellerId: $sellerId, sellerIs: $sellerIs));

        return AccountsPerMarket::isOn() ? $this->withTheirMarkets(balances: $accounts, sellerId: $sellerId) : $accounts;
    }

    /**
     * The balances of the markets whoever is asking holds, each with whether the account it is paid into has just been changed and whether the papers of
     * its market allow a payout.
     *
     * @param array<string, array<string, mixed>> $balances
     * @return array<string, array<string, mixed>>
     */
    private function withTheirMarkets(array $balances, int|string $sellerId): array
    {
        return array_map(
            fn (array $balance): array => $balance + $this->standingIn(sellerId: $sellerId, country: $balance['market']),
            array_filter($balances, fn (array $balance): bool => $this->accounts->shows($balance['market'])),
        );
    }

    /**
     * Whether a change of account holds up what a seller may ask for, as the screen they ask on says it. A seller of several balances is held up when each
     * of them is, and each balance says its own.
     *
     * @param array<string, array<string, mixed>> $balances as {@see accountsOf()} answers them
     */
    public function isHeldUp(int|string $sellerId, array $balances): bool
    {
        return AccountsPerMarket::isOn() && $balances !== []
            ? !in_array(false, array_column($balances, 'in_cooling_period'), true)
            : $this->isInCoolingPeriod(sellerId: $sellerId, country: $this->countryOfAnOldWithdrawal(sellerId: $sellerId));
    }

    /**
     * Whether the papers of a seller allow a payout: of any one of their balances, where they have several.
     *
     * @param array<string, array<string, mixed>> $balances as {@see accountsOf()} answers them
     */
    public function mayBePaidOut(int|string $sellerId, array $balances): bool
    {
        return AccountsPerMarket::isOn() && $balances !== []
            ? in_array(true, array_column($balances, 'payout_eligible'), true)
            : app(SellerVerificationService::class)->isPayoutEligible(sellerId: $sellerId, country: $this->countryOfAnOldWithdrawal(sellerId: $sellerId));
    }

    /** @return array{in_cooling_period: bool, payout_eligible: bool} */
    private function standingIn(int|string $sellerId, ?string $country): array
    {
        return [
            'in_cooling_period' => $this->isInCoolingPeriod(sellerId: $sellerId, country: $country),
            'payout_eligible' => app(SellerVerificationService::class)->isPayoutEligible(sellerId: $sellerId, country: $country),
        ];
    }

    /**
     * The smallest payout that may be asked for. The platform's own figure is an amount of its own currency, so it says nothing about a payout in another.
     */
    public function smallestPayout(int|string $sellerId, string $sellerIs = 'seller', ?string $account = null): float
    {
        $minimum = app(Policy::class)->float('payout_minimum_amount');
        $chains = LedgerChain::areKeptApart() ? $this->ledger->chainsOfSeller(sellerId: $sellerId, sellerIs: $sellerIs) : [];
        $chain = $account === null && count($chains) === 1 ? reset($chains) : ($chains[(string) $account] ?? null);
        $currency = $chain?->currency ?? $this->ledger->currencyOfSeller(sellerId: $sellerId, sellerIs: $sellerIs);

        return $this->isThePlatformsOwn(currency: $currency) ? max(0.01, $minimum) : smallestUnitOf(currencyCode: $currency);
    }

    /**
     * Create a payout request, reserving the amount against the seller's available balance.
     *
     * With `gcc.seller.accounts_per_market` on, the request says which account it is sent to, and only that market's change of account and papers hold it up.
     *
     * @param  string|null  $account  the key of the chain it is drawn from (accountsOf()), needed only by a seller who has more than one
     * @return array{ok: bool, reason?: string, request?: VendorPayoutRequest}
     */
    public function requestPayout(int|string $sellerId, float $amount, string $method = 'bank_transfer', array $methodDetails = [], string $sellerIs = 'seller', ?string $payoutCurrency = null, ?string $account = null): array
    {
        if (!Schema::hasTable('vendor_payout_requests')) {
            return ['ok' => false, 'reason' => 'payouts_unavailable'];
        }

        // The money the account is in. An account of two currencies has no one answer, and is drawn on in the store's own as it always was (E-17.2).
        $accountCurrency = $this->ledger->currencyOfSeller(sellerId: $sellerId, sellerIs: $sellerIs);
        $chain = null;

        if (LedgerChain::areKeptApart()) {
            $chains = $this->ledger->chainsOfSeller(sellerId: $sellerId, sellerIs: $sellerIs);
            $refusal = $this->whyNoChainCanBeDrawnOn(chains: $chains, account: $account, sellerId: $sellerId, sellerIs: $sellerIs);

            if ($refusal !== null) {
                return ['ok' => false, 'reason' => $refusal];
            }

            $chain = $account === null ? (reset($chains) ?: null) : $chains[$account];
            $accountCurrency = $chain?->currency ?? $accountCurrency;
        }

        $amount = $this->money->kept(amount: $amount, currency: $accountCurrency);
        if ($amount <= 0) {
            return ['ok' => false, 'reason' => 'amount_must_be_positive'];
        }

        $country = AccountsPerMarket::isOn() ? $this->countryOfTheMoney(sellerId: $sellerId, chain: $chain, currency: $accountCurrency) : null;

        if ($country === null
            ? $sellerIs === 'seller' && !app(SellerMarketScope::class)->holdsTheMarketsOfTheShop(sellerId: $sellerId)
            : !$this->accounts->shows($country)) {
            return ['ok' => false, 'reason' => 'this_action_covers_every_market_of_the_shop_and_your_account_does_not'];
        }

        if ($this->isInCoolingPeriod(sellerId: $sellerId, country: $country)) {
            return ['ok' => false, 'reason' => 'bank_details_recently_changed_payouts_are_temporarily_paused'];
        }

        // KYC gate (Phase 3, Stage A). Off unless an admin turns on `require_kyc_for_payout`, so this
        // is a no-op for every current install; when on, an unverified seller cannot withdraw. Only
        // real sellers are subject to it — admin/in-house withdrawals are not KYC-verified entities.
        if ($sellerIs === 'seller'
            && !app(SellerVerificationService::class)->isPayoutEligible(sellerId: $sellerId, country: $country)) {
            return ['ok' => false, 'reason' => 'kyc_verification_required'];
        }

        return DB::transaction(function () use ($sellerId, $sellerIs, $amount, $method, $methodDetails, $payoutCurrency, $accountCurrency, $chain, $country) {
            $this->ledger->holdWhileThisSellerIsPaid(sellerId: $sellerId, sellerIs: $sellerIs);

            // The account it is sent to is read below, so an account changed while this waited is asked about again.
            if (AccountsPerMarket::isOn() && $this->isInCoolingPeriod(sellerId: $sellerId, country: $country)) {
                return ['ok' => false, 'reason' => 'bank_details_recently_changed_payouts_are_temporarily_paused'];
            }

            // Withdrawable, not the raw available bucket: a payout already in flight is held as a
            // reserved debit, and withdrawable() nets those holds out. Read inside the transaction and
            // after the wait above, so that a second request at the same moment reads the first one's reserve.
            $withdrawable = $this->ledger->withdrawable(sellerId: $sellerId, sellerIs: $sellerIs, chain: $chain);

            if ($amount > $withdrawable) {
                return ['ok' => false, 'reason' => 'amount_exceeds_available_balance'];
            }

            // Reserve it: a debit that moves the money out of "available" into "reserved". Recording
            // it through the ledger keeps the running balance correct and the audit trail intact.
            $reserve = $this->ledger->record(
                sellerId: $sellerId,
                entryType: VendorLedgerEntry::TYPE_PAYOUT,
                debit: $amount,
                status: VendorLedgerEntry::STATUS_RESERVED,
                referenceType: self::REFERENCE_OF_A_RESERVATION,
                referenceId: 'pending-' . uniqid(),
                description: 'Reserved for payout request',
                currency: $accountCurrency,
                sellerIs: $sellerIs,
                // A reserve has no order to read, so it carries the company of the entries it draws on: the one company of this seller's
                // ledger, and none while the ledger holds more than one, because a reserve made of two companies' money names neither.
                legalEntityId: $chain === null ? $this->ledger->companyOfSeller(sellerId: $sellerId, sellerIs: $sellerIs) : $chain->company(),
            );

            // Multi-currency: the reserve stays in the currency of the account (the unit of account); we
            // additionally snapshot how much to pay in the seller's chosen currency and the rate used,
            // so the actual bank transfer amount is fixed at request time and the ledger math is untouched.
            $reservedCurrency = $reserve?->currency;
            $conversion = null;
            if ($payoutCurrency && $reservedCurrency && strtoupper($payoutCurrency) !== strtoupper($reservedCurrency)) {
                $conversion = app(ExchangeRateService::class)->convert($amount, $reservedCurrency, $payoutCurrency);
            }

            $request = VendorPayoutRequest::create($this->companyOnTheRequest(reserve: $reserve) + $this->whereItIsSent(sellerId: $sellerId, country: $country) + [
                'reference' => $this->nextReference(),
                'seller_id' => $sellerId,
                'seller_is' => $sellerIs,
                'amount' => $amount,
                'currency' => $reservedCurrency,
                'payout_currency' => $conversion['to'] ?? null,
                'payout_amount' => $conversion['amount'] ?? null,
                'exchange_rate' => $conversion['rate'] ?? null,
                'status' => VendorPayoutRequest::STATUS_REQUESTED,
                'method' => $method,
                'method_details' => $methodDetails,
                'reserve_entry_id' => $reserve?->id,
            ]);

            // A seller-initiated request had no trace of its own: the audit log only ever saw an
            // admin's later approve/pay. Recorded here rather than in the controllers so the vendor
            // panel and the seller app both produce it.
            //
            // Not behind the money-action mark the four ADMIN decisions carry: this is the seller asking, and refusing a shop its own
            // request because the platform's trail is down is a different decision from refusing to let money leave untraceably.
            app(\App\Services\AuditLogger::class)->record(
                action: 'payout.requested',
                subject: $request,
                context: ['reference' => $request->reference, 'amount' => $amount, 'method' => $method],
                country: $this->whoseMoneyItWas($request),
            );

            try {
                app(\App\Services\Analytics\Analytics::class)->payoutRequested(
                    sellerId: (int) $sellerId,
                    reference: (string) $request->reference,
                    amount: $amount,
                    method: $method,
                );
            } catch (\Throwable) {
                // A payout that cannot be described is still a payout.
            }

            return ['ok' => true, 'request' => $request];
        }, attempts: 3);
    }

    /**
     * Open a dual-control approval for a payout through the reusable engine, when the amount is large
     * enough to warrant it (spec item 83: maker-checker on large payouts).
     *
     * This is the payout workflow *using* the general engine rather than growing its own second copy
     * of approval logic. It is opt-in: with no threshold configured it opens nothing and the payout
     * follows the ordinary review path, so existing behaviour is unchanged. Above the threshold it
     * opens an ApprovalRequest requiring two approvers, and the admin actions it from the approvals
     * inbox — the maker who requested the payout cannot be one of them.
     */
    public function openApprovalIfLarge(VendorPayoutRequest $request, ?float $threshold = null, int $requiredApprovals = 2): ?\App\Models\ApprovalRequest
    {
        // The marketplace's own line, not the caller's. Two call sites read a settings key that no
        // screen ever wrote, so it was 0 on every install and dual control was off everywhere.
        $threshold ??= $this->dualControlAmount();

        // The line is an amount of the platform's own currency. Ten thousand dinars are not under a line of fifty thousand riyals, so a payout in
        // any other currency is asked about whatever its amount.
        if ($threshold <= 0 || ($this->isThePlatformsOwn(currency: $request->currency) && $request->amount < $threshold)) {
            return null;
        }

        return app(\App\Services\ApprovalEngine::class)->open(
            workflow: 'payout',
            subject: $request,
            amount: $request->amount,
            requiredApprovals: $requiredApprovals,
            requestedBy: $request->seller_id,
            requestedByType: 'seller',
            payload: ['payout_reference' => $request->reference, 'seller_id' => $request->seller_id],
            note: 'Payout ' . $request->reference . ' exceeds the dual-control threshold',
            currency: $request->currency,
        );
    }

    /** Admin moves a request forward without paying: requested -> under_review -> approved. */
    public function review(VendorPayoutRequest $request, bool $approve, int|string|null $reviewer = null, ?string $note = null): bool
    {
        return $this->sensitive->performMoneyAction(fn (): bool => DB::transaction(function () use ($request, $approve, $reviewer, $note) {
            // Lock the row and re-read status under the lock: two admins acting on the same request
            // must not both win. The caller's in-memory status is stale by the time we get here.
            $locked = VendorPayoutRequest::whereKey($request->getKey())->lockForUpdate()->first();
            if (!$locked || !in_array($locked->status, [VendorPayoutRequest::STATUS_REQUESTED, VendorPayoutRequest::STATUS_UNDER_REVIEW], true)) {
                return false;
            }

            $locked->forceFill([
                'status' => $approve ? VendorPayoutRequest::STATUS_APPROVED : VendorPayoutRequest::STATUS_UNDER_REVIEW,
                'reviewed_by' => $reviewer,
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();
            $request->setRawAttributes($locked->getAttributes(), true);

            app(\App\Services\AuditLogger::class)->record(
                action: $approve ? 'payout.approved' : 'payout.under_review',
                subject: $locked,
                context: ['reference' => $locked->reference, 'amount' => $locked->amount, 'seller_id' => $locked->seller_id],
                country: $this->whoseMoneyItWas($locked),
            );

            return true;
        }));
    }

    /**
     * Mark an approved payout paid: the reservation becomes a real paid debit.
     *
     * Only from approved — paying what nobody approved is exactly the maker-checker control.
     */
    public function markPaid(VendorPayoutRequest $request, ?string $paymentReference = null): bool
    {
        return $this->sensitive->performMoneyAction(fn (): bool => DB::transaction(function () use ($request, $paymentReference) {
            // Lock + re-assert status under the lock so markPaid and releaseReservation can never both
            // process the same APPROVED payout — that race would pay the seller AND release the funds
            // back to withdrawable, letting the same money be drawn twice.
            $locked = VendorPayoutRequest::whereKey($request->getKey())->lockForUpdate()->first();
            if (!$locked || $locked->status !== VendorPayoutRequest::STATUS_APPROVED) {
                return false;
            }

            // Enforce dual control: if a large-payout approval was opened for this request, it must be
            // fully approved (all required approvers) before any money leaves. Without this the 2-approver
            // gate would be advisory — payable through the ordinary single-review path.
            if (!$this->dualControlSatisfied($locked)) {
                return false;
            }

            if ($locked->reserve_entry_id) {
                VendorLedgerEntry::where('id', $locked->reserve_entry_id)
                    ->update(['status' => VendorLedgerEntry::STATUS_PAID, 'updated_at' => now()]);
            }

            $locked->forceFill([
                'status' => VendorPayoutRequest::STATUS_PAID,
                'paid_at' => now(),
                'payment_reference' => $paymentReference,
                'payout_entry_id' => $locked->reserve_entry_id,
            ])->save();
            $request->setRawAttributes($locked->getAttributes(), true);

            app(\App\Services\AuditLogger::class)->record(
                action: 'payout.paid',
                subject: $locked,
                context: ['reference' => $locked->reference, 'amount' => $locked->amount, 'payment_reference' => $paymentReference],
                country: $this->whoseMoneyItWas($locked),
            );

            return true;
        }));
    }

    /**
     * A transfer the bank sent back.
     *
     * `STATUS_FAILED` existed on the model and the payout screen coloured its badge, and nothing in
     * the application ever set it — only bulk jobs, automation actions and webhook deliveries used
     * that constant. So a bounced transfer had no status to move to: the payout sat marked PAID with
     * money the seller never received, and the only trace was a bank statement nobody reconciled
     * against it.
     *
     * The reservation goes back to available, because a failed transfer means the money never left.
     * The seller can request again, or an admin can re-issue it with `reissue()`.
     */
    public function markFailed(VendorPayoutRequest $request, ?string $reason = null): bool
    {
        return $this->sensitive->performMoneyAction(fn (): bool => DB::transaction(function () use ($request, $reason) {
            $locked = VendorPayoutRequest::whereKey($request->getKey())->lockForUpdate()->first();

            // Payable states and paid ones both. A bank bounce arrives days after the payment was
            // recorded, which is exactly the case the old status set had no answer for.
            if (!$locked || !in_array($locked->status, [
                VendorPayoutRequest::STATUS_APPROVED,
                VendorPayoutRequest::STATUS_PROCESSING,
                VendorPayoutRequest::STATUS_PAID,
            ], true)) {
                return false;
            }

            if ($locked->reserve_entry_id) {
                // A credit, not a status flip on the debit: the reservation is a debit entry, and
                // relabelling it would leave the ledger without a line saying the money came back.
                // Same shape as releaseReservation, for the same reason — the history is not
                // rewritten, it is added to.
                VendorLedgerEntry::where('id', $locked->reserve_entry_id)
                    ->update(['status' => VendorLedgerEntry::STATUS_PAID, 'updated_at' => now()]);

                $this->ledger->record(
                    sellerId: $locked->seller_id,
                    entryType: VendorLedgerEntry::TYPE_MANUAL_ADJUSTMENT,
                    credit: $locked->amount,
                    status: VendorLedgerEntry::STATUS_AVAILABLE,
                    referenceType: self::REFERENCE_OF_A_FAILED_TRANSFER,
                    referenceId: $locked->id,
                    description: 'Transfer failed for payout ' . $locked->reference,
                    // In the money it was held in, which the request copied from its reservation.
                    currency: $locked->currency,
                    sellerIs: $locked->seller_is,
                    // Money that never left comes back to the company it was held out of: the reservation's own company, not a fresh lookup.
                    legalEntityId: $this->ledger->companyOfEntry(entryId: $locked->reserve_entry_id),
                );
            }

            $locked->forceFill([
                'status' => VendorPayoutRequest::STATUS_FAILED,
                'paid_at' => null,
                'payout_entry_id' => null,
                'review_note' => trim(($locked->review_note ? $locked->review_note . "\n" : '') . ($reason ?: 'Transfer failed')),
            ])->save();
            $request->setRawAttributes($locked->getAttributes(), true);

            app(\App\Services\AuditLogger::class)->record(
                action: 'payout.failed',
                subject: $locked,
                before: ['status' => $request->getOriginal('status')],
                after: ['status' => VendorPayoutRequest::STATUS_FAILED],
                context: ['reference' => $locked->reference, 'amount' => $locked->amount, 'reason' => $reason],
                country: $this->whoseMoneyItWas($locked),
            );

            return true;
        }));
    }

    /**
     * Send a failed payout again.
     *
     * A fresh request rather than a resurrection of the old one: the reservation was released when
     * it failed, so the money has to be reserved again, and a payout row whose history says
     * requested → paid → failed → paid is a row nobody can audit. The new request names the one it
     * replaces.
     *
     * @return array{ok: bool, reason?: string, request?: VendorPayoutRequest}
     */
    public function reissue(VendorPayoutRequest $failed): array
    {
        if ($failed->status !== VendorPayoutRequest::STATUS_FAILED) {
            return ['ok' => false, 'reason' => 'only_a_failed_payout_can_be_sent_again'];
        }

        $result = $this->requestPayout(
            sellerId: $failed->seller_id,
            amount: (float) $failed->amount,
            method: $failed->method ?: 'bank_transfer',
            methodDetails: (array) $failed->method_details,
            sellerIs: $failed->seller_is ?: 'seller',
            payoutCurrency: $failed->currency,
            account: $this->accountOfAPayout($failed),
        );

        if ($result['ok'] ?? false) {
            $result['request']->forceFill([
                'review_note' => 'Re-issued after ' . $failed->reference . ' failed',
            ])->save();

            app(\App\Services\AuditLogger::class)->record(
                action: 'payout.reissued',
                subject: $result['request'],
                context: ['replaces' => $failed->reference, 'amount' => $failed->amount],
                country: $this->whoseMoneyItWas($failed),
            );
        }

        return $result;
    }

    /**
     * Reject or fail a request, releasing the reservation back to available.
     *
     * The release is a credit rather than a deletion, so the ledger still shows that a payout was
     * requested and did not go through — the history is not rewritten.
     */
    public function releaseReservation(VendorPayoutRequest $request, string $toStatus = VendorPayoutRequest::STATUS_REJECTED, ?string $note = null): bool
    {
        return $this->sensitive->performMoneyAction(fn (): bool => DB::transaction(function () use ($request, $toStatus, $note) {
            // Lock + re-assert isOpen() under the lock (see markPaid): a payout being paid concurrently
            // must not also be released, or the reserved money would be handed back after payment.
            $locked = VendorPayoutRequest::whereKey($request->getKey())->lockForUpdate()->first();
            if (!$locked || !$locked->isOpen()) {
                return false;
            }

            if ($locked->reserve_entry_id) {
                // Void the reservation so it no longer counts against "reserved"...
                VendorLedgerEntry::where('id', $locked->reserve_entry_id)
                    ->update(['status' => VendorLedgerEntry::STATUS_PAID, 'updated_at' => now()]);

                // ...and put the money back as available.
                $this->ledger->record(
                    sellerId: $locked->seller_id,
                    entryType: VendorLedgerEntry::TYPE_MANUAL_ADJUSTMENT,
                    credit: $locked->amount,
                    status: VendorLedgerEntry::STATUS_AVAILABLE,
                    referenceType: self::REFERENCE_OF_A_RELEASE,
                    referenceId: $locked->id,
                    description: 'Released reservation for ' . $toStatus . ' payout ' . $locked->reference,
                    // In the money it was held in, which the request copied from its reservation.
                    currency: $locked->currency,
                    sellerIs: $locked->seller_is,
                    // A released reservation goes back to the company it was held out of: the reservation's own company.
                    legalEntityId: $this->ledger->companyOfEntry(entryId: $locked->reserve_entry_id),
                );
            }

            $before = $locked->getOriginal('status');

            $locked->forceFill([
                'status' => $toStatus,
                'review_note' => $note ?? $locked->review_note,
            ])->save();
            $request->setRawAttributes($locked->getAttributes(), true);

            // The one payout decision that left NO line (G-14). Approve, pay, fail and re-issue each recorded themselves; a payout
            // REJECTED from the panel -- which is this method's own default, and the action the reject button calls -- changed the row and
            // handed the reserved money back with nothing in the trail to say who decided it or why.
            app(\App\Services\AuditLogger::class)->record(
                action: 'payout.released',
                subject: $locked,
                before: ['status' => $before],
                after: ['status' => $toStatus],
                context: array_filter([
                    'reference' => $locked->reference,
                    'amount' => $locked->amount,
                    'note' => $note,
                ], static fn (mixed $value): bool => $value !== null && $value !== ''),
                country: $this->whoseMoneyItWas($locked),
            );

            return true;
        }));
    }

    /**
     * Log a bank-detail change and open the cooling window.
     *
     * Called from wherever seller bank details are updated. The before/after snapshot is what a
     * fraud review reads to see exactly what the account was redirected from and to.
     *
     * @param  string|null  $country  the one market whose account it is, or null for the account of every market
     */
    public function recordBankChange(int|string $sellerId, ?array $previous, ?array $current, int|string|null $changedBy = null, ?string $changedByType = null, ?string $ip = null, ?string $country = null): ?VendorBankChangeLog
    {
        if (!Schema::hasTable('vendor_bank_change_logs')) {
            return null;
        }

        $log = VendorBankChangeLog::create([
            'seller_id' => $sellerId,
            'previous' => $previous,
            'current' => $current,
            'cooling_until' => now()->addHours($this->bankChangeFreezeHours()),
            'changed_by' => $changedBy,
            'changed_by_type' => $changedByType,
            'ip_address' => $ip,
        ] + (AccountsPerMarket::areToldApartIn(AccountsPerMarket::CHANGES) ? [AccountsPerMarket::COLUMN => $country] : []));

        app(\App\Services\AuditLogger::class)->record(
            action: 'seller.bank_details_changed',
            subject: ['type' => 'seller', 'id' => $sellerId],
            before: $previous,
            after: $current,
            context: ['cooling_until' => $log->cooling_until?->toDateTimeString()],
            country: $country ?? $this->marketOfTheShop($sellerId),
        );

        return $log;
    }

    /**
     * Has the large-payout dual-control gate been satisfied for this request?
     *
     * True when no approval was opened (small payout / feature off — the ordinary single review path
     * governs), or when the opened approval reached its required approver count. False only while a
     * dual-control approval is still pending or was rejected — blocking payment until it clears.
     */
    public function dualControlSatisfied(VendorPayoutRequest $request): bool
    {
        if (!Schema::hasTable('approval_requests')) {
            return true;
        }

        $approval = \App\Models\ApprovalRequest::where([
            'workflow' => 'payout',
            'subject_type' => VendorPayoutRequest::class,
            'subject_id' => $request->id,
        ])->latest('id')->first();

        if (!$approval) {
            return true;
        }

        return $approval->status === \App\Models\ApprovalRequest::STATUS_APPROVED;
    }

    /**
     * Is this seller inside a bank-change cooling window right now? Asked of one market, the account of another one does not count. Asked of none, because
     * nobody can say whose money it is, each does.
     */
    public function isInCoolingPeriod(int|string $sellerId, ?string $country = null): bool
    {
        if (!Schema::hasTable('vendor_bank_change_logs')) {
            return false;
        }

        return VendorBankChangeLog::where('seller_id', $sellerId)
            ->where('cooling_until', '>', now())
            ->when(
                $country !== null && AccountsPerMarket::areToldApartIn(AccountsPerMarket::CHANGES),
                static fn (Builder $changes): Builder => $changes->where(static fn (Builder $ofIt): Builder => $ofIt->whereNull(AccountsPerMarket::COLUMN)->orWhere(AccountsPerMarket::COLUMN, $country)),
            )
            ->exists();
    }

    /**
     * Why the old way of withdrawing, which knows one wallet and names no balance, is closed to a seller, in the reader's words, or null while it is open. Somebody owed by two
     * companies, or in two currencies, asks for a payout instead, which says whose money it takes.
     */
    public function whyTheOldWithdrawalIsClosed(int|string $sellerId): ?string
    {
        if (!LedgerChain::areKeptApart()) {
            return null;
        }

        return count($this->ledger->chainsOfSeller(sellerId: $sellerId)) > 1 || $this->ledger->currenciesNamedInError(sellerId: $sellerId) !== []
            ? translate('this_account_holds_more_than_one_balance_so_ask_for_a_payout_from_one_of_them')
            : null;
    }

    /**
     * Why a payout can be drawn from none of these chains, or null when it can be: more than one and none named, one named that is not there, or books in
     * which a currency stands that the shop never sold in, so that no chain of it says what it holds.
     *
     * @param array<string, LedgerChain> $chains
     */
    private function whyNoChainCanBeDrawnOn(array $chains, ?string $account, int|string $sellerId, string $sellerIs): ?string
    {
        return match (true) {
            $this->ledger->currenciesNamedInError(sellerId: $sellerId, sellerIs: $sellerIs) !== [] => 'the_platform_has_to_check_this_account_before_it_can_be_paid_out',
            $account === null && count($chains) > 1 => 'choose_the_balance_to_be_paid_from',
            $account !== null && !isset($chains[$account]) => 'choose_the_balance_to_be_paid_from',
            default => null,
        };
    }

    /**
     * The country whose company owes a seller this money (K-V2): the company's own, else the one market the shop is granted, else, for money of the platform's
     * own currency, the default store's. Null where a shop of several markets keeps one account nobody has told apart.
     */
    private function countryOfTheMoney(int|string $sellerId, ?LedgerChain $chain, ?string $currency): ?string
    {
        $company = $chain?->company() === null ? null : $this->companies->byId($chain->company());

        if ($company !== null) {
            return $company->country;
        }

        $granted = array_unique(array_map(StorefrontCountry::of(...), app(SellerMarketScope::class)->marketsGrantedToShop(sellerId: $sellerId) ?? []));

        return match (true) {
            count($granted) === 1 => reset($granted),
            $this->isThePlatformsOwn(currency: $currency) && ($chain !== null || $granted === []) => StorefrontCountry::of(StorefrontResolver::fromConfig()->defaultCountry()),
            default => null,
        };
    }

    /** The market the old way of withdrawing takes its money from, and null while no market is told apart from another. */
    public function countryOfAnOldWithdrawal(int|string $sellerId): ?string
    {
        return AccountsPerMarket::isOn() ? $this->countryTheWalletIsPaidFrom(sellerId: $sellerId) : null;
    }

    /** The country whose company pays what the shop's one wallet holds, and null where a shop of several markets keeps one account nobody has told apart. */
    public function countryTheWalletIsPaidFrom(int|string $sellerId): ?string
    {
        $chains = LedgerChain::areKeptApart() ? $this->ledger->chainsOfSeller(sellerId: $sellerId) : [];

        return $this->countryOfTheMoney(sellerId: $sellerId, chain: reset($chains) ?: null, currency: $this->ledger->currencyOfSeller(sellerId: $sellerId));
    }

    /**
     * What a payout says of the account it is sent to: the account as it stands when it is asked for, so that a change made afterwards does not send it
     * elsewhere. While accounts name no market a request says what it was given, as it always did.
     *
     * @return array<string, mixed>
     */
    private function whereItIsSent(int|string $sellerId, ?string $country): array
    {
        if (!AccountsPerMarket::areToldApartIn(AccountsPerMarket::PAYOUTS)) {
            return [];
        }

        $destination = $this->destinations->of(sellerId: $sellerId, country: $country);

        return [AccountsPerMarket::COLUMN => $country] + ($destination === null ? [] : ['method_details' => $destination]);
    }

    /** The chain a payout was drawn from, for the one sent again in its place. */
    private function accountOfAPayout(VendorPayoutRequest $payout): ?string
    {
        $reserve = LedgerChain::areKeptApart() && $payout->reserve_entry_id ? VendorLedgerEntry::find($payout->reserve_entry_id) : null;

        return $reserve === null ? null : $this->ledger->chainOf($reserve)->key();
    }

    /** @return array<string, int|null> the company whose money a payout takes, where the table has a column for it */
    private function companyOnTheRequest(?VendorLedgerEntry $reserve): array
    {
        return Schema::hasColumn('vendor_payout_requests', LedgerChain::ENTITY_COLUMN)
            ? [LedgerChain::ENTITY_COLUMN => $this->ledger->companyOfEntry(entryId: $reserve?->id)]
            : [];
    }

    private function isThePlatformsOwn(?string $currency): bool
    {
        $code = $this->ledger->currencyCode(label: $currency);

        return $code === '' || $code === $this->ledger->currencyCode(label: $this->ledger->baseCurrency());
    }

    /**
     * Whether whoever is asking may take back a request for money: one of the shop's whole balance is for somebody who holds every market of the shop, and
     * one that is paid into the account of a market is for somebody who holds that market.
     */
    public function mayBeCancelledByThem(VendorPayoutRequest $payout): bool
    {
        if (app(SellerMarketScope::class)->holdsTheMarketsOfTheShop(sellerId: $payout->seller_id)) {
            return true;
        }

        $country = AccountsPerMarket::areToldApartIn(AccountsPerMarket::PAYOUTS) ? $payout->getAttribute(AccountsPerMarket::COLUMN) : null;

        return $country !== null && $this->accounts->mayChange($country);
    }

    /** The market a payout's money belongs to: the country of the company it was taken from, and the shop's own market where it names none. */
    private function whoseMoneyItWas(VendorPayoutRequest $payout): ?string
    {
        $company = $payout->getAttribute(LedgerChain::ENTITY_COLUMN);

        return ($company === null ? null : $this->companies->byId($company)?->country) ?? $this->marketOfTheShop($payout->seller_id);
    }

    /**
     * The one market the SHOP was granted (G-14).
     *
     * `SellerMarketScope::soleMarketOfShop()`'s rule and not a second one -- a shop granted several markets, or none, belongs to no single
     * one and is filed under none rather than under the first found, which is the same rule the platform monitor reads. A payout names no
     * order, so where it names no company either the shop is the only thing it has to say which market's money left.
     */
    private function marketOfTheShop(int|string|null $sellerId): ?string
    {
        return $sellerId === null ? null : app(SellerMarketScope::class)->soleMarketOfShop(sellerId: $sellerId);
    }

    private function nextReference(): string
    {
        do {
            $reference = 'PO-' . now()->format('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        } while (VendorPayoutRequest::where('reference', $reference)->exists());

        return $reference;
    }
    /** Above this amount a payout needs a second approver. Zero switches dual control off. */
    public function dualControlAmount(): float
    {
        return app(Policy::class)->float('payout_dual_control_amount');
    }

    /**
     * How long payouts are frozen after a seller changes where the money goes.
     *
     * The platform's anti-account-takeover hold, and the number a risk team retunes the week after
     * an incident — so it is a setting rather than the class constant it used to be.
     */
    public function bankChangeFreezeHours(): int
    {
        return app(Policy::class)->int('payout_bank_change_freeze_hours');
    }

}
