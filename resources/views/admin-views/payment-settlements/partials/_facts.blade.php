{{-- Four facts, each known by itself: one of them is never read out of another. --}}
<ol class="k-settle__facts">
    @foreach ([
        [translate('the_customer_paid'), $standing->isPaid],
        [translate('the_provider_transferred'), $standing->isTransferred],
        [translate('the_bank_received'), $standing->isReceived],
        [translate('odoo_has_it'), $standing->isInOdoo],
    ] as [$name, $fact])
        <li class="is-{{ $fact->value }}"><i aria-hidden="true"></i><span>{{ $name }}</span><b>{{ $fact->inWords() }}</b></li>
    @endforeach
</ol>
