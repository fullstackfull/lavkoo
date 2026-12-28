<?php

namespace App\Http\Controllers\Vendor;

use App\Contracts\Repositories\VendorWithdrawMethodInfoRepositoryInterface;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Contracts\Repositories\VendorWalletRepositoryInterface;
use App\Contracts\Repositories\WithdrawalMethodRepositoryInterface;
use App\Contracts\Repositories\WithdrawRequestRepositoryInterface;
use App\Enums\PagedList;
use App\Exports\VendorWithdrawRequest;
use App\Http\Controllers\BaseController;
use App\Models\VendorWithdrawMethodInfo;
use App\Services\Marketplace\PayoutService;
use App\Services\Marketplace\VendorLedger;
use App\Services\Money\WhatABalanceIsCountedIn;
use App\Services\VendorWalletService;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class WithdrawController extends BaseController
{
    /**
     * @param WithdrawRequestRepositoryInterface $withdrawRequestRepo
     * @param VendorWalletRepositoryInterface $vendorWalletRepo
     * @param VendorWalletService $vendorWalletService
     * @param VendorRepositoryInterface $vendorRepo
     * @param VendorWithdrawMethodInfoRepositoryInterface $vendorWithdrawMethodInfoRepo
     * @param WithdrawalMethodRepositoryInterface $withdrawalMethodRepo
     * @param WhatABalanceIsCountedIn $countedIn
     * @param VendorLedger $ledger
     * @param PayoutService $payouts
     */
    public function __construct(
        private readonly WithdrawRequestRepositoryInterface          $withdrawRequestRepo,
        private readonly VendorWalletRepositoryInterface             $vendorWalletRepo,
        private readonly VendorWalletService                         $vendorWalletService,
        private readonly VendorRepositoryInterface                   $vendorRepo,
        private readonly VendorWithdrawMethodInfoRepositoryInterface $vendorWithdrawMethodInfoRepo,
        private readonly WithdrawalMethodRepositoryInterface         $withdrawalMethodRepo,
        private readonly WhatABalanceIsCountedIn                     $countedIn,
        private readonly VendorLedger                                $ledger,
        private readonly PayoutService                               $payouts,
    )
    {

    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|null
     */
    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable
    {
        $filters = [
            'whereNull' => 'delivery_man_id'
        ];
        if ($request->has('status')) {
            $filters['status'] = $request['status'];
        }
        $vendorId = auth('seller')->id();
        $vendorWallet = $this->vendorWalletRepo->getFirstWhere(params: ['seller_id' => $vendorId]);

        $withdrawRequests = $this->withdrawRequestRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('search') ?: null ?? null,
            filters: array_merge(['vendorId' => $vendorId], $filters ?? []),
            relations: ['seller'],
            dataLimit: PagedList::sizeOrTheShopsDefault()
        );

        $defaultMethods = $this->vendorWithdrawMethodInfoRepo->getListWhere(
            orderBy: ['method_name' => 'asc'],
            filters: ['user_id' => $vendorId, 'is_active' => 1, 'is_default' => 1],
            relations: ['withdraw_method'],
            dataLimit: 'all'
        );

        // One default for each market an account may name, and one for the accounts that name none.
        foreach ($defaultMethods->groupBy(static fn (VendorWithdrawMethodInfo $method): string => (string) $method->country) as $defaultsOfOneMarket) {
            $defaultsOfOneMarket->skip(1)->each(static fn (VendorWithdrawMethodInfo $method): bool => $method->update(['is_default' => 0]));
        }

        $withdrawalMethods = $this->withdrawalMethodRepo->getListWhere(filters: ['is_active' => 1], dataLimit: 'all');
        $vendorWithdrawMethods = $this->vendorWithdrawMethodInfoRepo->getListWhere(
            orderBy: ['method_name' => 'asc'],
            filters: ['user_id' => $vendorId, 'is_active' => 1],
            relations: ['withdraw_method'],
            dataLimit: 'all'
        );

        updateSetupGuideCacheKey(key: 'withdraw_setup', panel: 'vendor');
        $walletMoney = $this->countedIn->theWalletOfTheShop(sellerId: $vendorId);
        return view('vendor-views.withdraw.index', [
            'vendorWallet' => $vendorWallet,
            'walletMoney' => $walletMoney,
            'account' => $walletMoney->addsSeveralCurrencies() ? $this->ledger->account(sellerId: $vendorId) : [],
            'whyClosed' => $this->payouts->whyTheOldWithdrawalIsClosed(sellerId: $vendorId),
            'withdrawRequests' => $withdrawRequests,
            'requestMoney' => $this->countedIn->theRequests(requests: $withdrawRequests),
            'withdrawalMethods' => $withdrawalMethods,
            'vendorWithdrawMethods' => $vendorWithdrawMethods,
        ]);
    }

    public function renderInfosView(Request $request): JsonResponse
    {
        $vendorId = auth('seller')->id();
        $vendorWallet = $this->vendorWalletRepo->getFirstWhere(params: ['seller_id' => $vendorId]);
        $walletMoney = $this->countedIn->theWalletOfTheShop(sellerId: $vendorId);

        $withdrawRequest = $request['current_request'] ? $this->withdrawRequestRepo->getFirstWhere(params: [
            'seller_id' => $vendorId,
            'id' => $request['current_request']
        ]) : null;

        if ($request['method_type'] == 'custom') {
            $vendorWithdrawMethod = $this->vendorWithdrawMethodInfoRepo->getFirstWhere(
                params: ['user_id' => $vendorId, 'id' => $request['method_id']],
                relations: ['withdraw_method'],
            );
            $withdrawalMethod = $this->withdrawalMethodRepo->getFirstWhere(params: ['id' => $vendorWithdrawMethod['withdraw_method_id']]);
            return response()->json([
                'htmlView' => view('vendor-views.withdraw._withdraw-request-method-filed', [
                    'method_type' => $request['method_type'],
                    'vendorWallet' => $vendorWallet,
                    'walletMoney' => $walletMoney,
                    'withdrawalMethod' => $withdrawalMethod,
                    'vendorWithdrawMethod' => $vendorWithdrawMethod,
                    'withdrawRequest' => $withdrawRequest,
                    'withdrawalTotalAmount' => $withdrawRequest['amount'] ?? 0,
                ])->render(),
            ]);
        } else {
            $withdrawalMethod = $this->withdrawalMethodRepo->getFirstWhere(params: ['id' => $request['method_id']]);
            return response()->json([
                'htmlView' => view('vendor-views.withdraw._withdraw-request-method-filed', [
                    'method_type' => $request['method_type'],
                    'vendorWallet' => $vendorWallet,
                    'walletMoney' => $walletMoney,
                    'withdrawalMethod' => $withdrawalMethod,
                    'withdrawRequest' => $withdrawRequest,
                    'withdrawalTotalAmount' => $withdrawRequest['amount'] ?? 0,
                ])->render(),
            ]);
        }
    }

    /**
     * @param Request $request
     * @return JsonResponse
     * @throws Throwable
     */
    public function getListByStatus(Request $request): JsonResponse
    {
        $vendorId = auth('seller')->id();
        $withdrawRequests = $this->withdrawRequestRepo->getListWhere(
            filters: [
                'vendorId' => $vendorId,
                'status' => $request['status'],
                'whereNull' => 'delivery_man_id',
            ],
            relations: ['seller'],
            dataLimit: PagedList::sizeOrTheShopsDefault()
        );
        return response()->json([
            'view' => view('vendor-views.withdraw._table', [
                'withdrawRequests' => $withdrawRequests,
                'requestMoney' => $this->countedIn->theRequests(requests: $withdrawRequests),
            ])->render(),
            'count' => $withdrawRequests->count(),
        ], 200);
    }

    /**
     * @param string|int $id
     * @return RedirectResponse
     * @throws Exception
     */
    public function closeWithdrawRequest(string|int $id): RedirectResponse
    {
        // Scope the lookup to the signed-in seller: without it, passing another seller's request id
        // credited THIS seller's wallet with that request's amount (cross-vendor wallet theft). A delivery man's request carries the
        // seller's id too, but it is paid out of the driver's wallet, so it is not the seller's to close.
        $withdrawRequest = $this->withdrawRequestRepo->getFirstWhere(params: ['id' => $id, 'seller_id' => auth('seller')->id(), 'delivery_man_id' => null]);
        if (!$withdrawRequest) {
            ToastMagic::error(message: translate('invalid_withdraw_request'));
            return redirect()->back();
        }
        $isClosed = $withdrawRequest['approved'] == 0 && DB::transaction(function () use ($withdrawRequest) {
            $wallet = $this->vendorWalletRepo->getFirstWhereForUpdate(params: ['seller_id' => auth('seller')->id()]);
            $pendingRequest = $this->withdrawRequestRepo->getFirstWhereForUpdate(
                params: ['id' => $withdrawRequest['id'], 'seller_id' => auth('seller')->id(), 'approved' => 0]
            );
            if (!$pendingRequest) {
                return false;
            }
            $isRequestDeleted = $this->withdrawRequestRepo->delete(
                params: ['id' => $withdrawRequest['id'], 'seller_id' => auth('seller')->id(), 'approved' => 0]
            );
            if (!$isRequestDeleted) {
                return false;
            }
            $totalEarning = $wallet['total_earning'] + $pendingRequest['amount'];
            $pendingWithdraw = $wallet['pending_withdraw'] - $pendingRequest['amount'];
            $this->vendorWalletRepo->update(
                id: $wallet['id'],
                data: $this->vendorWalletService->getVendorWalletData(
                    totalEarning: $totalEarning,
                    pendingWithdraw: $pendingWithdraw
                )
            );
            return true;
        });
        if ($isClosed) {
            ToastMagic::success(message: translate('withdraw_request_closed') . '!');
        } else {
            ToastMagic::error(message: translate('invalid_withdraw_request'));
        }
        return redirect()->back();
    }

    public function exportList(Request $request): BinaryFileResponse
    {
        $vendorId = auth('seller')->id();
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $vendorId]);
        $withdrawRequests = $this->withdrawRequestRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: [
                'vendorId' => $vendorId,
                'status' => $request['status'],
                'whereNull' => 'delivery_man_id',
            ],
            relations: ['seller'],
            dataLimit: 'all'
        );
        $pendingRequest = $withdrawRequests->where('approved', 0)->count();
        $approvedRequest = $withdrawRequests->where('approved', 1)->count();
        $deniedRequest = $withdrawRequests->where('approved', 2)->count();
        $data = [
            'data-from' => 'vendor',
            'vendor' => $vendor,
            'withdraw_request' => $withdrawRequests,
            'requestMoney' => $this->countedIn->theRequests(requests: $withdrawRequests),
            'filter' => $request['status'],
            'searchValue' => $request['searchValue'],
            'pending' => $pendingRequest,
            'approved' => $approvedRequest,
            'denied' => $deniedRequest,
        ];
        return Excel::download(export: new VendorWithdrawRequest($data), fileName: 'Vendor-Withdraw-Request.xlsx');
    }


}
