@props(['pages'])
{{-- The pages of a list, whichever way they are read. Nothing when there is one. --}}
@if ($pages->hasPages())
    <nav aria-label="{{ translate('pages_of_the_list') }}" {{ $attributes }}>
        <ul class="lk-pager">
            @foreach ($pages->onEachSide(1)->linkCollection() as $page)
                @php($way = $loop->first ? 'previous' : ($loop->last ? 'next' : null))
                <li @class(['is-way' => $way, 'is-off' => !$page['url']])>
                    @if ($page['active'])<span aria-current="page">{{ $page['label'] }}</span>
                    @elseif (!$page['url'])<span @if ($way) aria-hidden="true" @endif>@if ($way)<x-lk.icon :name="$way === 'next' ? 'chevron-end' : 'chevron-start'" directional />@else{{ $page['label'] }}@endif</span>
                    @else<a href="{{ $page['url'] }}" @if ($way) aria-label="{{ translate($way) }}" rel="{{ $way === 'next' ? 'next' : 'prev' }}" @endif>@if ($way)<x-lk.icon :name="$way === 'next' ? 'chevron-end' : 'chevron-start'" directional />@else{{ $page['label'] }}@endif</a>@endif
                </li>
            @endforeach
        </ul>
    </nav>
@endif
