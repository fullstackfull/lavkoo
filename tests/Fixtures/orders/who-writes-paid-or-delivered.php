<?php

/**
 * Every place that can write an order paid or delivered, by who confirmed its money: "file::function" => how many of its lines.
 * Held by tests/Unit/Architecture/EveryWriterOfAPaidOrDeliveredOrderIsKnownTest.
 */
return [
    'the shop or the rider: WhoConfirmsAPayment is asked before the write, and the write goes through it' => [
        'app/Http/Controllers/RestAPI/v2/seller/OrderController.php::update_payment_status' => 1,
        'app/Http/Controllers/RestAPI/v3/seller/OrderController.php::updateOrderDetails' => 5,
        'app/Http/Controllers/RestAPI/v3/seller/OrderController.php::update_payment_status' => 1,
        'app/Http/Controllers/Vendor/Order/OrderController.php::updatePaymentStatus' => 1,
        'app/Services/Orders/SettlingAnEditedOrder.php::receive' => 1,
    ],
    'a delivery: WhenADeliveryNeedsItsMoneyFirst is asked before the move, so what is written paid with it is cash or was paid already' => [
        'app/Http/Controllers/Admin/Order/OrderController.php::updateStatus' => 3,
        'app/Http/Controllers/RestAPI/v2/delivery_man/DeliveryManController.php::update_order_status' => 3,
        'app/Http/Controllers/RestAPI/v2/seller/OrderController.php::order_detail_status' => 2,
        'app/Http/Controllers/RestAPI/v3/seller/OrderController.php::order_detail_status' => 4,
        'app/Http/Controllers/Vendor/Order/OrderController.php::updateStatus' => 3,
    ],
    'the administration, which confirms by its own word: each leaves a line in the audit trail' => [
        'app/Http/Controllers/Admin/Order/OrderController.php::updatePaymentStatus' => 1,
        'app/Services/Fulfillment/OrderPaymentStatusByHand.php::change' => 2,
        'app/Services/Fulfillment/OrderPaymentStatusByHand.php::receiveAll' => 4,
        'app/Services/Fulfillment/OrderPaymentStatusByHand.php::record' => 1,
    ],
    'another door that hands the move to the panel\'s own updateStatus above' => [
        'app/Http/Controllers/Admin/Order/OrderController.php::bulkUpdateStatus' => 1,
        'app/Services/PlatformAdmin/Management/PlatformOrdersOfThePanel.php::put' => 1,
    ],
    'the move itself: it is given the status by one of the doors above and asks nothing of its own' => [
        'app/Services/Refund/CancellationRefund.php::claim' => 2,
        'app/Services/Refund/CancellationRefund.php::claimAMoveThatPays' => 1,
        'app/Services/Refund/CancellationRefund.php::moveUnlessClosedMeanwhile' => 1,
        'app/Services/Refund/RefundClaims.php::claimOrderStatus' => 1,
    ],
    'a new order: the caller says how it is paid, and says paid for the wallet and for a gateway only' => [
        'app/Utils/OrderManager.php::generateOrder' => 1,
        'app/Utils/OrderManager.php::getOrderAddData' => 2,
    ],
    'the gateway confirmed it: these run after the gateway was asked' => [
        'app/Services/Payments/DueOfAnEditedOrder.php::recordPaid' => 1,
        'app/Utils/module-helper.php::digital_payment_place_orders' => 1,
    ],
    'the wallet paid: the debit is written in the same transaction or the order is not paid' => [
        'app/Http/Controllers/RestAPI/v1/OrderController.php::placeOrderByWallet' => 1,
        'app/Http/Controllers/Web/WebController.php::checkout_complete_wallet' => 1,
        'app/Traits/OrderEditManager.php::payEditOrderDueByCustomerWallet' => 1,
    ],
    'the money that came in before covers what the order costs after an edit made it cheaper: WhatAPaymentCovered says how much that was' => [
        'app/Traits/OrderEditManager.php::generateEditOrderSummary' => 1,
    ],
    'an order that costs nothing: it is sent in the place of a return the shop agreed to' => [
        'app/Services/Refund/ExchangeOfAReturn.php::theOrder' => 1,
        'app/Services/Refund/ExchangeOfAReturn.php::writeTheLine' => 1,
    ],
    'a sale at the till: the cashier has the money in hand, and a till order sent out for cash is written unpaid' => [
        'app/Http/Controllers/RestAPI/v3/seller/POSController.php::place_order' => 3,
        'app/Services/OrderDetailsService.php::getPOSOrderDetailsData' => 1,
        'app/Services/OrderService.php::getPOSOrderData' => 1,
    ],
    'an order of another market place, which took the money there' => [
        'app/Services/SalesChannels/Dispatch/ChannelOrderMaterializer.php::insertLine' => 1,
        'app/Services/SalesChannels/Dispatch/ChannelOrderMaterializer.php::insertOrder' => 1,
    ],
    'a courier\'s report: DeliverySyriaStatus::isFinancialTransition() keeps delivered out of it, and paid is not written' => [
        'app/Http/Controllers/Api/DeliverySyriaWebhookController.php::record' => 1,
    ],
    'the word a line of the order already holds, carried through an edit' => [
        'app/Services/OrderEditService.php::addOrderDetailsInSession' => 1,
        'app/Services/OrderEditService.php::getSessionLineWithoutProduct' => 1,
        'app/Traits/OrderEditManager.php::addAndUpdateProductsInOrderDetails' => 1,
    ],
    'the payment of an auction or of a refund, not of an order' => [
        'app/Services/RefundTransactionService.php::getData' => 1,
        'app/Utils/module-helper.php::auction_claim_payment_record' => 2,
        'app/Utils/module-helper.php::auction_cod_commission_fail' => 1,
        'app/Utils/module-helper.php::auction_cod_commission_record' => 2,
        'app/Utils/module-helper.php::auction_commission_payment_success' => 1,
        'app/Utils/module-helper.php::auction_entry_fee_record' => 1,
    ],
    'invented orders of a test shop' => [
        'database/seeders/GccStagingSeeder.php::createOrder' => 3,
        'database/seeders/TestWorld/MarketSales.php::askedToTakeBack' => 1,
        'database/seeders/TestWorld/MarketSales.php::atTheTill' => 1,
        'database/seeders/TestWorld/MarketSales.php::lines' => 1,
        'database/seeders/TestWorld/MarketSales.php::order' => 1,
    ],
    'reads: a report, a list, an answer or a line of a log' => [
        'app/Http/Controllers/Admin/DashboardController.php::getOrderStatisticsData' => 1,
        'app/Http/Controllers/Admin/Deliveryman/DeliveryManController.php::getOrderWiseEarningListByFilter' => 1,
        'app/Http/Controllers/Admin/ExpenseTransactionReportController.php::getBaseQueryForExpenseTransactionQuery' => 1,
        'app/Http/Controllers/Admin/Order/OrderController.php::exportList' => 2,
        'app/Http/Controllers/Admin/Order/OrderController.php::getView' => 1,
        'app/Http/Controllers/Admin/Order/OrderController.php::index' => 1,
        'app/Http/Controllers/Admin/ReportController.php::seller_earning_query_table' => 2,
        'app/Http/Controllers/Admin/Vendor/VendorController.php::getOrderDetailsView' => 1,
        'app/Http/Controllers/RestAPI/v3/seller/SellerController.php::order_statistics' => 1,
        'app/Http/Controllers/RestAPI/v3/seller/SellerReportController.php::orders' => 2,
        'app/Http/Controllers/Vendor/Order/OrderController.php::exportList' => 2,
        'app/Http/Controllers/Vendor/Order/OrderController.php::getView' => 1,
        'app/Http/Controllers/Vendor/Order/OrderController.php::index' => 1,
        'app/Http/Controllers/Vendor/TransactionReportController.php::expenseTransactionExportExcel' => 1,
        'app/Http/Controllers/Vendor/TransactionReportController.php::expense_transaction_summary_pdf' => 1,
        'app/Http/Controllers/Vendor/TransactionReportController.php::getExpenseTransactionList' => 2,
        'app/Observers/SellerWebhookEventObserver.php::created' => 2,
        'app/Observers/SellerWebhookEventObserver.php::updated' => 1,
        'app/Repositories/OrderRepository.php::recordOrderPlaced' => 1,
        'app/Services/Admin/Reports/TransactionReportService.php::getOrderTransactionListFormatedData' => 1,
        'app/Services/Marketplace/SellerOrderBreakdownService.php::breakdownFor' => 1,
        'app/Services/Marketplace/TellTheSellersSystem.php::orderChangedStatus' => 1,
        'app/Services/Monitoring/Panels/OrderIntegrityPanel.php::row' => 2,
        'app/Services/Monitoring/Panels/OrderIntegrityPanel.php::sample' => 2,
        'app/Services/Monitoring/Panels/OrderIntegrityPanel.php::stuck' => 2,
        'app/Services/Monitoring/Panels/PaymentsPanel.php::refundsInWindow' => 1,
        'app/Services/Monitoring/Panels/PaymentsPanel.php::sample' => 2,
        'app/Services/Refund/CancellationRefund.php::record' => 2,
        'app/Services/SalesChannels/Routing/RoutingContext.php::toInputs' => 1,
    ],
];
