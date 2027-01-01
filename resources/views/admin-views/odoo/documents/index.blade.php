@extends('layouts.admin.app')

@use('App\Enums\Odoo\DocumentState')
@use('App\Services\Odoo\Documents\Desk\DocumentWords')

@section('title', translate('odoo_documents'))

@section('content')
    <x-k.area name="connections" />
    <x-k.area name="odoo-documents" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('odoo_documents')" :subtitle="translate('odoo_documents_subtitle')" />
        @include('admin-views.odoo.engine._menu')
        @include('admin-views.odoo.documents._ways')

        @if (!$stands)
            <x-k.empty scene="receipt" :title="translate('odoo_no_documents_here')" :text="translate('odoo_no_documents_here_help')" />
        @else
            @php
                $looks = [
                    DocumentState::Waiting->value => ['icon' => 'hourglass', 'look' => 'is-waiting'],
                    DocumentState::Draft->value => ['icon' => 'edit', 'look' => 'is-waiting'],
                    DocumentState::Differs->value => ['icon' => 'alert', 'look' => 'is-returned'],
                    DocumentState::Posted->value => ['icon' => 'check', 'look' => 'is-sent'],
                    DocumentState::Cancelled->value => ['icon' => 'close', 'look' => ''],
                ];
                $address = static fn (array $other): string => route('admin.accounting.odoo.documents.index', array_filter($other + ['order' => $orderId]));
                $money = static fn (?string $amount, string $currency): string => $amount === null ? '—' : $currency . ' ' . amountWithoutCode(amount: $amount, currencyCode: $currency);
            @endphp
            @if (!$isOn)<x-k.word>{{ translate('odoo_documents_are_off') }}</x-k.word>@endif

            <nav class="k-pane k-night k-stage k-stream k-stream--five" aria-label="{{ translate('odoo_documents') }}">
                <h2>{{ translate('odoo_documents_on_their_way') }}</h2>
                <ol>
                    @foreach ($looks as $name => $drawn)
                        <li @class([$drawn['look'], 'is-chosen' => $state?->value === $name, 'is-none' => $counts[$name] === 0])>
                            <a href="{{ $address(['state' => $state?->value === $name ? null : $name]) }}" @if ($state?->value === $name) aria-current="true" @endif>
                                <span><x-k.icon :name="$drawn['icon']" :size="22" /></span>
                                <b class="k-num">{{ number_format($counts[$name]) }}</b>
                                <small>{{ DocumentWords::state(DocumentState::from($name)) }}</small>
                            </a>
                        </li>
                    @endforeach
                </ol>
                @if ($state !== null || $reason !== null || $orderId !== null)<p><a href="{{ route('admin.accounting.odoo.documents.index') }}">{{ translate('show_all') }}</a></p>@endif
            </nav>

            @if ($reasons->isNotEmpty())
                <section class="k-pane k-held-back" aria-labelledby="k-documents-held">
                    <h2 id="k-documents-held">{{ translate('odoo_what_holds_them_back') }}</h2>
                    <p>{{ translate('odoo_what_holds_them_back_help') }}</p>
                    <x-k.facts lines>
                        @foreach ($reasons as $code => $total)
                            <div><dt><a href="{{ $address(['reason' => $code]) }}" @if ($reason === $code) aria-current="true" @endif>{{ DocumentWords::reason($code) }}</a></dt><dd class="k-num">{{ number_format($total) }}</dd></div>
                        @endforeach
                    </x-k.facts>
                </section>
            @endif

            @if ($documents->isEmpty())
                <x-k.empty scene="receipt" :title="translate('odoo_no_documents_here')" :text="translate('odoo_no_documents_here_help')" />
            @else
                <ol class="k-leaflets">
                    @foreach ($documents as $document)
                        <li @class(['k-leaflet', $looks[$document->state->value]['look']])>
                            <span class="k-leaflet__mark"><x-k.icon :name="$looks[$document->state->value]['icon']" :size="20" /></span>
                            <div class="k-leaflet__said">
                                <b>{{ DocumentWords::kind($document->kind) }} <bdi dir="ltr">{{ $document->number ?: '#' . $document->ref_id }}</bdi></b>
                                <p>{{ DocumentWords::state($document->state) }}</p>
                                @if ($document->order_id)<p>{{ translate('order') }} <bdi dir="ltr" class="k-num">#{{ $document->order_id }}</bdi></p>@endif
                                @if ($document->reason)<p>{{ translate('reason') }}: {{ DocumentWords::reason($document->reason) }} @if ($document->reason_about)<code dir="ltr">{{ $document->reason_about }}</code>@endif</p>@endif
                            </div>
                            <div class="k-leaflet__side">
                                <span>{{ translate('odoo_amount_in_the_shop') }}: <span class="k-num">{{ $money($document->amount_told, $document->currency) }}</span></span>
                                <span>{{ translate('odoo_amount_there') }}: <span class="k-num">{{ $money($document->amount_total, $document->currency) }}</span></span>
                                @if ($document->amount_open !== null)<span>{{ translate('odoo_amount_still_open') }}: <span class="k-num">{{ $money($document->amount_open, $document->currency) }}</span></span>@endif
                                @if ($isOn && !in_array($document->state, [DocumentState::Posted, DocumentState::Cancelled], true))
                                    <form method="POST" action="{{ route('admin.accounting.odoo.documents.ask-again', $document->id) }}">@csrf<button class="k-btn k-btn--secondary k-btn--sm" type="submit"><x-k.icon name="refresh" :size="15" />{{ translate('odoo_ask_about_it_again') }}</button></form>
                                @endif
                                @if (in_array($document->id, $withCopy, true))
                                    <form method="POST" action="{{ route('admin.accounting.odoo.documents.copy', $document->id) }}">@csrf<button class="k-btn k-btn--secondary k-btn--sm" type="submit"><x-k.icon name="download" :size="15" />{{ translate('odoo_copy_of_the_invoice') }}</button></form>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
                <div class="k-books__pages">{{ $documents->links() }}</div>
            @endif
        @endif
    </div>
@endsection
