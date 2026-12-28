@php
    $panelWords = [
        'search' => translate('search'),
        'view' => translate('view'),
        'edit' => translate('edit'),
        'delete' => translate('delete'),
        'download' => translate('download'),
        'print' => translate('print'),
        'copy' => translate('copy'),
        'close' => translate('close'),
        'add' => translate('add'),
        'back' => translate('previous'),
        'forward' => translate('next'),
        'format' => translate('text_format'),
        'choose' => translate('select'),
        'whole_period' => translate('whole_period'),
        'start_of_the_period' => translate('start_of_the_period'),
        'end_of_the_period' => translate('end_of_the_period'),
        'has_not_come_yet' => translate('has_not_come_yet'),
        'orders' => translate('orders'),
        'no_orders_yet' => translate('no_orders_yet'),
        'busiest_time' => translate('busiest_time'),
        'failed' => translate('the_figures_did_not_arrive'),
        'retry' => translate('retry'),
        'pin' => translate('pin'),
        'did_not_open' => translate('it_did_not_open'),
    ];
@endphp
<script type="application/json" id="k-panel-words">@json($panelWords)</script>
