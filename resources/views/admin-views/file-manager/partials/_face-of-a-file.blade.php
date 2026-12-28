{{-- A picture shows itself; every other file is a sheet of paper with its ending on it. --}}
@if ($file['type'] == 'image')
    <img src="{{ $itsAddress }}" alt="" loading="lazy">
@else
    <span class="k-paper-file" data-k-kind="{{ $file['type'] == 'application' ? $file['extension'] : $file['type'] }}"><bdi>{{ $file['extension'] ?: '—' }}</bdi></span>
@endif
