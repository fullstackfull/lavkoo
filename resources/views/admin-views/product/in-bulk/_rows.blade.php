{{-- One product before and after, and its sizes under it when they differ. Expects $name, $before, $after, $reason and $say. --}}
@php $isOne = count($before) === 1; @endphp
@foreach ($before as $kind => $was)
    @continue(!$isOne && $kind === '')
    <tr @class(['is-refused' => $reason !== null])>
        <td class="k-cell--grows">
            @if ($isOne || $loop->first || ($loop->index === 1 && array_key_first($before) === ''))<b dir="auto">{{ $name }}</b>@endif
            @if (!$isOne)<span class="k-table__under" dir="auto">{{ $kind }}</span>@endif
            @if ($reason !== null && $loop->last)<span class="k-in-bulk__why">{{ translate($reason) }}</span>@endif
        </td>
        <td class="k-table__num"><span class="k-num">{{ $say($was) }}</span></td>
        <td class="k-table__num">@if ($reason === null && isset($after[$kind]))<b class="k-num">{{ $say($after[$kind]) }}</b>@else<span class="k-text-subtle">–</span>@endif</td>
    </tr>
@endforeach
