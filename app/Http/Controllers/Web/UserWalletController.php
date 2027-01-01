<?php

namespace App\Http\Controllers\Web;

use App\Enums\Wallet\MarketBalanceKind;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use App\Enums\Payments\PaymentChannel;
use App\Services\Payments\Doors\ContextOfADoor;
use App\Services\Payments\Doors\WaysToPayHere;
use App\Services\Payments\Engine\Data\PaymentContext;
use Illuminate\Http\Request;
use App\Models\Setting;
use App\Models\WalletTransaction;
use Illuminate\Support\Collection;
use App\Utils\Helpers;
use App\Models\AddFundBonusCategories;
use App\Services\Payments\Doors\EmailAtTheDoor;
use App\Services\Payments\MethodsThisMarketCanCollectWith;
use App\Services\Wallet\DaysOfALedger;
use App\Services\Wallet\MarketBalanceReader;
use Brian2694\Toastr\Facades\Toastr;
use function App\Utils\payment_gateways;

class UserWalletController extends Controller
{

    /** @return Collection<int, Setting>|null null while the market runs on its old settings */
    private function waysToAddMoneyHere(): ?Collection
    {
        $contextHere = app(ContextOfADoor::class);

        return app(WaysToPayHere::class)->of(
            market: $contextHere->market(),
            context: static fn (): PaymentContext => $contextHere->here(channel: PaymentChannel::WEB, amount: null, shoppingIn: session('currency_code'), goods: []),
        )?->withoutPayingLater()->rows();
    }

    public function index(Request $request): View|RedirectResponse
    {
        $walletStatus = getWebConfig(name: 'wallet_status');
        if ($walletStatus == 1) {
            $transactionTypes = $this->getSelectTransactionTypes(types: (array) $request->get('types', []));
            // The balance of the market being served: its own account's once that market has been switched over, and the one balance the
            // customer's row holds for every other market and for every request no storefront serves (E-01).
            $totalWalletBalance = app(MarketBalanceReader::class)->wallet(auth('customer')->user());

            $walletTransactionList = $this->getWalletTransactionList(request: $request, types: $transactionTypes);
            $paymentGatewayList = $this->waysToAddMoneyHere() ?? app(MethodsThisMarketCanCollectWith::class)->keep(methods: payment_gateways());
            $addFundBonusList = $this->getAddFundBonusList();

            $filterCount = count((array) $request['types']) + (int)!empty($request['transaction_range']) + (int)!empty($request['filter_by']);

            if ($request->has('flag') && $request['flag'] == 'success') {
                Toastr::success(translate('add_fund_to_wallet_success'));
                return redirect()->route('wallet');
            } else if ($request->has('flag') && $request['flag'] == 'fail') {
                Toastr::error(translate('add_fund_to_wallet_unsuccessful'));
                return redirect()->route('wallet');
            }

            $digitalPaymentStatus = getWebConfig(name: 'digital_payment');
            $addFundsToWallet = getWebConfig(name: 'add_funds_to_wallet');
            $addFundsToWalletStatus = $addFundsToWallet && count($paymentGatewayList) > 0 && ($digitalPaymentStatus['status'] ?? 0);

            return view(VIEW_FILE_NAMES['user_wallet'], [
                'addFundsToWalletStatus' => $addFundsToWalletStatus,
                'totalWalletBalance' => $totalWalletBalance,
                'walletTransactionList' => $walletTransactionList,
                'paymentGatewayList' => $paymentGatewayList,
                'emailAsked' => app(EmailAtTheDoor::class)->asks(request: $request, gateways: $paymentGatewayList->pluck('key_name')),
                'addFundBonusList' => $addFundBonusList,
                'transactionTypes' => (array) $request->get('types', []),
                'filterCount' => $filterCount,
                'filterBy' => $request['filter_by'] ?? '',
                'transactionRange' => $request['transaction_range'] ?? '',
            ]);

        } else {
            Toastr::warning(translate('access_Denied'));
            return redirect()->route('home');
        }
    }

    public function myWalletAccount(): View
    {
        return view(VIEW_FILE_NAMES['wallet_account']);
    }

    private function getWalletTransactionList(object|array $request, array $types)
    {
        $days = DaysOfALedger::between($request['transaction_range']);
        if ($days === null && !empty($request['transaction_range'])) {
            // The page stays and shows every day: an answer that leads elsewhere cannot stand where the list is read.
            Toastr::error(translate('Invalid_date_range_format'));
        }
        // The trail behind the balance above follows the same switch: a market reading its own account is shown its own movements, and
        // every other market is shown every movement, as this statement always has (E-04).
        return app(MarketBalanceReader::class)->onlyTheMarketsRows(
            WalletTransaction::where('user_id', auth('customer')->id()),
            MarketBalanceKind::Wallet,
        )
            ->when($request->has('filter_by') && in_array($request['filter_by'], ['debit', 'credit']), function ($query) use ($request) {
                $query->when($request['filter_by'] == 'debit', function ($query) {
                    $query->where('debit', '!=', 0);
                })->when($request['filter_by'] == 'credit', function ($query) {
                    $query->where('debit', '=', 0);
                });
            })
            ->when($days, fn ($query) => $query->whereBetween('created_at', $days))
            ->when(!empty($types) || in_array('added_via_payment_method', (array) $request['types']) || in_array('earned_by_referral', (array) $request['types']), function ($query) use ($types, $request) {
                $query->where(function ($query) use ($types, $request) {
                    return $query->when(!empty($types), function ($query) use ($types, $request) {
                        return $query->when(!in_array('earned_by_referral', $types), function ($query) use ($types) {
                                return $query->where('reference', '!=', 'earned_by_referral');
                            })->whereIn('transaction_type', $types);
                    })->when(in_array('added_via_payment_method', (array) $request['types']), function ($query) use ($types, $request) {
                        return $query->orWhere('reference', 'add_funds_to_wallet');
                    })->when(in_array('earned_by_referral', (array) $request['types']), function ($query) use ($types, $request) {
                       return $query->orWhere('reference', 'earned_by_referral');
                    })->when(in_array('add_fund_by_admin', (array) $request['types']), function ($query) use ($types, $request) {
                       return $query->orWhere('transaction_type', 'add_fund_by_admin')
                           ->orWhere(function ($query) use ($types, $request) {
                               return $query->whereNull('reference');
                           });
                    })->when(in_array('due_payment_for_order', (array) $request['types']), function ($query) use ($types, $request) {
                       return $query->orWhere('transaction_type', 'due_payment_for_order');
                    });
                });
            })
            ->latest()
            ->paginate(10)->appends(request()->query());
    }

    public function getAddFundBonusList()
    {
        return AddFundBonusCategories::inTheMoneyInForce()->where('is_active', 1)
            ->ofToday()
            ->get();
    }

    public function getSelectTransactionTypes($types): array
    {
        $typeMapping = [
            'order_refund' => 'order_refund',
            'order_place' => 'order_place',
            'loyalty_point' => 'loyalty_point',
            'add_fund' => 'add_fund',
            'add_fund_by_admin' => 'add_fund_by_admin',
            'due_payment_for_order' => 'due_payment_for_order',
            'return_order_amount_by_admin' => 'return_order_amount_by_admin',
        ];

        $transactionTypes = [];
        foreach ($typeMapping as $key => $value) {
            if (in_array($key, $types)) {
                $transactionTypes[] = $value;
            }
        }
        return $transactionTypes ?? [];
    }
}
