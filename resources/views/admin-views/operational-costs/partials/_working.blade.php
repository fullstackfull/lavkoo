{{-- The figures a cost was worked out from. Expects $lines (list<CostWorking>). --}}
<dl class="k-working">
    @foreach ($lines as $line)
        <div data-working="{{ $line->key }}" @if ($line->stored !== '') data-stored="{{ $line->stored }}" @endif><dt>{{ $line->name }}</dt>
            <dd>
                @if ($line->parts === [])<bdi class="k-num">{{ $line->said }}</bdi>@endif
                @foreach ($line->parts as $part)
                    @include('admin-views.operational-costs.partials._working', ['lines' => $part])
                @endforeach
            </dd></div>
    @endforeach
</dl>
