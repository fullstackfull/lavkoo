{{-- What the instruments read and the room draws nowhere is named, not dropped. Normally nothing. --}}
@if (!empty($panel['unrendered']))
    <x-mon.fold :title="translate('read_but_not_drawn_here')" :said="count($panel['unrendered'])">
        <ul class="k-mr-names" dir="ltr">@foreach ($panel['unrendered'] as $reading)<li><code>{{ $reading['collector'] }}.{{ $reading['metric'] }}</code></li>@endforeach</ul>
    </x-mon.fold>
@endif
