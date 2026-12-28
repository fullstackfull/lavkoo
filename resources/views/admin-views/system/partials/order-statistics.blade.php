@include('admin-views.system.partials._lines-of-a-period', [
    'title' => translate('Order_Statistics'),
    'lines' => [translate('inhouse') => $inHouseOrderEarningArray, translate('vendor') => $vendorOrderEarningArray],
])
