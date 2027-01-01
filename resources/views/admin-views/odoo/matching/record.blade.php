@extends('layouts.admin.app')

@section('title', translate('odoo_matching_find_a_record'))

@section('content')
    <x-k.area name="matching" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('odoo_matching_find_a_record')" :subtitle="translate('odoo_matching_find_a_record_help')" />
        @include('admin-views.odoo.matching._way')
        <form method="get" action="{{ route('admin.accounting.odoo.matching.record') }}" class="k-pane k-match-freeze">
            <x-k.field :label="translate('type')" for="type" required><select class="form-control" id="type" name="type" required>@foreach ($types as $type)<option value="{{ $type }}" @selected(($asked['type'] ?? '') === $type)>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'type', code: $type) }}</option>@endforeach</select></x-k.field>
            <x-k.field :label="translate('the_number')" for="number" required><input class="form-control" dir="ltr" id="number" name="number" maxlength="80" required value="{{ $asked['number'] ?? '' }}"></x-k.field>
            <x-k.button type="submit" variant="primary" icon="search">{{ translate('search') }}</x-k.button>
        </form>
        @if ($items?->isEmpty())
            <x-k.empty scene="search_none" :title="translate('odoo_matching_nothing_speaks_of_this_record')" :text="translate('odoo_matching_it_may_not_have_been_compared_yet')" />
        @elseif ($items)
            @include('admin-views.odoo.matching._rows', ['today' => now()])
        @endif
    </div>
@endsection
