{{-- Works on many products, one under the other. Expects $works. --}}
@inject('words', 'App\Services\Catalog\Works\WordsOfAWork')
<table class="k-table">
    <thead><tr><th>{{ translate('what_was_done') }}</th><th class="k-table__num">{{ translate('products') }}</th><th>{{ translate('by') }}</th><th>{{ translate('status') }}</th></tr></thead>
    <tbody>
    @foreach ($works as $work)
        <tr>
            <td><a class="k-table__key" href="{{ route('admin.products.in-bulk.show', $work) }}">{{ $words->of($work) }}</a></td>
            <td class="k-table__num"><span class="k-num">{{ number_format($work->total) }}</span></td>
            <td>{{ $work->by_name }}<time class="k-table__under" datetime="{{ $work->created_at->toIso8601String() }}">{{ dateForItsReaders($work->created_at, 'j F Y, g:i A') }}</time></td>
            <td><x-k.badge :tone="$words->tone($work)">{{ $words->state($work) }}</x-k.badge></td>
        </tr>
    @endforeach
    </tbody>
</table>
