{{-- A place as the carrier lists it. Expects $row (App\Models\ProviderCity) and $reasons, a list of keys. --}}
<div>
    <h4>{{ $row->name_ar ?: $row->name_en }}@if ($row->name_ar && $row->name_en) / <bdi dir="ltr">{{ $row->name_en }}</bdi>@endif</h4>
    <p>
        <span>{{ translate('places_their_number') }}: <b class="k-num">{{ $row->external_ref ?? ($row->scope_id ? translate('places_has_no_number') : $row->external_id) }}</b></span>
        @if ($row->region_name_ar || $row->region_name_en || $row->region_external_id)<span>{{ translate('places_under') }}: {{ $row->region_name_ar ?: $row->region_name_en }} @if ($row->region_external_id)<span class="k-num">{{ $row->region_external_id }}</span>@endif</span>@endif
        <span>{{ translate('places_coverage') }}: {{ translate('places_coverage_' . ($row->coverage ?? 'unknown')) }}</span>
        @if ($row->last_seen_at)<span>{{ translate('places_last_seen') }}: {{ $row->last_seen_at->diffForHumans() }}</span>@endif
    </p>
    @if ($reasons !== [])
        <p>@foreach ($reasons as $reason)<x-k.badge :tone="in_array($reason, ['place_name_written_the_same', 'place_parent_confirmed'], true) ? 'success' : (in_array($reason, ['place_parent_unknown', 'place_name_only_similar'], true) ? 'neutral' : 'warning')">{{ translate($reason) }}</x-k.badge>@endforeach</p>
    @endif
</div>
