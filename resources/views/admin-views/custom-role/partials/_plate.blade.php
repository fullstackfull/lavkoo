{{-- What the role that is being written opens, followed tick by tick. Expects `held`. --}}
<div class="k-roleplate" data-k-roleplate>
    <b dir="auto" data-k-mirror="name"></b>
    @include('admin-views.custom-role.partials._corridor', ['open' => $held])
    <p><small>{{ translate('doors_that_open') }}</small><span class="k-num" data-k-count="doors"></span></p>
    <p><small>{{ translate('rights_given_by_name') }}</small><span class="k-num" data-k-count="rights"></span></p>
</div>
