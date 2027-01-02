@extends('layouts.admin.app')

@section('title', translate('odoo_who_changed_what'))

@php
    $icons = ['stopped' => 'pause', 'engine_off' => 'power', 'engine_on' => 'power', 'stop_lifted' => 'play', 'tied' => 'link', 'untied' => 'unlink', 'policy_changed' => 'sliders', 'approval_given' => 'check', 'approval_refused' => 'close', 'conflict_decided' => 'scale'];
    $names = collect($streams)->mapWithKeys(fn (array $stream): array => [$stream['row']->id => sideBySide([$stream['name'], $stream['row']->company_name])]);
    $plain = fn (mixed $value): string => is_scalar($value) || $value === null ? (string) (is_bool($value) ? (int) $value : $value) : json_encode($value, JSON_UNESCAPED_UNICODE);
@endphp

@section('content')
    <x-k.area name="odoo" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('odoo_who_changed_what')" />
        @include('admin-views.odoo.engine._menu')

        @if (count($streams) > 1)
            <form method="GET" action="{{ route('admin.accounting.odoo.shops.trail') }}" class="k-diary__ask">
                <select class="form-select" name="scope" aria-label="{{ translate('odoo_a_stream') }}"><option value="">{{ translate('odoo_every_stream') }}</option>@foreach ($names as $id => $name)<option value="{{ $id }}" @selected((int) ($asked['scope'] ?? 0) === $id)>{{ $name }}</option>@endforeach</select>
                <button class="k-btn k-btn--secondary" type="submit">{{ translate('show') }}</button>
            </form>
        @endif

        @if ($lines->isEmpty())
            <x-k.empty scene="candle_out" :title="translate('odoo_nobody_changed_anything_yet')" :text="translate('odoo_every_change_is_written_here')" />
        @else
            <div class="k-diary">
                @foreach ($lines->groupBy(fn ($line): string => $line->created_at->toDateString()) as $ofTheDay)
                    <section><h2>{{ dateForItsReaders($ofTheDay[0]->created_at, 'j M Y') }}</h2>
                        <x-k.story>
                            @foreach ($ofTheDay as $line)
                                <x-k.moment :name="\App\Services\Odoo\Engine\Words::trail($line->what) ?? $line->what" :when="sideBySide(array_filter([$line->created_at->format('H:i'), trim(($line->admin?->f_name ?? $line->admin?->name) . ' ' . $line->admin?->l_name) ?: translate('the_system')]))" :icon="$icons[$line->what] ?? 'edit'">
                                    @if ($line->of !== '')<p><bdi>{{ $line->what === 'policy_changed' || $line->what === 'preview_accepted' ? \App\Services\Odoo\Engine\Words::domain($line->of) : $line->of }}</bdi></p>@endif
                                    @if (isset($names[$line->scope_id]))<p><small>{{ $names[$line->scope_id] }}</small></p>@endif
                                    @if ($line->reason)<p><bdi><q>{{ $line->reason }}</q></bdi></p>@endif
                                    @php $keys = array_filter(array_keys(($line->before ?? []) + ($line->after ?? [])), fn ($key): bool => $plain($line->before[$key] ?? null) !== $plain($line->after[$key] ?? null)); @endphp
                                    @if ($keys !== [])<details><summary>{{ translate('odoo_what_it_was_and_what_it_is') }}</summary><dl dir="ltr">@foreach ($keys as $key)<div><dt>{{ $key }}</dt><dd><del>{{ \Illuminate\Support\Str::limit($plain($line->before[$key] ?? null), 200) }}</del> <ins>{{ \Illuminate\Support\Str::limit($plain($line->after[$key] ?? null), 200) }}</ins></dd></div>@endforeach</dl></details>@endif
                                </x-k.moment>
                            @endforeach
                        </x-k.story>
                    </section>
                @endforeach
            </div>
            <div>{{ $lines->links() }}</div>
        @endif
    </div>
@endsection
