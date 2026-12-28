@props(['pages'])
{{-- The pages of a list, whichever way they are read; a phone shows the ones beside this one and the last. Nothing when there is one. --}}
@if ($pages->hasPages())
    <nav aria-label="{{ translate('pages_of_the_list') }}" {{ $attributes }}>
        <ul class="lk-pager">
            @foreach ($pages->onEachSide(1)->linkCollection() as $page)
                @php($way = $loop->first ? 'previous' : ($loop->last ? 'next' : null))
                @php($far = !$way && (!is_numeric($page['label']) || abs((int) $page['label'] - $pages->currentPage()) > 1))
                @php($last = $far && (int) $page['label'] === $pages->lastPage())
                <li @class(['is-way' => $way, 'is-off' => !$page['url'], 'is-far' => $far && !$last, 'is-last' => $last])>
                    @if ($page['active'])<span aria-current="page">{{ $page['label'] }}</span>
                    @elseif (!$page['url'])<span @if ($way) aria-hidden="true" @endif>@if ($way)<x-lk.icon :name="$way === 'next' ? 'chevron-end' : 'chevron-start'" directional />@else{{ $page['label'] }}@endif</span>
                    @else<a href="{{ $page['url'] }}" @if ($way) aria-label="{{ translate($way) }}" rel="{{ $way === 'next' ? 'next' : 'prev' }}" @endif>@if ($way)<x-lk.icon :name="$way === 'next' ? 'chevron-end' : 'chevron-start'" directional />@else{{ $page['label'] }}@endif</a>@endif
                </li>
            @endforeach
        </ul>
    </nav>
@endif
