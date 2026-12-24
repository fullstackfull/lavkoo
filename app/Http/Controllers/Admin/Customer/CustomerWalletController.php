<?php

namespace App\Http\Controllers\Admin\Customer;

use App\Enums\PagedList;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Contracts\Repositories\AddFundBonusCategoriesRepositoryInterface;
use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\WalletTransactionRepositoryInterface;
use App\Enums\LedgerActor;
use App\Enums\Wallet\MarketBalanceKind;
use App\Events\AddFundToWalletEvent;
use App\Exports\CustomerTransactionsExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\AddFundBonusCategoriesDeleteRequest;
use App\Http\Requests\Admin\AddFundBonusCategoriesUpdateRequest;
use App\Http\Requests\Admin\AddFundRequest;
use App\Http\Requests\Admin\BonusSetupRequest;
use App\Models\WalletTransaction;
use App\Services\AuditLogger;
use App\Services\CustomerWalletService;
use App\Services\Staff\SensitiveAdminAction;
use App\Services\Staff\StaffCustomerPickers;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Storefront\MarketOfASettingsRow;
use App\Services\Wallet\MarketBalanceReader;
use App\Services\Wallet\MarketsOfAHandMadeCredit;
use App\Traits\PaginatorTrait;
use Carbon\Carbon;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Services\Customer\CustomerWalletWriter;

class CustomerWalletController extends BaseController
{
    use PaginatorTrait;

    private const BONUSES = 'add_fund_bonus_categories';

    public function __construct(
        private readonly CustomerRepositoryInterface               $customerRepo,
        private readonly BusinessSettingRepositoryInterface        $businessSettingRepo,
        private readonly WalletTransactionRepositoryInterface      $walletTransactionRepo,
        private readonly AddFundBonusCategoriesRepositoryInterface $addFundBonusCategoriesRepo,
        private readonly SensitiveAdminAction                      $sensitive,
        private readonly AuditLogger                               $audit,
        private readonly StaffCustomerPickers                      $customerPickers,
        private readonly MarketsOfAHandMadeCredit                  $creditMarkets,
    )
    {
        // A restricted employee reads this customer's ledger narrowed to their own markets, and is refused an action with no rule
        // (A2-V1). Registered here rather than on the route so it runs after the sign-in check and the module permission.
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View
    {
        $from = null;
        $to = null;

        // `?date[]=x` hands the request an ARRAY, which explode() rejects outright, and a half-typed
        // range leaves the second end undefined at Carbon — either one takes the whole report down.
        // A range that cannot be read is simply not applied.
        $range = $request->query('date');
        $dates = is_string($range) ? explode(' - ', $range) : [];
        $isReadableRange = count($dates) === 2
            && Carbon::canBeCreatedFromFormat(date: $dates[0], format: 'd M Y')
            && Carbon::canBeCreatedFromFormat(date: $dates[1], format: 'd M Y');

        if ($isReadableRange) {
            $from = Carbon::createFromFormat('d M Y', $dates[0])->startOfDay();
            $to = Carbon::createFromFormat('d M Y', $dates[1])->endOfDay();
        }
        $customerStatus = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'wallet_status'])['value'];
        $filters = [
            'to' => $to,
            'from' => $from,
            'transaction_type' => $request['transaction_type'] ?? 'all',
            'customer_id' => $request['customer_id'],
        ];

        $data = $this->walletTransactionRepo->getListWhereSelect(filters: $filters, dataLimit: 'all');
        $transactions = $this->walletTransactionRepo->getListWhere(searchValue: requestString('searchValue') ?: null, filters: $filters, relations: ['user'], dataLimit: PagedList::sizeOrTheShopsDefault());
        $customer = "all";
        if (isset($request['customer_id']) && $request['customer_id'] != 'all' && !is_null($request['customer_id']) && $request->has('customer_id')) {
            $customer = $this->customerRepo->getFirstWhere(params: ['id' => $request['customer_id']]);
        }
        $everyCustomer = $this->customerRepo->getCustomerNameList(request: $request, dataLimit: 'all')
            ->filter(function ($customer) {
                return $customer['id'] != 0;
            })
            ->values();
        $customers = $this->customerPickers->keepThoseOf(request: $request, customers: $everyCustomer, list: WalletTransaction::class)->toArray();

        $sidebarCustomers = $customers;
        array_unshift($customers, ['id' => 'all', 'text' => translate('All_Customer')]);

        // The range the report was actually drawn for, so the picker echoes what was applied
        // rather than re-reading the raw query — which is where the array reached htmlspecialchars().
        $dateRange = $isReadableRange ? $range : '';
        $creditMarkets = $this->creditMarkets->offeredTo(admin: auth('admin')->user());

        return view('admin-views.customer.wallet.report', compact('data', 'transactions', 'customerStatus', 'customer','customers','sidebarCustomers','dateRange','creditMarkets'));
    }

    public function addFund(AddFundRequest $request, CustomerWalletService $customerWalletService): JsonResponse
    {
        // G-14: the credit records itself. The LEDGER has always had the movement and its origin; the TRAIL said nothing, so it did not
        // say which administrator put money into a customer's wallet by hand, or why. Written inside the transaction that credits the
        // wallet, so a credit that is rolled back takes its line with it; whether a line that cannot be written may STOP the credit is the
        // operator's choice, which `performMoneyAction()` carries.
        $market = $this->creditMarkets->marketOf(chosen: $request['market']);
        $walletTransaction = $this->sensitive->performMoneyAction(fn (): bool|object => DB::transaction(function () use ($request, $market): bool|object {
            // The amount is in the money of the wallet it goes into, so it is counted in the market that wallet belongs to.
            $credit = withinTheMarketOf(market: $market, callback: static fn (): bool|object => CustomerWalletWriter::record(
                customerId: $request['customer_id'],
                amount: $request['amount'],
                transactionType: 'add_fund_by_admin',
                reference: ($request['reference'] ?? 'add_fund_by_admin'),
                origin: LedgerOrigin::by(actor: LedgerActor::Admin, market: $market)));

            if (is_object($credit)) {
                $this->recordTheCredit(credit: $credit, reference: $request['reference'] ?? null);
            }

            return $credit;
        }));

        if ($walletTransaction) {
            $customer = $this->customerRepo->getFirstWhere(params: ['id' => $request['customer_id']]);
            withinTheMarketOf(market: $market, callback: static fn (): bool => $customerWalletService->sendPushNotificationMessage(request: $request, customer: $customer));
            $data = [
                'walletTransaction' => $walletTransaction,
                'userName' => $customer['f_name'],
                'userType' => 'customer',
                'templateName' => 'add-fund-to-wallet',
                'subject' => translate('add_fund_to_wallet'),
                'title' => translate('add_fund_to_wallet'),
            ];
            event(new AddFundToWalletEvent(email: $customer['email'], data: $data));
            return response()->json(['message' => translate('transaction_successful')], 200);
        }

        return response()->json(['errors' => [
            'message' => translate('failed_to_create_transaction')
        ]], 200);
    }

    /**
     * The audit line of one hand-made wallet credit: who credited whom, how much, why, and in which market (G-14).
     *
     * The market is the one the wallet row was written with: the country the administrator chose, or the default storefront's while there is
     * one balance and nobody is asked ({@see MarketsOfAHandMadeCredit}). A row that carries none, with storefronts off or before the ledger
     * has the column, names nothing here and the line falls back to what the request serves, as every line does.
     *
     * `before` and `after` are the customer's balance around this credit: `after` is read once after the write, and `before` is that
     * figure less what this row actually moved, so the two cannot disagree with each other. Neither is a figure the credit was DECIDED
     * from -- the balance a debit is judged against is read under the customer's own lock inside the writer, and this is a note about a
     * credit, which no balance can refuse.
     */
    private function recordTheCredit(object $credit, ?string $reference): void
    {
        $customer = $this->customerRepo->getFirstWhere(params: ['id' => $credit->user_id]);
        $moved = (float) $credit->credit + (float) $credit->admin_bonus;
        $market = (string) ($credit->{MarketBalanceKind::MARKET_COLUMN} ?? '') ?: null;
        $after = (float) app(MarketBalanceReader::class)->wallet($customer, $market);

        $this->audit->record(
            action: 'customer.wallet_credited_by_hand',
            subject: ['type' => 'customer', 'id' => $credit->user_id],
            before: ['wallet_balance' => $after - $moved],
            after: ['wallet_balance' => $after],
            context: array_filter([
                'wallet_transaction_id' => $credit->transaction_id,
                'amount' => (float) $credit->credit,
                'bonus' => (float) $credit->admin_bonus,
                'reference' => $reference,
            ], static fn (mixed $value): bool => $value !== null && $value !== ''),
            country: $market,
        );
    }

    public function exportList(Request $request): BinaryFileResponse
    {
        $filters = [
            'to' => $request['to'],
            'from' => $request['from'],
            'transaction_type' => $request['transaction_type'],
            'customer_id' => $request['customer_id'],
        ];
        $summary = $this->walletTransactionRepo->getListWhereSelect(filters: $filters, dataLimit: 'all');
        $transactions = $this->walletTransactionRepo->getListWhere(filters: $filters, dataLimit: 'all');
        $data = [
            'type' => 'wallet',
            'transactions' => $transactions,
            'credit' => $summary[0]->total_credit,
            'debit' => $summary[0]->total_debit,
            'balance' => $summary[0]->total_credit - $summary[0]->total_debit,
            'transaction_type' => $request['transaction_type'],
            'to' => $request['to'],
            'from' => $request['from'],
            'customer' => $request['customer_id']
                ? $this->customerPickers->keepOneOf(
                    request: $request,
                    customer: $this->customerRepo->getFirstWhere(params: ['id' => $request['customer_id']]),
                    list: WalletTransaction::class,
                )
                : "all_customers",
        ];
        return Excel::download(new CustomerTransactionsExport($data), 'Wallet-Transactions-Report.xlsx');
    }

    public function getBonusSetupView(Request $request): View
    {
        $this->addFundBonusCategoriesRepo->updatePastDateStatus();
        $data = $this->addFundBonusCategoriesRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('search') ?: null,
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );
        return view('admin-views.customer.wallet.wallet-bonus-setup', compact('data'));
    }

    public function addBonusSetup(BonusSetupRequest $request): JsonResponse
    {
        $markets = app(MarketOfASettingsRow::class);
        $market = $markets->namedIn(request: $request, table: self::BONUSES);
        $data = $markets->inMoneyOf(market: $market, callback: static fn (): array => [
            'title' => $request['title'],
            'description' => $request['description'],
            'bonus_type' => $request['bonus_type'],
            'bonus_amount' => $request['bonus_type'] == 'fixed' ? currencyConverter($request['bonus_amount']) : $request['bonus_amount'],
            'min_add_money_amount' => currencyConverter($request['min_add_money_amount']),
            'max_bonus_amount' => currencyConverter($request['max_bonus_amount']),
            'start_date_time' => $request['start_date_time'],
            'end_date_time' => $request['end_date_time'] ?? now()->addDay(7),
            'created_at' => now(),
        ]) + $markets->attributesFrom(request: $request, table: self::BONUSES);
        $this->addFundBonusCategoriesRepo->add(data: $data);
        return response()->json(['message' => translate('wallet_Bonus_added_Successfully')]);
    }

    public function updateStatus(AddFundBonusCategoriesUpdateRequest $request): JsonResponse|RedirectResponse
    {
        $this->addFundBonusCategoriesRepo->update(id: $request['id'], data: ['is_active' => $request->get('status', 0)]);
        return response()->json(['message' => translate('Wallet_bonus_status_updated_successfully')]);
    }

    public function deleteBonus(AddFundBonusCategoriesDeleteRequest $request): JsonResponse|RedirectResponse
    {
        $this->addFundBonusCategoriesRepo->delete(params: ['id' => $request['id']]);
        if ($request->ajax()) {
            return response()->json([
                'status' => 1,
                'message' => translate('bonus_removed_Successfully'),
            ]);
        }
        ToastMagic::success(translate('bonus_removed_Successfully'));
        return back();
    }

    public function getUpdateView(Request $request): View
    {
        $data = $this->addFundBonusCategoriesRepo->getFirstWhere(params: ['id' => $request['id']]);
        return view('admin-views.customer.wallet.wallet-bonus-edit', compact('data'));
    }

    public function update(BonusSetupRequest $request): JsonResponse
    {
        $bonus = $this->addFundBonusCategoriesRepo->getFirstWhere(params: ['id' => $request['id']]);
        $markets = app(MarketOfASettingsRow::class);
        $data = $bonus === null ? [] : $markets->inMoneyOf(market: $markets->of(row: $bonus), callback: static fn (): array => [
            'title' => $request['title'],
            'description' => $request['description'],
            'bonus_type' => $request['bonus_type'],
            'bonus_amount' => $request['bonus_type'] == 'fixed' ? currencyConverter($request['bonus_amount']) : $request['bonus_amount'],
            'min_add_money_amount' => currencyConverter($request['min_add_money_amount']),
            'max_bonus_amount' => currencyConverter($request['max_bonus_amount']),
            'start_date_time' => $request['start_date_time'],
            'end_date_time' => $request['end_date_time'],
        ]);
        $this->addFundBonusCategoriesRepo->update(id: $request['id'], data: $data);
        return response()->json(['message' => translate('wallet_Bonus_updated_Successfully')]);
    }

}
