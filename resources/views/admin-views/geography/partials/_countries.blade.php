{{-- What is here of each of these countries. Expects $rows and $id. --}}
@if ($rows->isNotEmpty())
    <div class="k-table-wrap"><table class="k-table k-table--folds k-world__countries" id="{{ $id }}">
        <thead><tr><th>{{ translate('country') }}</th><th>{{ translate('places') }}</th><th>{{ translate('by_level') }}</th><th>{{ translate('levels_missing') }}</th><th>{{ translate('last_import') }}</th></tr></thead>
        <tbody>
            @foreach ($rows as $one)
                <tr data-k-words="{{ mb_strtolower($one['name'] . ' ' . $one['code']) }}">
                    <td class="k-cell--key"><a href="{{ route('admin.geography.import.country', $one['code']) }}"><x-k.flag :market="$one['code']" :size="20" /> <b>{{ $one['name'] }}</b></a></td>
                    <td data-k-name="{{ translate('places') }}" class="k-num">{{ number_format($one['places']) }}</td>
                    <td data-k-name="{{ translate('by_level') }}"><span class="k-world__levels">@foreach ($one['levels'] as $code => $many)<span>{{ translate('level_' . $code) }} <b class="k-num">{{ number_format($many) }}</b></span>@endforeach</span></td>
                    <td data-k-name="{{ translate('levels_missing') }}">@if ($one['released_at'] === null)<x-k.badge>{{ translate('not_brought_in_yet') }}</x-k.badge>@elseif ($one['held'])<x-k.badge tone="warning">{{ translate('waits_for_you') }}</x-k.badge>@elseif ($one['lacks'] !== [])<x-k.badge tone="warning">@foreach ($one['lacks'] as $code){{ translate('level_' . $code) }}@unless ($loop->last), @endunless @endforeach</x-k.badge>@elseif ($one['is_old'])<x-k.badge>{{ translate('older_than_half_a_year') }}</x-k.badge>@else — @endif</td>
                    <td data-k-name="{{ translate('last_import') }}">{{ $one['released_at'] ? dateForItsReaders(date: $one['released_at'], format: 'j F Y') : '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table></div>
@endif
