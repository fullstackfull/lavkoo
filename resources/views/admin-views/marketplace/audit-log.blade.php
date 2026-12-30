@extends('layouts.admin.app')

@section('title', translate('audit_log'))

@php
    $isFiltered = array_filter($filters) !== [];
@endphp

@section('content')
    <x-k.area name="trade" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('audit_log')" :subtitle="translate('nothing_can_be_changed_here_it_is_only_read')" />

        <form method="get" class="k-asking">
            <fieldset>
                <legend>{{ translate('who_did_it') }}</legend>
                <x-k.choose for="actor_type" look="words">
                    <x-k.choice value="" :chosen="($filters['actor_type'] ?? '') === ''">{{ translate('all') }}</x-k.choice>
                    @foreach (['admin', 'seller', 'customer', 'system'] as $actor)
                        <x-k.choice :value="$actor" :chosen="($filters['actor_type'] ?? '') === $actor">{{ translate($actor) }}</x-k.choice>
                    @endforeach
                </x-k.choose>
                <select class="form-control" id="actor_type" name="actor_type" aria-label="{{ translate('actor') }}" onchange="this.form.submit()">
                    <option value="">{{ translate('all') }}</option>
                    @foreach (['admin', 'seller', 'customer', 'system'] as $actor)
                        <option value="{{ $actor }}" {{ ($filters['actor_type'] ?? '') === $actor ? 'selected' : '' }}>{{ translate($actor) }}</option>
                    @endforeach
                </select>
            </fieldset>
            <x-k.field :label="translate('in_what_area')" for="module">
                <select class="form-control" id="module" name="module" onchange="this.form.submit()">
                    <option value="">{{ translate('all') }}</option>
                    @foreach ($modules as $module)
                        <option value="{{ $module }}" {{ ($filters['module'] ?? '') === $module ? 'selected' : '' }}>{{ translateIfKnown($module) }}</option>
                    @endforeach
                </select>
            </x-k.field>
            <x-k.field :label="translate('search')" for="search">
                <input type="search" class="form-control" id="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="{{ translate('actor_action_or_record') }}">
            </x-k.field>
            <button class="k-btn k-btn--secondary"><x-k.icon name="search" :size="16" />{{ translate('filter') }}</button>
        </form>

        @forelse ($days as $day => $told)
            <section class="k-day-of-trail">
                <h2>
                    @if ($day === now()->toDateString())
                        {{ translate('today') }}
                    @elseif ($day === now()->subDay()->toDateString())
                        {{ translate('yesterday') }}
                    @else
                        {{ dateForItsReaders($day, 'j M Y') }}
                    @endif
                </h2>
                <ol>
                    @foreach ($told as $deed)
                        @include('admin-views.marketplace.partials._deed', ['told' => $deed['first'], 'more' => $deed['more']])
                    @endforeach
                </ol>
            </section>
        @empty
            <x-k.empty scene="candle_out" :title="$isFiltered ? translate('nothing_like_this_is_written_down') : translate('no_activity_recorded_yet')">
                @if ($isFiltered)
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('admin.marketplace.audit-log') }}">{{ translate('all') }}</a></x-slot:action>
                @endif
            </x-k.empty>
        @endforelse

        @if (method_exists($entries, 'links')) {!! $entries->links() !!} @endif

        @if ($trailIsSealed)
            @include('admin-views.marketplace.partials._what-the-seals-prove', ['tie' => $newestTie])
        @endif
    </div>
@endsection
