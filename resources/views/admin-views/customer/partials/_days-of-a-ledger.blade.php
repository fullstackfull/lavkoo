{{-- The days a ledger of the customers is read for, and what else narrows it. Expects $address, $drawer, $usual, $dateRange, $kept, $without and $applied. --}}
<div class="k-days-asked">
    <nav class="k-segments" data-k-segments aria-label="{{ translate('period') }}">
        <a href="{{ $without('date') }}" @if (!$dateRange) aria-current="true" @endif>{{ translate('All_Time') }}</a>
        <a href="{{ route($address, ['date' => $usual['last_30_days']] + $kept) }}" @if ($dateRange === $usual['last_30_days']) aria-current="true" @endif>{{ translate('last_30_days') }}</a>
        <a href="{{ route($address, ['date' => $usual['this_month']] + $kept) }}" @if ($dateRange === $usual['this_month']) aria-current="true" @endif>{{ translate('this_month') }}</a>
        <a href="{{ route($address, ['date' => $usual['this_year']] + $kept) }}" @if ($dateRange === $usual['this_year']) aria-current="true" @endif>{{ translate('this_year') }}</a>
    </nav>
    @foreach ($applied as $name => [$label, $asked])
        <x-k.chip :key="$label" :without="$without($name)"><bdi>{{ $asked }}</bdi></x-k.chip>
    @endforeach
    <x-k.button variant="secondary" icon="filter" data-bs-toggle="offcanvas" :data-bs-target="'#' . $drawer">
        {{ translate('Filter') }}
        @if ($applied)<span class="k-count k-num">{{ count($applied) }}</span>@endif
    </x-k.button>
</div>
