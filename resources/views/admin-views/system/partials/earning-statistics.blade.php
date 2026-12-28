@include('admin-views.system.partials._lines-of-a-period', [
    'title' => translate('Earning_Statistics'),
    'lines' => [translate('inhouse') => $inHouseEarning, translate('vendor') => $vendorEarning, translate('commission') => $commissionEarn],
])
