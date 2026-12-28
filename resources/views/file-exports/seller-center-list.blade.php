<table>
    <thead>
    <x-sheet.head :title="$data['title']" :facts="[translate('filter_Criteria') => $data['facts']]"/>
    <tr>
        @foreach ($data['headings'] as $heading)
            <th>{{ $heading }}</th>
        @endforeach
    </tr>
    </thead>
    <tbody>
    @foreach ($data['rows'] as $row)
        <tr>
            @foreach ($row as $cell)
                <td>{{ $cell }}</td>
            @endforeach
        </tr>
    @endforeach
    </tbody>
</table>
