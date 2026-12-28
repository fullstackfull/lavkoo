<?php

/** What the census of written amounts finds and a person has read (F-045): each place by its reason. Tests\Support\MoneyWritingCensus finds them. */
return [
    'echoes' => [
        'written by webCurrencyConverter() on the line above, where its length chooses the size it is drawn in' => [
            'resources/views/theme-sections/partials/product-card.blade.php' => [
                '$__shownPrice',
            ],
        ],
        'not an amount: a word, a sign, a count or a note' => [
            'resources/themes/default/auction/web-views/product/_product-details.blade.php' => [
                '$participation?->entry_fee_denied_note',
            ],
            'resources/themes/default/auction/web-views/user-profile/partials/_product-details/_offline-payment-card.blade.php' => [
                '$participation?->entry_fee_denied_note',
            ],
            'resources/themes/default/web-views/products/partials/_filter-product-price.blade.php' => [
                '$priceFilterSign',
                '$priceFilterSign',
            ],
            'resources/views/admin-views/monitoring/sections/sla.blade.php' => [
                '$minutes($row[\'budget_minutes_at_probe_interval\'])',
                'number_format((float) $row[\'budget_probes\'], 2)',
            ],
            'resources/views/admin-views/operational-costs/entries/show.blade.php' => [
                '$costComponent ? translate($costComponent->costClass()->labelKey()) : $entry->cost_class',
            ],
            'resources/views/admin-views/partials/_sales-channels-product.blade.php' => [
                '$row[\'listing\']->price_publish ? translate(\'price\') : \'\'',
            ],
            'resources/views/admin-views/sales-channels/order.blade.php' => [
                '$mapping->prices_include_tax ? translate(\'yes\') : translate(\'no\')',
            ],
            'resources/views/admin-views/sales-channels/partials/_account-operations.blade.php' => [
                '$publishing[\'price\']',
            ],
            'resources/views/vendor-views/partials/_operational-kpis.blade.php' => [
                '$revenueCurrency',
            ],
        ],
        'written by the class or the closure that fills it' => [
            'resources/themes/default/web-views/products/_product-details-sticky.blade.php' => [
                '$initialProductConfig[\'price\']',
                '$initialProductConfig[\'price\']',
            ],
            'resources/themes/default/web-views/products/partials/_low-card.blade.php' => [
                '$__price',
            ],
            'resources/views/admin-views/analytics/sections/_trend.blade.php' => [
                '$revenueLine',
            ],
            'resources/views/admin-views/commerce/campaign-coupons.blade.php' => [
                '$spend === null ? \'—\' : $spend[\'spent\'] . \' / \' . $spend[\'budget\']',
            ],
            'resources/views/admin-views/coupon/details-quick-view.blade.php' => [
                '$spend[\'budget\']',
                '$spend[\'spent\']',
            ],
            'resources/views/admin-views/customer/wallet/wallet-bonus-setup.blade.php' => [
                '$item->bonus_type == \'percentage\' ? $item->bonus_amount.\'%\' : $printed($item->bonus_amount)',
            ],
            'resources/views/components/k/ledger.blade.php' => [
                '$leadAmount',
                '$row[\'amount\']',
            ],
            'resources/views/file-exports/customer-transactions.blade.php' => [
                'translate(\'total_Credit\').($total[\'caption\'] === null ? \'\' : \' (\'.$total[\'caption\'].\')\').\' \'.\'-\'.\' \'.$total[\'credit\']',
                'translate(\'total_Debit\').($total[\'caption\'] === null ? \'\' : \' (\'.$total[\'caption\'].\')\').\' \'.\'-\'.\' \'.$total[\'debit\']',
            ],
        ],
        'loyalty points' => [
            'resources/views/admin-views/customer/loyalty/report.blade.php' => [
                'PointsOnStrings::says($transaction[\'balance\'])',
                'PointsOnStrings::says($transaction[\'credit\'])',
                'PointsOnStrings::says($transaction[\'debit\'])',
            ],
            'resources/themes/default/web-views/users-profile/user-loyalty.blade.php' => [
                '$item[\'debit\'] != 0 ? \' - \'.$item[\'debit\'] : \' + \'.$item[\'credit\']',
            ],
            'resources/views/file-exports/customer-transactions.blade.php' => [
                '$item->balance',
                '$item->credit',
                '$item->debit',
            ],
        ],
        'a percentage' => [
            'resources/themes/default/web-views/users-profile/user-wallet.blade.php' => [
                '$bonus->bonus_amount',
            ],
            'resources/views/admin-views/deal/clearance-sale/partials/_product-add-list.blade.php' => [
                '$clearanceProduct->discount_amount',
            ],
            'resources/views/admin-views/report/seller-product-sale.blade.php' => [
                '$order->total_refund_amount !== null && $order->total_order_amount > 0 ? number_format(($order->total_refund_amount / $order->total_order_amount) * 100, 2) . \'%\' : \'0%\'',
            ],
            'resources/views/admin-views/vendor/view/clearance_sale.blade.php' => [
                '$clearanceConfig?->discount_amount',
                '$clearanceProduct->discount_amount',
                '$clearanceProduct->discount_amount. \' %\'',
            ],
            'resources/views/file-exports/vendor-report.blade.php' => [
                '$order->total_refund_amount !== null && $order->total_order_amount > 0 ? number_format(($order->total_refund_amount / $order->total_order_amount) * 100, 2) . \'%\' : \'0%\'',
            ],
            'resources/views/vendor-views/promotion/clearance-sale/partials/_product-add-list.blade.php' => [
                '$clearanceProduct->discount_amount',
            ],
        ],
        'units of stock' => [
            'resources/views/admin-views/marketplace/inventory-adjustments.blade.php' => [
                '$m->balance_after ?? \'—\'',
            ],
            'resources/views/seller-views/inventory/movements.blade.php' => [
                '$movement->balance_after === null ? \'—\' : (int) $movement->balance_after',
                '$movement->balance_after === null ? \'—\' : (int) $movement->balance_after - (int) $movement->qty_change',
            ],
        ],
        'the price of electricity, in the currency and the decimals an operator typed for it' => [
            'resources/views/admin-views/monitoring/sections/energy.blade.php' => [
                '$number($windowEnergy[\'cost\'][\'amount\'], 4)',
                '$number($windowEnergy[\'cost\'][\'price_per_kwh\'], 4)',
            ],
        ],
        'read from the model in the decimals of its currency (App\\Casts\\BnplAmountInItsCurrency), the currency beside it' => [
            'resources/views/admin-views/order/_pay-later-card.blade.php' => [
                '$amount',
                '$operation->amount',
            ],
            'resources/views/admin-views/order/pay-later-promises.blade.php' => [
                '$promise->captured_amount',
                '$promise->refunded_amount',
                '$promise->requested_amount',
            ],
        ],
        'the value of a box, without quotes' => [
            'resources/views/admin-views/product/edit.blade.php' => [
                'usdToDefaultCurrency($product->unit_price)',
            ],
        ],
        'what a payment page sends to its provider, not what it shows' => [
            'resources/views/payment/payment-view-marcedo-pogo.blade.php' => [
                '$amount',
            ],
            'resources/views/payment/razor-pay.blade.php' => [
                '$data->payment_amount',
            ],
        ],
    ],
    'decimals' => [
        'a part of the hash that names the terms of a discount, read by nobody' => [
            'app/Services/DiscountShares/DiscountTerms.php' => [
                'number_format($this->shopPercent, 2, \'.\', \'\')',
                'number_format($value, 6, \'.\', \'\')',
            ],
        ],
        'a measurement of the platform: seconds, bytes, shares. The one amount in it is a key that finds a double payment' => [
            'app/Console/Commands/MonitoringEvaluate.php' => [
                'number_format((float) $outcome[\'value\'], 2, \'.\', \'\')',
            ],
            'app/Services/Monitoring/Alerting/AlertNotifier.php' => [
                'number_format($value, 2, \'.\', \'\')',
            ],
            'app/Services/Monitoring/Panels/AlertsPanel.php' => [
                'number_format((float) $value, 3, \'.\', \'\')',
            ],
            'app/Services/Monitoring/Panels/OrderIntegrityPanel.php' => [
                'number_format($order[\'amount\'], 2, \'.\', \'\')',
                'number_format((float) $value, 1, \'.\', \',\')',
            ],
            'app/Services/Monitoring/Panels/SettingsPanel.php' => [
                'number_format($sampleRate * 100, 3, \'.\', \'\')',
            ],
            'app/Services/Monitoring/Support/Histogram.php' => [
                'number_format($quantile * 100, 2, \'.\', \'\')',
            ],
            'resources/views/admin-views/monitoring/partials/_metric.blade.php' => [
                'number_format($metric->value, 2, \'.\', \',\')',
            ],
            'resources/views/admin-views/monitoring/sections/alerts.blade.php' => [
                'number_format($value, 3, \'.\', \',\')',
            ],
            'resources/views/admin-views/monitoring/sections/apis.blade.php' => [
                'number_format($milliseconds / 1000, 1)',
                'number_format($value, 2)',
                'number_format((float) $value, 1)',
                'number_format((float) $value, 2, \'.\', \',\')',
            ],
            'resources/views/admin-views/monitoring/sections/backups.blade.php' => [
                'number_format($percent, 1)',
                'number_format($value / 1024, 1)',
                'number_format($value / 1048576, 1)',
                'number_format($value / 1073741824, 2)',
                'number_format($value / 60, 1)',
            ],
            'resources/views/admin-views/monitoring/sections/database.blade.php' => [
                'number_format((float) $value / 1000, 1)',
                'number_format((float) $value, 1)',
            ],
            'resources/views/admin-views/monitoring/sections/deployments.blade.php' => [
                'number_format($value / 60, 1)',
            ],
            'resources/views/admin-views/monitoring/sections/live.blade.php' => [
                'number_format((float) $value, 1)',
            ],
            'resources/views/admin-views/monitoring/sections/logs.blade.php' => [
                'number_format($value / 1024, 1)',
                'number_format($value / 1048576, 1)',
                'number_format($value / 1073741824, 2)',
            ],
            'resources/views/admin-views/monitoring/sections/queues.blade.php' => [
                'number_format($value, 2)',
                'number_format((float) $value, 1)',
            ],
            'resources/views/admin-views/monitoring/sections/redis.blade.php' => [
                'number_format($value / 1000, 1)',
                'number_format($value, 2)',
            ],
            'resources/views/admin-views/monitoring/sections/requests.blade.php' => [
                'number_format((float) $value / 1000, 1)',
                'number_format((float) $value, 1)',
            ],
            'resources/views/admin-views/monitoring/sections/scheduler.blade.php' => [
                'number_format((int) $milliseconds / 1000, 1)',
            ],
            'resources/views/admin-views/monitoring/sections/search.blade.php' => [
                'number_format($task[\'age_hours\'], 1)',
            ],
            'resources/views/admin-views/monitoring/sections/server.blade.php' => [
                'number_format($core[\'usage_pct\'], 1)',
                'number_format($cores[\'average_pct\'], 1)',
                'number_format($cores[\'busiest_pct\'], 1)',
            ],
            'resources/views/admin-views/monitoring/sections/sla.blade.php' => [
                'number_format($seconds / 3600, 1)',
                'number_format($seconds / 60, 1)',
                'number_format($seconds, 1)',
                'number_format((float) $row[\'budget_probes\'], 2)',
                'number_format((float) $value / 60, 1)',
                'number_format((float) $value, 1)',
                'number_format((float) $value, 1)',
                'number_format((float) $value, 3, \'.\', \',\')',
            ],
            'resources/views/admin-views/monitoring/sections/synthetics.blade.php' => [
                'number_format((float) $value, 1)',
                'number_format((float) $value, 2, \'.\', \',\')',
            ],
            'resources/views/admin-views/monitoring/sections/timeline.blade.php' => [
                'number_format((int) $value / 60, 1)',
            ],
            'resources/views/admin-views/monitoring/sections/traces.blade.php' => [
                'number_format($trace[\'memory_peak_kb\'] / 1024, 1)',
                'number_format((int) $value / 1000, 2)',
            ],
            'resources/views/admin-views/monitoring/sections/web-vitals.blade.php' => [
                'number_format((float) $value, 1, \'.\', \',\')',
            ],
        ],
        'a key or an exact figure that is compared or stored, printed for nobody' => [
            'app/Console/Commands/OrderTaxRowsReconcileCommand.php' => [
                'number_format($amount, 4, \'.\', \'\')',
            ],
            'app/Console/Commands/RefundOriginalPaymentPreviewCommand.php' => [
                'number_format($amount, 3, \'.\', \'\')',
            ],
            'app/Services/Accounting/Odoo/OdooThreeWayReconciliation.php' => [
                'number_format((float) $lines->sum(\'operational_cost_invoice_items.amount\'), 6, \'.\', \'\')',
                'number_format((float) $query->sum(\'amount\'), 6, \'.\', \'\')',
            ],
            'app/Services/Shipping/DestinationShippingCost.php' => [
                'number_format($amount, 3, \'.\', \'\')',
            ],
            'app/Services/Storefront/RefundFromOriginalPayment.php' => [
                'number_format((float) $value, 8, \'.\', \'\')',
            ],
            'app/Services/Storefront/RefundPayout.php' => [
                'number_format((float) $amount, 8, \'.\', \'\')',
            ],
            'app/Services/Wallet/Reconciliation/BalanceReconciler.php' => [
                'number_format((float) $value, 8, \'.\', \'\')',
            ],
            'app/Services/Wallet/Reconciliation/WalletPaymentMatcher.php' => [
                'number_format($amount, 4, \'.\', \'\')',
            ],
            'resources/themes/default/auction/web-views/product/_product-details.blade.php' => [
                'number_format((float)$r, 2, \'.\', \'\')',
            ],
            'resources/views/admin-views/analytics/sections/_metric.blade.php' => [
                'number_format((float) $metric[\'value\'], 2)',
            ],
        ],
        'a share, a rate or a count' => [
            'app/Console/Commands/StorefrontCurrencyReadinessCommand.php' => [
                'number_format($rate[\'rate\'], 3, \'.\', \'\')',
            ],
            'app/Services/MyFatoorah/Money.php' => [
                'number_format($units / 100, 2)',
            ],
            'app/Services/Storefront/StorefrontTaxApproval.php' => [
                'number_format($rate[\'rate\'], 3, \'.\', \'\')',
            ],
            'app/Services/Theme/Experience/ExperienceStyles.php' => [
                'number_format($percent / 100, 2, \'.\', \'\')',
            ],
            'resources/themes/default/web-views/partials/_flash-deal.blade.php' => [
                'number_format($flashDealsPercentage, 2)',
                'number_format($flashDealsPercentage, 2)',
            ],
            'resources/themes/default/web-views/partials/_top-sellers.blade.php' => [
                'number_format($vendorData->products_count/1000 , 1)',
                'number_format($vendorData->review_count/1000 , 1)',
            ],
            'resources/themes/default/web-views/products/partials/_flash-deal-countdown.blade.php' => [
                'number_format($flashDealsPercentage, 2)',
            ],
            'resources/themes/default/web-views/seller-view/sellers.blade.php' => [
                'number_format($vendorItem[\'products_count\']/1000 , 1)',
                'number_format($vendorItem[\'review_count\']/1000 , 1)',
            ],
            'resources/views/admin-views/marketplace/exchange-rates.blade.php' => [
                'number_format((float) $h->new_rate, 6)',
                'number_format((float) $h->old_rate, 6)',
            ],
            'resources/views/admin-views/marketplace/payouts.blade.php' => [
                'number_format($payout->exchange_rate, 6)',
            ],
            'resources/views/admin-views/marketplace/seller-scorecard.blade.php' => [
                'number_format(((float) $v) * 100, 1)',
            ],
            'resources/views/admin-views/marketplace/sla.blade.php' => [
                'number_format(((float) $v) * 100, 1)',
                'number_format((float) $b->actual_value, 2)',
                'number_format((float) $b->threshold, 1)',
            ],
            'resources/views/admin-views/report/seller-product-sale.blade.php' => [
                'number_format(($order->total_refund_amount / $order->total_order_amount) * 100, 2)',
            ],
            'resources/views/file-exports/vendor-report.blade.php' => [
                'number_format(($order->total_refund_amount / $order->total_order_amount) * 100, 2)',
            ],
            'resources/views/seller-views/home.blade.php' => [
                'number_format($kpi[\'value\'], 1)',
                'number_format((float) $row[\'limit\'] * 100, 1)',
                'number_format((float) $row[\'value\'] * 100, 1)',
                'number_format((float) $row[\'value\'] * 100, 1)',
            ],
            'resources/views/seller-views/inventory/index.blade.php' => [
                'number_format($cover, 1)',
                'number_format($cover, 1)',
                'number_format($daily, 1)',
            ],
            'resources/views/vendor-views/marketplace/seller-center.blade.php' => [
                'number_format(((float) $x) * 100, 1)',
            ],
            'resources/views/vendor-views/marketplace/seller-scorecard.blade.php' => [
                'number_format(((float) $v) * 100, 1)',
            ],
            'resources/views/vendor-views/order/partials/_seller-earning.blade.php' => [
                'number_format($rule[\'percentage\'], 2)',
            ],
        ],
        'the text a provider of payments or parcels asks for' => [
            'app/Http/Controllers/Admin/Order/DeliverySyriaDispatchController.php' => [
                'number_format($estimate, 2, \'.\', \'\')',
                'number_format($estimate, 2, \'.\', \'\')',
                'number_format($estimate, 2, \'.\', \'\')',
            ],
            'app/Utils/OrderManager.php' => [
                'number_format($deliveryCost, 2, \'.\', \'\')',
                'number_format($deliveryCost, 2, \'.\', \'\')',
                'number_format($deliveryCost, 2, \'.\', \'\')',
            ],
            'resources/views/payment/senang-pay.blade.php' => [
                'number_format(\\App\\Services\\Payments\\CurrencyMinorUnit::inWholeUnits( amount: $payment_data->payment_amount, currencyCode: $payment_data->currency_code, ), 2, \'.\', \'\')',
            ],
        ],
        'a rating' => [
            'app/Http/Controllers/RestAPI/v1/ProductController.php' => [
                'number_format($product->rating[0]->average, 2, \'.\', \' \')',
            ],
            'app/Http/Controllers/RestAPI/v2/delivery_man/DeliveryManController.php' => [
                'number_format($delivery_man->rating[0]->average, 2, \'.\', \' \')',
            ],
            'app/Http/Controllers/RestAPI/v3/seller/ProductController.php' => [
                'number_format($product->rating[0]->average, 2, \'.\', \' \')',
            ],
            'app/Utils/ProductManager.php' => [
                'number_format($rating / $totalRating, 2)',
            ],
            'app/Utils/product.php' => [
                'number_format($rating / $totalRating, 2)',
            ],
            'resources/themes/default/web-views/partials/_top-sellers.blade.php' => [
                'number_format($vendorData->average_rating,1)',
            ],
            'resources/themes/default/web-views/seller-view/sellers.blade.php' => [
                'number_format($vendorItem[\'average_rating\'],1)',
            ],
            'resources/themes/default/web-views/users-profile/account-details/delivery-man-info.blade.php' => [
                'number_format($avg_rating,1)',
                'number_format($order->deliveryManReview?->rating ,1)',
            ],
            'resources/themes/default/web-views/users-profile/account-details/seller-info.blade.php' => [
                'number_format($avg_rating, 1)',
                'number_format($avg_rating, 1)',
            ],
            'resources/views/admin-views/deal/clearance-sale/vendor-offers.blade.php' => [
                'number_format($vendor[\'average_rating\'],1)',
            ],
            'resources/views/admin-views/delivery-man/list.blade.php' => [
                'number_format($deliveryMen->rating[0]->average, 2, \'.\', \' \')',
            ],
            'resources/views/admin-views/delivery-man/rating.blade.php' => [
                'number_format($averageRating, 2, \'.\', \' \')',
            ],
            'resources/views/admin-views/delivery-man/view.blade.php' => [
                'number_format($dm->rating[0]->average, 2, \'.\', \' \')',
            ],
            'resources/views/admin-views/marketplace/seller-scorecard.blade.php' => [
                'number_format($c[\'avg_rating\'], 2)',
            ],
            'resources/views/admin-views/product/view.blade.php' => [
                'number_format($product->rating[0]->average, 2, \'.\', \' \')',
            ],
            'resources/views/admin-views/report/all-product.blade.php' => [
                'number_format($product->rating[0]->average, 2, \'.\', \' \')',
            ],
            'resources/views/admin-views/system/partials/_users.blade.php' => [
                'number_format($deliveryMan[\'review_avg_rating\'] ?? 0.00, 2, \'.\', \' \')',
            ],
            'resources/views/file-exports/delivery-man-list.blade.php' => [
                'number_format($item->rating[0]->average, 1, \'.\', \' \')',
            ],
            'resources/views/file-exports/delivery-man-order-history.blade.php' => [
                'number_format($data[\'delivery_man\']?->rating[0]?->average, 1)',
            ],
            'resources/views/file-exports/product-list.blade.php' => [
                'number_format($item->rating[0]->average,2)',
            ],
            'resources/views/file-exports/product-report-export.blade.php' => [
                'number_format($item->rating[0]->average,2)',
            ],
            'resources/views/theme-sections/partials/vendor-card.blade.php' => [
                'number_format($shop->average_rating, 1)',
            ],
            'resources/views/theme-sections/types/vendor_showcase.blade.php' => [
                'number_format($shop->average_rating, 1)',
            ],
            'resources/views/vendor-views/delivery-man/list.blade.php' => [
                'number_format($deliveryMan->rating[0]->average, 2, \'.\', \' \')',
            ],
            'resources/views/vendor-views/delivery-man/rating.blade.php' => [
                'number_format($averageRatting, 2, \'.\', \' \')',
            ],
            'resources/views/vendor-views/marketplace/seller-scorecard.blade.php' => [
                'number_format($card[\'avg_rating\'], 2)',
            ],
            'resources/views/vendor-views/partials/_top-rated-delivery-man.blade.php' => [
                'number_format($deliveryMan[\'review_avg_rating\'] ?? 0.00, 2, \'.\', \' \')',
            ],
            'resources/views/vendor-views/product/view.blade.php' => [
                'number_format($product->rating[0]->average, 2, \'.\', \' \')',
            ],
            'resources/views/vendor-views/report/all-product.blade.php' => [
                'number_format($product->rating[0]->average, 2, \'.\', \' \')',
            ],
        ],
        'not an amount' => [
            'app/Models/ThemeAsset.php' => [
                'number_format($bytes / 1024 / 1024, 1)',
                'number_format($bytes / 1024, 1)',
            ],
            'app/Services/Media/MediaSpecification.php' => [
                'number_format($kilobytes / 1024, 1, \'.\', \'\')',
                'number_format($this->width / $this->height, 2, \'.\', \'\')',
            ],
            'app/Services/Seo/SitemapHreflangGenerator.php' => [
                'number_format((float) $entry[\'priority\'], 1)',
            ],
            'resources/views/installation/step1.blade.php' => [
                'number_format((float)phpversion(), 2, \'.\', \'\')',
            ],
        ],
        'the rule of before, answered only while gcc.payments.myfatoorah_amounts_in_the_currencys_minor_unit is off' => [
            'app/Services/MyFatoorah/Money.php' => [
                'number_format($amount, 2)',
                'number_format($amount, 2)',
            ],
        ],
        'loyalty points' => [
            'app/Traits/OrderEditManager.php' => [
                'number_format($loyaltyPointReward, 2)',
            ],
        ],
        'a figure cut to thousands or millions, 12.4K' => [
            'app/Utils/currency.php' => [
                'number_format($div, 1)',
            ],
        ],
    ],
    'scripts' => [
        'a script or a widget of the bought theme that no page shows' => [
            'public/assets/back-end/js/admin/dashboard.js' => [
                'currencySymbol + value',
                'currencySymbol + value',
            ],
            'public/assets/back-end/js/demo/chart-area-demo.js' => [
                '\'$\' +',
                '.toFixed(0)',
            ],
            'public/assets/back-end/js/demo/chart-bar-demo.js' => [
                '\'$\' +',
                '.toFixed(0)',
            ],
            'public/assets/front-end/js/theme.js' => [
                '"$" +',
            ],
            'public/js/app.js' => [
                '\'$\' +',
                '\'$\' +',
                '\'$\' +',
            ],
        ],
        'a size, a share or a position on the screen' => [
            'public/assets/front-end/auction/js/auction-product-details.js' => [
                '.toFixed(4)',
            ],
            'public/assets/lavkoo-panels/js/media-guide.js' => [
                '.toFixed(1)',
                '.toFixed(2)',
            ],
            'public/assets/lavkoo/js/media.js' => [
                '.toFixed(1)',
            ],
            'public/assets/lavkoo/js/signature.js' => [
                '.toFixed(3)',
            ],
            'public/assets/new/back-end/js/translate.js' => [
                '.toFixed(2)',
            ],
            'resources/views/theme-sections/home.blade.php' => [
                '.toFixed(2)',
            ],
        ],
    ],
];
