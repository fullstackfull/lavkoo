<?php

namespace App\Services\Orders;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\OrderEditHistoryRepositoryInterface;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Enums\LedgerActor;
use App\Models\Order;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\CustomerWalletService;
use App\Services\Money\DecimalAmount;
use App\Services\OrderEditReturnAmountService;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Payments\WhoConfirmsAPayment;
use App\Services\Refund\RefundClaims;
use App\Services\Refund\ThePaymentsCannotGiveThisBack;
use App\Services\Refund\WhatAnEditGivesBack;
use App\Services\Settlement\MoneyHeldUntilDelivery;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Wallet\WalletCreditRefused;
use Illuminate\Support\Facades\DB;

/**
 * What an edit left open between a shop and its customer, settled by the shop: an amount that goes back, and cash that came in.
 *
 * The seller panel and the seller app both come here, so an order is settled by the same checks and leaves the same records whichever of the
 * two was in the seller's hand. The caller has already found the order among the shop's own.
 */
final readonly class SettlingAnEditedOrder
{
    /** More than nothing, and not "at least one": a dinar has a thousand parts, and half of one is owed back like any other amount. */
    public const RETURN_RULES = [
        'order_id' => 'required|exists:orders,id',
        'amount' => 'required|numeric|gt:0',
        'order_return_payment_method' => 'required|string|in:wallet,manually',
        'order_return_payment_note' => 'required|string|max:255',
    ];

    private const RECEIVED = 'Marked as paid by seller';

    public function __construct(
        private OrderRepositoryInterface $orderRepo,
        private OrderEditHistoryRepositoryInterface $orderEditHistoryRepo,
        private CustomerRepositoryInterface $customerRepo,
        private CustomerWalletService $customerWallet,
        private OrderEditReturnAmountService $returnRecord,
        private RefundClaims $claims,
        private WhatAnEditGivesBack $editReturn,
        private MoneyHeldUntilDelivery $moneyHeld,
        private BnplOrderDesk $payLater,
        private WhoConfirmsAPayment $whoConfirms,
    ) {
    }

    /**
     * The customer gets back what the edit made the order cheaper by, into the wallet or out of the shop's own hand.
     *
     * @param array{order_id: int|string, amount: int|float|string, order_return_payment_method: string, order_return_payment_note: string} $asked as {@see RETURN_RULES} let it through
     *
     * @throws TheDifferenceIsNotSettled|ThePaymentsCannotGiveThisBack when it may not be given; any other failure leaves no record either
     */
    public function giveBack(Order $order, array $asked, object $seller): void
    {
        // The text the column holds and not its cast: a float is not a decimal, and every sum below is the stored one to the last digit.
        $returnAmount = $order->getRawOriginal('edit_return_amount');
        $toTheWallet = $asked['order_return_payment_method'] === 'wallet';

        // The amount in front of the seller is the amount the order owes, compared as money: one amount has several spellings. This is a read;
        // what makes a second submission pay nothing is the claim below, and every sum that moves is the stored one.
        if (!DecimalAmount::same($asked['amount'], $returnAmount)) {
            throw new TheDifferenceIsNotSettled(translate('Return_amount_must_be_equal_to_return_amount'));
        }
        if ($toTheWallet && $this->payLater->open($order) !== null) {
            throw new TheDifferenceIsNotSettled(translate('this_order_was_paid_later_so_the_difference_goes_back_with_the_refund_form_of_its_page_and_is_then_recorded_as_returned_manually'));
        }
        // The customer is the one the order names. What cannot be paid is not cleared.
        if ($toTheWallet && ($order['is_guest'] || empty($order['customer_id']) || getWebConfig(name: 'wallet_status') != 1)) {
            throw new TheDifferenceIsNotSettled(translate('Amount_returned_currently_not_possible_to_wallet'));
        }

        DB::transaction(function () use ($order, $asked, $seller, $returnAmount, $toTheWallet): void {
            // RF-03: the amount is claimed by zeroing it before the money moves, so two submissions of one screen pay once.
            if (!$this->claims->claimReturnAmount(orderId: $order['id'], amount: $returnAmount)) {
                throw new TheDifferenceIsNotSettled(translate('Return_amount_must_be_equal_to_return_amount'));
            }

            // D1-10: taken out of what the order's payments still hold.
            $payout = $this->editReturn->take(order: $order, stored: $returnAmount, by: $asked['order_return_payment_method']);

            if ($toTheWallet) {
                // Out of what the platform holds of the order, and not out of the shop's earnings: the delivery pays the shop only for the goods
                // that are left, so a shop charged for the return as well would pay it twice. What a shop says it handed over itself leaves the
                // money where it is.
                $this->moneyHeld->take(order: $order, amount: $returnAmount);

                $posting = $this->editReturn->posting(payout: $payout, order: $order, stored: $returnAmount);
                $walletCredit = $posting === null ? null : CustomerWalletWriter::write(
                    customerId: $order['customer_id'],
                    posting: $posting,
                    origin: LedgerOrigin::order(id: $order['id'], by: LedgerActor::Seller),
                );
                if ($walletCredit === false) {
                    throw new WalletCreditRefused(customerId: $order['customer_id'], amount: (float) $returnAmount);
                }
            }

            $this->orderEditHistoryRepo->updateWhere(
                params: ['id' => $order->latestEditHistory['id']],
                data: $this->returnRecord->getReturnAmountData($asked, $returnAmount) + $this->editedBy(seller: $seller),
            );
            // `edit_return_amount` is not written again: the claim above has already zeroed it.
            $this->orderRepo->updateWhere(params: ['id' => $order['id']], data: ['order_amount' => $order['order_amount'] - $returnAmount]);
        });

        $this->customerWallet->sendPushNotificationMessage(
            request: (object) ['amount' => $asked['amount']],
            customer: $this->customerRepo->getFirstWhere(params: ['id' => $order['customer_id']]),
        );
    }

    /**
     * The shop has the cash of the order in hand: a cash-on-delivery order, or the balance of an edit the customer chose to pay in cash.
     *
     * @throws TheDifferenceIsNotSettled when nothing is open, or when somebody else confirms the money
     */
    public function receive(Order $order, object $seller): void
    {
        $wasPaidBeforeTheEdit = $order->payment_status === 'paid';

        if ($wasPaidBeforeTheEdit && (float) $order->edit_due_amount <= 0) {
            throw new TheDifferenceIsNotSettled(translate('Order_already_paid'));
        }
        if ($refusal = WhoConfirmsAPayment::refusal(order: $order)) {
            throw new TheDifferenceIsNotSettled($refusal);
        }

        if ($wasPaidBeforeTheEdit) {
            // Only the balance came in now. It is added to what was paid, as it is when a rider brings the cash.
            $this->whoConfirms->recordAllThatWasOpen(orderId: $order['id'], note: self::RECEIVED);

            return;
        }

        $this->whoConfirms->recordPaid(order: $order, write: function () use ($order, $seller): void {
            $order->update(['payment_status' => 'paid', 'edit_due_amount' => 0]);
            $this->orderEditHistoryRepo->add([
                'order_id' => $order['id'],
                'order_amount' => $order['order_amount'],
                'order_due_amount' => 0,
                'order_due_payment_status' => 'paid',
                'order_due_payment_method' => 'marked_as_paid',
                'order_due_transaction_ref' => '',
                'order_due_payment_note' => self::RECEIVED,
                'order_return_amount' => 0,
                'order_return_payment_status' => '',
                'order_return_payment_method' => '',
            ] + $this->editedBy(seller: $seller));
        });
    }

    /** @return array{edit_by: string, edited_user_id: int|string, edited_user_name: string} */
    private function editedBy(object $seller): array
    {
        return ['edit_by' => 'seller', 'edited_user_id' => $seller['id'], 'edited_user_name' => trim($seller['f_name'] . ' ' . $seller['l_name'])];
    }
}
