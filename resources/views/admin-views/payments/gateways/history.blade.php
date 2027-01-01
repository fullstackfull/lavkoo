@extends('layouts.admin.app')

@section('title', translate('versions'))

@section('content')
    <x-k.area name="payments" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('versions')" />
        @include('admin-views.payments.gateways._head', ['current' => 'history'])
        @if ($open === null)
            <x-k.empty scene="rings_apart" :title="translate('nothing_was_published_yet')" />
        @else
            <div class="k-pay-page">
                <nav class="k-versions" aria-label="{{ translate('versions') }}">
                    @foreach ($versions as $version)
                        <a href="{{ route('admin.payments.gateways.history', ['version' => $version->version]) }}" @if ($version->version === $open->version) aria-current="page" @endif>
                            <b class="k-num">{{ $version->version }}</b><span>{{ $version->adminName ?? translate('not_known') }}</span>
                            <small>{{ $version->publishedAt === null ? '' : dateForItsReaders($version->publishedAt, 'j M، H:i') }}</small>
                        </a>
                    @endforeach
                </nav>
                <div class="k-pay-page__work">
                    <section class="k-pane k-pay-pad">
                        <h2 class="k-title">{{ translate('what_this_version_changed') }}</h2>
                        @if ($open->words)<p class="k-pay-quiet">{{ $open->words }}</p>@endif
                        @if ($changes === [])<p class="k-pay-quiet">{{ translate('nothing_in_your_markets') }}</p>@else @include('admin-views.payments.gateways._changes') @endif
                    </section>
                    @if ($open->version !== $draft->inForce->version && \App\Services\Payments\Panel\PaymentPanelPermissionService::canWriteADraft())
                        <form action="{{ route('admin.payments.gateways.history.back', ['version' => $open->version]) }}" method="post" class="k-pay-keep">
                            @csrf<p>{{ translate('it_replaces_your_draft_and_counts_when_you_publish_it') }}</p><x-k.button type="submit">{{ translate('go_back_to_this_version') }}</x-k.button>
                        </form>
                    @endif
                </div>
            </div>
        @endif
    </div>
@endsection
