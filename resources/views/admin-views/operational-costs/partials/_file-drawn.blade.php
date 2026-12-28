{{-- The file one is about to download, as a sheet: the names of its first columns over empty rows. Expects $report and $columns (list<string>, as they are read). --}}
<div class="k-file is-{{ $report }}" aria-label="{{ translate('the_file_holds') }}: {{ implode(', ', $columns) }}" role="img">
    <p>@foreach ($columns as $column)<b>{{ $column }}</b>@endforeach</p>
    @for ($row = 0; $row < 5; $row++)<p>@foreach ($columns as $column)<i></i>@endforeach</p>@endfor
</div>
