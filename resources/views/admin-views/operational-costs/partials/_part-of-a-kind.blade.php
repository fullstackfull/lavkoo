{{-- One component of a kind of cost and its entries. Expects $part and $whole (CostStep), $range (the parameters of the period) and $currency. --}}
@use('App\Enums\OperationalCosts\CostComponent')
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Services\OperationalCosts\Reports\CostStep')
@php $costComponent = CostComponent::tryFrom($part->key); @endphp
<li style="--k-wide:{{ CostStep::share(part: $part->estimated, whole: $whole->estimated) }};--k-sure:{{ $part->settledShare() }}">
    <a href="{{ route('admin.operational-costs.entries.index', ['component' => $part->key] + $range) }}">{{ $costComponent ? translate($costComponent->labelKey()) : $part->key }}</a>
    <i class="k-cost-bar" aria-hidden="true"><i></i></i>
    <b class="k-num">{{ CostFormat::amount($part->estimated, $currency) }}</b>
    <small>@if ($part->pendingActual > 0)<span>{{ translate('pending') }}: {{ $part->pendingActual }}</span>@endif @if ($part->missing > 0)<span class="is-unknown">{{ translate('missing') }}: {{ $part->missing }}</span>@endif @if ($part->disputed > 0)<span class="is-contested">{{ translate('disputed') }}: {{ $part->disputed }}</span>@endif</small>
</li>
