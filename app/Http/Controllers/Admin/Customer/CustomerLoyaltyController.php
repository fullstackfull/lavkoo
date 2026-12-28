<?php

namespace App\Http\Controllers\Admin\Customer;

use App\Enums\PagedList;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\LoyaltyPointTransactionRepositoryInterface;
use App\Exports\CustomerTransactionsExport;
use App\Http\Controllers\BaseController;
use App\Services\Customer\DaysOfALedger;
use App\Services\Customer\PointsOnStrings;
use App\Services\Loyalty\CustomersWhosePointsAreBelowZero;
use App\Models\LoyaltyPointTransaction;
use App\Services\Staff\PickerChoices;
use App\Services\Staff\StaffCustomerPickers;
use App\Traits\PaginatorTrait;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CustomerLoyaltyController extends BaseController
{
    use PaginatorTrait;

    public function __construct(
        private readonly PickerChoices $pickerChoices,
        private readonly CustomerRepositoryInterface                    $customerRepo,
        private readonly LoyaltyPointTransactionRepositoryInterface     $loyaltyPointTransactionRepo,
        private readonly CustomersWhosePointsAreBelowZero               $customersWhosePointsAreBelowZero,
        private readonly StaffCustomerPickers                           $customerPickers,
        private readonly PointsOnStrings                                $pointsOnStrings,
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
        $range = DaysOfALedger::askedIn(request: $request);
        $filters = [
            'from' => $range['from'] ?? null,
            'to' => $range['to'] ?? null,
            'transaction_type' => $request->transaction_type,
            'customer_id' => $request->customer_id,
        ];
        $points = $this->pointsOnStrings->of(filters: $filters);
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
        $customers = $this->pickerChoices->customers(request: $request, list: LoyaltyPointTransaction::class, chosen: $request['customer_id'], everybody: ['id' => 'all', 'text' => translate('All_Customer')]);
        // The range the report was actually drawn for, so the picker echoes what was applied.
        $dateRange = $range['asked'] ?? '';
        $customersBelowZero = $this->customersWhosePointsAreBelowZero->report();

        return view('admin-views.customer.loyalty.report', compact('points', 'transactions', 'customer','customers','dateRange', 'customersBelowZero'));
    }

    public function exportList(Request $request): BinaryFileResponse
    {
        // The report names its days in one field, `date`; an address kept from before names them in two.
        $range = DaysOfALedger::askedIn(request: $request) ?? ['from' => $request['from'], 'to' => $request['to']];
        $filters = [
            'to' => $range['to'],
            'from' => $range['from'],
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
            'to' => $range['to'],
            'from' => $range['from'],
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
