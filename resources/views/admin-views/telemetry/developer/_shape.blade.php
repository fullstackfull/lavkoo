@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- The fields of an answer, one inside the other. Only names and kinds: what stood in them is never kept. --}}
@php($inside = $shape['properties'] ?? $shape['items']['properties'] ?? [])
<ul class="k-nest">
    @foreach ($inside as $name => $field)
        @php($deeper = ($field['properties'] ?? $field['items']['properties'] ?? []) !== [])
        <li>
            @if ($deeper)<details @if (($depth ?? 0) < 1) open @endif><summary>@endif
            <code dir="ltr">{{ $name }}</code>
            <span>{{ Words::ofType(type: $field['type'] ?? 'mixed', format: $field['format'] ?? null) }}@if (($field['type'] ?? null) === 'array' && !$deeper && isset($field['items']['type'])): {{ Words::ofType(type: $field['items']['type'], format: $field['items']['format'] ?? null) }}@endif</span>
            @if (($field['nullable'] ?? false) || ($field['optional'] ?? false))<small>{{ translate('may_be_missing') }}</small>@endif
            @if ($deeper)</summary>@include('admin-views.telemetry.developer._shape', ['shape' => $field, 'depth' => ($depth ?? 0) + 1])</details>@endif
        </li>
    @endforeach
</ul>
