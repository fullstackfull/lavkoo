{{-- What the fills of every cost drawing say. --}}
<ul class="k-cost-fills" aria-label="{{ translate('what_the_fills_mean') }}">
    <li><i class="is-sure" aria-hidden="true"></i>{{ translate('actual') }}</li>
    <li><i class="is-awaited" aria-hidden="true"></i>{{ translate('estimated') }}</li>
    @if ($unknown ?? true)<li><i class="is-unknown" aria-hidden="true"></i>{{ translate('missing') }}</li>@endif
</ul>
