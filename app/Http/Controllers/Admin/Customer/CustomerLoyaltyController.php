<?php

namespace App\Http\Controllers\Admin\Customer;

use App\Enums\PagedList;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\LoyaltyPointTransactionRepositoryInterface;
use App\Exports\CustomerTransactionsExport;
use App\Http\Controllers\BaseController;
use App\Services\Loyalty\CustomersWhosePointsAreBelowZero;
use App\Models\LoyaltyPointTransaction;
use App\Services\Staff\StaffCustomerPickers;
use App\Traits\PaginatorTrait;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CustomerLoyaltyController extends BaseController
{
    use PaginatorTrait;

    public function __construct(
        private readonly CustomerRepositoryInterface                    $customerRepo,
        private readonly LoyaltyPointTransactionRepositoryInterface     $loyaltyPointTransactionRepo,
        private readonly CustomersWhosePointsAreBelowZero               $customersWhosePointsAreBelowZero,
        private readonly StaffCustomerPickers                           $customerPickers,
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
        $filters = [
            'from' => $from,
            'to' => $to,
            'transaction_type' => $request->transaction_type,
            'customer_id' => $request->customer_id,
        ];
        $data = $this->loyaltyPointTransactionRepo->getListWhereSelect(filters: $filters, dataLimit: 'all');
        $transactions = $this->loyaltyPointTransactionRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: $filters,
            relations: ['user'],
            dataLimit: PagedList::sizeOrTheShopsDefault()
        );
        $customer = "all";
        if (isset($request['customer_id']) && $request['customer_id'] != 'all' && !is_null($request['customer_id']) && $request->has('customer_id')) {
            $customer = $this->customerRepo->getFirstWhere(params: ['id' => $request['customer_id']]);
        }
        $everyCustomer = $this->customerRepo->getCustomerNameList(request: $request, dataLimit: 'all')->filter(function ($customer) {
                return $customer['id'] != 0;
            })->values();
        $customers = $this->customerPickers->keepThoseOf(request: $request, customers: $everyCustomer, list: LoyaltyPointTransaction::class)->toArray();
        array_unshift($customers, ['id' => 'all', 'text' => translate('All_Customer')]);
        // The range the report was actually drawn for, so the picker echoes what was applied
        // rather than re-reading the raw query — which is where the array reached htmlspecialchars().
        $dateRange = $isReadableRange ? $range : '';
        $customersBelowZero = $this->customersWhosePointsAreBelowZero->report();

        return view('admin-views.customer.loyalty.report', compact('data', 'transactions', 'customer','customers','dateRange', 'customersBelowZero'));
    }

    public function exportList(Request $request): BinaryFileResponse
    {
        $filters = [
            'to' => $request['to'],
            'from' => $request['from'],
            'transaction_type' => $request['transaction_type'],
            'customer_id' => $request['customer_id'],
        ];
        $summary = $this->loyaltyPointTransactionRepo->getListWhereSelect(filters:$filters, dataLimit:'all');
        $transactions = $this->loyaltyPointTransactionRepo->getListWhere(orderBy: ['id'=>'desc'], filters:$filters, dataLimit:'all');
        $data = [
            'type'=>'loyalty',
            'transactions'=> $transactions,
            'credit' => $summary[0]->total_credit,
            'debit' => $summary[0]->total_debit,
            'balance' => $summary[0]->total_credit - $summary[0]->total_debit,
            'transaction_type' =>$request['transaction_type'],
            'to' => $request['to'],
            'from' => $request['from'],
            'customer' => $request['customer_id']
                ? $this->customerPickers->keepOneOf(
                    request: $request,
                    customer: $this->customerRepo->getFirstWhere(params: ['id' => $request['customer_id']]),
                    list: LoyaltyPointTransaction::class,
                )
                : "all_customers",
        ];
        return Excel::download(new CustomerTransactionsExport($data), 'Loyalty-Transactions-Report.xlsx');
    }

}
