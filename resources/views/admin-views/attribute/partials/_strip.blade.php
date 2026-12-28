{{-- One value as a paper test strip. A value of one market carries its flag; one that is off is grey. --}}
<span class="k-strip {{ $value->is_active ? '' : 'is-matt' }}" @if (!$value->is_active) data-k-tip="{{ translate('not_offered_now') }}" @endif>@if ($value->market !== '')<x-k.flag :market="$value->market" :size="15" />@endif <bdi>{{ $value->label ?: $value->value }}</bdi></span>
