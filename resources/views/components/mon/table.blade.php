@props([
    'columns',      // the names over the columns
    'rows',         // rows of cells: a text, or text + href, share (a bar of so many per cent), tone, more (what the server says, unfolds under it), how (what has to be done, in the language of the reader, above it)
])
{{-- Figures in their columns; on a phone every row becomes a small sheet with the names beside the figures. The first column names the row. --}}
<table {{ $attributes->merge(['class' => 'k-routes']) }}>
    <thead><tr>@foreach ($columns as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($rows as $row)
        <tr>
            @foreach ($row as $place => $cell)
                @php $cell = is_array($cell) ? $cell : ['text' => $cell]; $isName = $loop->first; @endphp
                <{{ $isName ? 'th scope=row' : 'td' }} data-name="{{ $columns[$place] ?? '' }}" class="{{ isset($cell['share']) ? 'k-routes__bar' : '' }}" @if (!empty($cell['tone'])) data-tone="{{ $cell['tone'] }}" @endif>
                    @isset ($cell['share'])<i style="--k-share: {{ max(0, min(100, round($cell['share'], 1))) }}%" aria-hidden="true"></i>@endisset
                    @if (!empty($cell['href']))<a href="{{ $cell['href'] }}" dir="ltr">{{ $cell['text'] }}</a>
                    @elseif (isset($cell['more']))<details class="k-mr-says"><summary>{{ $cell['text'] }}</summary>@if (!empty($cell['how']))<p class="k-mr-says__how">{{ $cell['how'] }}</p>@endif <code dir="ltr">{{ $cell['more'] }}</code></details>
                    @elseif (isset($cell['share']))<b>{{ $cell['text'] }}</b>
                    @else<bdi>{{ $cell['text'] ?? '—' }}</bdi>@endif
                    @if (!empty($cell['small']))<span>{{ $cell['small'] }}</span>@endif
                </{{ $isName ? 'th' : 'td' }}>
            @endforeach
        </tr>
    @endforeach
    </tbody>
</table>
