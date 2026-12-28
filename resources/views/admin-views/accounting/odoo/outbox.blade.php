@extends('layouts.admin.app')

@section('title', translate('Odoo_Posting_Outbox'))

@php
    $posting = \App\Models\OdooPosting::class;
    // How a paper stands on its way to the bookkeeper, in one word; the whole sentence is under it.
    $stops = [
        $posting::PENDING => ['name' => translate('waits_its_turn'), 'icon' => 'hourglass', 'look' => 'is-waiting'],
        $posting::MAY_HAVE_POSTED => ['name' => translate('perhaps_arrived'), 'icon' => 'help', 'look' => 'is-waiting'],
        $posting::POSTED => ['name' => translate('arrived'), 'icon' => 'check', 'look' => 'is-sent'],
        $posting::FAILED => ['name' => translate('came_back'), 'icon' => 'undo', 'look' => 'is-returned'],
        $posting::NEEDS_REVIEW => ['name' => translate('waits_for_a_person'), 'icon' => 'user', 'look' => 'is-returned'],
        $posting::DEAD => ['name' => translate('laid_aside'), 'icon' => 'folder', 'look' => ''],
    ];
    $sources = ['order' => translate('order'), 'refund' => translate('refund')];
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Odoo_Posting_Outbox')">
            <x-slot:actions>
                <form method="POST" action="{{ route('admin.accounting.odoo.outbox.drain', $books) }}">
                    @csrf
                    <button class="k-btn k-btn--primary" type="submit" @disabled($connection === null)><x-k.icon name="send" :size="16" />{{ translate('odoo_work_a_batch') }}</button>
                </form>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.accounting.odoo._books-menu')

        <nav class="k-pane k-night k-stage k-stream" aria-label="{{ translate('odoo_outbox_subtitle') }}">
            <h2>{{ translate('papers_on_their_way_to_the_bookkeeper') }}</h2>
            <ol>
                @foreach ($counts as $stateKey => $total)
                    <li @class([$stops[$stateKey]['look'] ?? '', 'is-chosen' => $state === $stateKey, 'is-none' => ! $total])>
                        <a href="{{ route('admin.accounting.odoo.outbox.index', ($state === $stateKey ? [] : ['state' => $stateKey]) + $books) }}" title="{{ translate('odoo_posting_state_' . $stateKey) }}" @if ($state === $stateKey) aria-current="true" @endif>
                            <span><x-k.icon :name="$stops[$stateKey]['icon'] ?? 'file-text'" :size="22" /></span>
                            <b class="k-num">{{ $total }}</b>
                            <small>{{ $stops[$stateKey]['name'] ?? $stateKey }}</small>
                        </a>
                    </li>
                @endforeach
            </ol>
            @if ($state !== '' && isset($stops[$state]))<p>{{ translate('odoo_posting_state_' . $state) }} <a href="{{ route('admin.accounting.odoo.outbox.index', $books) }}">{{ translate('show_all') }}</a></p>@endif
        </nav>

        @if (($counts['needs_review'] ?? 0) > 0)
            <div class="k-refused is-told" role="note"><x-k.icon name="info" :size="20" /><p>{{ translate('odoo_needs_review_explainer') }}</p></div>
        @endif

        @if ($rows->isEmpty())
            <x-k.empty scene="parcel" :title="translate('odoo_nothing_here')" :text="translate('odoo_nothing_here_help')" />
        @else
            <ol class="k-leaflets">
                @foreach ($rows as $row)
                    <li @class(['k-leaflet', $stops[$row->state]['look'] ?? ''])>
                        <span class="k-leaflet__mark"><x-k.icon :name="$stops[$row->state]['icon'] ?? 'file-text'" :size="20" /></span>
                        <div class="k-leaflet__said">
                            <b>{{ $sources[$row->source_type] ?? str_replace('_', ' ', $row->source_type) }} <bdi dir="ltr" class="k-num">#{{ $row->source_id }}</bdi></b>
                            <p>{{ translate('odoo_posting_state_' . $row->state) }}</p>
                            {{-- A failure code is shown as it came: handing an unknown code to translate() would write it into the language files. --}}
                            @if ($row->failure_code || $row->failure_detail)<p>{{ translate('reason') }}: @if ($row->failure_code)<code dir="ltr">{{ $row->failure_code }}</code>@endif @if ($row->failure_detail)<bdi>{{ \Illuminate\Support\Str::limit($row->failure_detail, 160) }}</bdi>@endif</p>@endif
                        </div>
                        <div class="k-leaflet__side">
                            <span>{{ translate('odoo_reference') }}: <bdi dir="ltr">{{ $row->odoo_ref }}</bdi></span>
                            <span>{{ translate('odoo_entry') }}: <span class="k-num">{{ $row->odoo_move_id ?: '—' }}</span></span>
                            <span>{{ translate('attempts') }}: <span class="k-num">{{ $row->attempts }}</span></span>
                        </div>
                        @if ($row->state === \App\Models\OdooPosting::NEEDS_REVIEW)
                            {{-- The only two ways a person may end this state. Neither invents a figure. --}}
                            <div class="k-leaflet__do">
                                <form method="POST" action="{{ route('admin.accounting.odoo.outbox.found', $row->id) }}">
                                    @csrf
                                    <h3>{{ translate('it_stands_in_odoo') }}</h3>
                                    <input class="form-control" type="number" min="1" name="odoo_move_id" placeholder="{{ translate('odoo_entry_id') }}" aria-label="{{ translate('odoo_entry_id') }}" required>
                                    <input class="form-control" type="text" name="reason" placeholder="{{ translate('odoo_what_you_found') }}" aria-label="{{ translate('odoo_what_you_found') }}" required>
                                    <button class="k-btn k-btn--primary k-btn--sm" type="submit">{{ translate('odoo_odoo_has_it') }}</button>
                                </form>
                                <form method="POST" action="{{ route('admin.accounting.odoo.outbox.closed', $row->id) }}">
                                    @csrf
                                    <h3>{{ translate('it_does_not_stand_in_odoo') }}</h3>
                                    <input class="form-control" type="text" name="reason" placeholder="{{ translate('odoo_why_it_is_not_there') }}" aria-label="{{ translate('odoo_why_it_is_not_there') }}" required>
                                    <button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('odoo_it_is_not_there') }}</button>
                                </form>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif

        <div class="k-books__pages">{{ $rows->links() }}</div>
    </div>
@endsection
