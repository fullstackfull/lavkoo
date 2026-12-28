{{-- The road of a purchase order: written, ordered, some of it came, all of it came. $o is the order; $said writes the words under the stops. --}}
@php
    $stops = ['draft' => 'it_is_written', 'ordered' => 'it_is_ordered', 'partially_received' => 'some_of_it_came', 'received' => 'all_of_it_came'];
    $at = array_search($o->status, array_keys($stops), true);
    $days = ['draft' => $o->created_at, 'ordered' => $o->ordered_at, 'received' => $o->received_at];
@endphp
@if ($o->status === 'canceled')
    <span class="k-travel is-stopped"><x-k.icon name="close" :size="15" />{{ translate('it_was_called_off') }}</span>
@else
    <ol @class(['k-travel', 'is-told' => $said ?? false]) @unless ($said ?? false) aria-label="{{ translate($stops[$o->status] ?? $o->status) }}" @endunless>
        @foreach ($stops as $stop => $word)
            <li @class(['is-done' => $loop->index < $at, 'is-here' => $loop->index === $at]) @if ($loop->index === $at) aria-current="step" @endif>
                @if ($said ?? false)<b>{{ translate($word) }}</b>@if ($loop->index <= $at && ($days[$stop] ?? null))<small>{{ dateForItsReaders($days[$stop], 'j M Y') }}</small>@endif @endif
            </li>
        @endforeach
        @unless ($said ?? false)<li class="k-travel__word">{{ translate($stops[$o->status] ?? $o->status) }}</li>@endunless
    </ol>
@endif
