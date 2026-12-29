@extends('layouts.admin.app')

@section('title', translate('experiments'))

@section('content')
    @php $order = ['running' => 0, 'draft' => 1, 'stopped' => 2]; @endphp
    <x-k.area name="campaigns" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('experiments')" :subtitle="translate('show_some_visitors_another_version_of_a_section_each_visitor_always_sees_the_same_one')">
            <x-slot:actions>
                @if ($ready && $editable && $sections !== [])
                    <x-k.button variant="primary" icon="plus" data-k-make>{{ translate('new_experiment') }}</x-k.button>
                @endif
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.commerce._nav', ['current' => 'experiments'])

        @if (!$enabled)
            <x-k.word tone="warning">{{ translate('commerce_experience_is_switched_off') }}. {{ translate('until_then_every_visitor_sees_version_a') }}</x-k.word>
        @endif

        @if (!$ready)
            <x-k.empty scene="parcel" :title="translate('the_experiment_table_has_not_been_migrated_yet')">
                <x-slot:action><code dir="ltr">php artisan migrate</code></x-slot:action>
            </x-k.empty>
        @else
            @if (!$editable)
                <x-k.word>{{ translate('you_do_not_have_permission_to_edit_a_theme') }}</x-k.word>
            @elseif ($sections === [])
                <x-k.word tone="warning">{{ translate('publish_a_page_first_an_experiment_varies_a_section_shoppers_actually_see') }}</x-k.word>
            @else
                <x-k.maker :open="$experiments->isEmpty()">
                    @include('admin-views.commerce.partials._experiment-form')
                </x-k.maker>
            @endif

            @forelse ($experiments->sortBy(static fn ($experiment): int => $order[$experiment->status] ?? 3)->values() as $experiment)
                @include('admin-views.commerce.partials._experiment', ['onStage' => $loop->first])
            @empty
                <x-k.empty scene="lipstick_chart" :title="translate('no_experiments_yet')" :text="translate('try_another_title_or_picture_on_a_part_of_the_visitors_before_you_change_it_for_all')" />
            @endforelse
        @endif
    </div>
    @stack('commerce-windows')
@endsection
