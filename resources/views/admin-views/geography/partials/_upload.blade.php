{{-- A file of places. Expects $country and $level where they are known already. --}}
<form method="POST" action="{{ route('admin.geography.import.upload') }}" enctype="multipart/form-data" class="k-world__upload">@csrf
    @if ($country ?? null)<input type="hidden" name="country" value="{{ $country }}">@endif
    @if ($level ?? null)<input type="hidden" name="level" value="{{ $level }}">@endif
    <x-k.field :label="translate('file')" for="places-file" name="file" required :error="$errors->first('file') ?: null" :hint="translate('formulas_in_the_file_are_never_run')"><input class="form-control" id="places-file" type="file" data-picture="places_file" name="file" accept=".csv,.tsv,.txt,.json,.ndjson,.xlsx,.zip,.gz" required><x-media-guide for="places_file" /></x-k.field>
    <div><x-k.button type="submit" icon="upload">{{ translate('upload_the_file') }}</x-k.button> <a href="{{ route('admin.geography.import.template') }}">{{ translate('download_an_empty_table') }}</a></div>
</form>
