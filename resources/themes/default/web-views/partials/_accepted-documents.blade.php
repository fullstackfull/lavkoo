@foreach ($acceptedDocuments ?? [] as $position => $document)
@foreach ($document as $field => $value)
<input type="hidden" class="accepted-document-field" name="accepted_documents[{{ $position }}][{{ $field }}]" value="{{ $value }}" disabled>
@endforeach
@endforeach
