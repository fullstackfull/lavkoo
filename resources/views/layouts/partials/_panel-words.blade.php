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
    ];
@endphp
<script type="application/json" id="k-panel-words">@json($panelWords)</script>
