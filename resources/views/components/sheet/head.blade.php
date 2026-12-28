{{-- The rows above the headings of a sheet: its title, and one row for each group of facts with a name in A and the facts from C on. A fact nobody gave stays away.
     Two facts of one name are given as [name, value], so that neither hides the other, and a value without a name of its own stands alone. --}}
@props(['title', 'facts' => []])
<tr>
    <th>{{ $title }}</th>
</tr>
@foreach ($facts as $name => $cells)
    <tr>
        <th>{{ $name }}</th>
        <th></th>
        @foreach (array_is_list($cells) ? $cells : [$cells] as $pairs)
            <th>
                @forelse (array_filter($pairs ?? [], fn (mixed $value): bool => filled($value)) as $what => $value)
                    @php([$called, $said] = is_array($value) ? $value : [is_int($what) ? null : $what, $value])
                    {{ $called === null ? '' : $called . ': ' }}{{ $said }}
                    @unless ($loop->last)
                        <br>
                    @endunless
                @empty
                    {{ $pairs === null ? '' : translate('all') }}
                @endforelse
            </th>
        @endforeach
    </tr>
@endforeach
