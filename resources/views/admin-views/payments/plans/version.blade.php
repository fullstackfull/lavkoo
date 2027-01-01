@extends('layouts.admin.app')

@section('title', translate('versions') . ' ' . $open->number)

@section('content')
    <x-k.area name="payments" />
    <x-k.area name="pay-plans" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('versions') . ' ' . $open->number" />
        @include('admin-views.payments.plans._head', ['here' => static fn (string $key): string => route('admin.payments.plans.index', ['market' => $key])])
        <div class="k-pay-page">
            @include('admin-views.payments.plans._versions', ['openNumber' => $open->number])
            <div class="k-pay-page__work">
                <section class="k-pane k-pay-pad">
                    <h2 class="k-title">{{ translate('what_this_version_changed') }}</h2>
                    @if ($open->words)<p class="k-pay-quiet">{{ $open->words }}</p>@endif
                    @include('admin-views.payments.plans._changes')
                </section>
                @if ($open->number !== $draft->inForce->number && $mayWrite)
                    <form action="{{ route('admin.payments.plans.version.back', ['number' => $open->number]) }}" method="post" class="k-pay-keep">
                        @csrf<input type="hidden" name="market" value="{{ $market->key }}"><p>{{ translate('it_replaces_your_draft_and_counts_when_you_publish_it') }}</p><x-k.button type="submit">{{ translate('go_back_to_this_version') }}</x-k.button>
                    </form>
                @endif
            </div>
        </div>
    </div>
@endsection
