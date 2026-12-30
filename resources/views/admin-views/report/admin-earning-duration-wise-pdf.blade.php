@use('App\Services\Reports\PeriodInWords')
<x-paper :title="translate('admin_Earning_Report')" :subject="PeriodInWords::of(period: $earning_data['duration'])">
    <x-paper.answer :figures="[translate('total_Earning') => $inTheMoneyOfItsRow($earning_data['total_earning'])]"/>
    <x-paper.facts :facts="[translate('duration') => PeriodInWords::of(period: $earning_data['duration'])]"/>
    <x-paper.rows :rows="[
        translate('in-house_earning') => $inTheMoneyOfItsRow($earning_data['inhouse_earning']),
        translate('admin_Commission') => $inTheMoneyOfItsRow($earning_data['admin_commission']),
        translate('earning_From_Shipping') => $inTheMoneyOfItsRow($earning_data['shipping_earn']),
        translate('deliveryman_incentive') => $inTheMoneyOfItsRow($earning_data['deliveryman_incentive']),
        translate('discount_Given') => $inTheMoneyOfItsRow($earning_data['discount_given']),
        translate('total_tax') => $inTheMoneyOfItsRow($earning_data['total_tax']),
        translate('refund_Given') => $inTheMoneyOfItsRow($earning_data['refund_given']),
    ]" :measures="[
        translate('in-house_earning') => $earning_data['inhouse_earning'],
        translate('admin_Commission') => $earning_data['admin_commission'],
        translate('earning_From_Shipping') => $earning_data['shipping_earn'],
        translate('deliveryman_incentive') => $earning_data['deliveryman_incentive'],
        translate('discount_Given') => $earning_data['discount_given'],
        translate('total_tax') => $earning_data['total_tax'],
        translate('refund_Given') => $earning_data['refund_given'],
    ]" :total="[translate('total_Earning') => $inTheMoneyOfItsRow($earning_data['total_earning'])]"/>
</x-paper>
