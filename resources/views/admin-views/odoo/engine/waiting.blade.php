@extends('layouts.admin.app')

@section('title', translate('waits_for_a_person'))

@php
    $kinds = ['approvals' => [translate('odoo_approvals_wait'), 'check-circle', translate('odoo_an_approval_is_for_these_values_only')], 'unknown' => [translate('odoo_writes_with_an_unknown_end'), 'help', translate('odoo_look_in_odoo_and_say_what_is_there')], 'conflicts' => [translate('odoo_values_changed_on_both_sides'), 'scale', translate('odoo_which_of_the_two_holds')], 'events' => [translate('odoo_events_that_found_no_way'), 'send', translate('odoo_repair_the_reason_and_send_them_again')], 'heard' => [translate('odoo_records_that_found_no_place'), 'download', translate('odoo_tie_them_or_let_them_be_read_again')]];
    $of = fn ($row): string => trim($row->local_type . ' #' . $row->local_id . ' ' . $row->local_line);
    $streamOf = fn ($row): string => isset($streams[$row->scope_id]) ? sideBySide([$streams[$row->scope_id]['name'], $streams[$row->scope_id]['row']->company_name]) : translate('odoo_no_stream_was_settled');
    $open = $streams->filter(fn (array $stream): bool => $stream['row']->is_open);
@endphp

@section('content')
    <x-k.area name="odoo" />
    <x-k.area name="connections" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('waits_for_a_person')" />
        @include('admin-views.odoo.engine._menu')

        <nav class="k-pane k-night k-stage k-stream k-desk-trays" aria-label="{{ translate('waits_for_a_person') }}">
            <h2>{{ translate(array_sum($counts) > 0 ? 'odoo_what_no_machine_may_decide' : 'odoo_nothing_waits_for_you') }}</h2>
            <ol>
                @foreach ($kinds as $one => [$words, $icon])
                    <li @class(['is-chosen' => $kind === $one, 'is-none' => ! $counts[$one], 'is-waiting' => $counts[$one]])><a href="{{ route('admin.accounting.odoo.shops.waiting.index', array_filter(['kind' => $one, 'stream' => $streamId])) }}" @if ($kind === $one) aria-current="true" @endif><span><x-k.icon :name="$icon" :size="22" /></span><b class="k-num">{{ $counts[$one] }}</b><small>{{ $words }}</small></a></li>
                @endforeach
            </ol>
            <p>{{ $kinds[$kind][2] }}</p>
        </nav>

        @if ($rows->isEmpty())
            <x-k.empty scene="rings" :title="translate('odoo_nothing_waits_here')" :text="translate('odoo_nothing_waits_here_help')" />
        @else
            <ol class="k-leaflets">
                @foreach ($rows as $row)
                    <li class="k-leaflet is-waiting">
                        <span class="k-leaflet__mark"><x-k.icon :name="$kinds[$kind][1]" :size="20" /></span>
                        @if ($kind === 'approvals')
                            <div class="k-leaflet__said"><b><bdi>{{ $of($row) }}</bdi>@if ($row->amount !== null): <bdi class="k-num">{{ \App\Http\Controllers\Admin\OperationalCosts\CostFormat::amount($row->amount, $row->currency) }}</bdi>@endif</b><p><code dir="ltr">{{ $row->name }}</code> <code dir="ltr">{{ $row->kind }}</code></p><small>{{ $streamOf($row) }}</small></div>
                            <div class="k-leaflet__side"><time>{{ dateForItsReaders($row->created_at, 'j M Y, H:i') }}</time>@if ($row->local_version !== '')<span>{{ translate('version') }}: <bdi>{{ $row->local_version }}</bdi></span>@endif</div>
                            <div class="k-leaflet__do">
                                <form method="POST" action="{{ route('admin.accounting.odoo.shops.waiting.approval', $row->id) }}">@csrf<input type="hidden" name="is_given" value="1"><x-k.step-up id="odoo-yes-{{ $row->id }}" /><button class="k-btn k-btn--primary k-btn--sm" type="submit">{{ translate('approve') }}</button></form>
                                <form method="POST" action="{{ route('admin.accounting.odoo.shops.waiting.approval', $row->id) }}">@csrf<input type="hidden" name="is_given" value="0"><input class="form-control" type="text" name="reason" maxlength="190" required placeholder="{{ translate('reason') }}" aria-label="{{ translate('reason') }}"><x-k.step-up id="odoo-no-{{ $row->id }}" /><button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('refuse') }}</button></form>
                            </div>
                        @elseif ($kind === 'unknown')
                            <div class="k-leaflet__said"><b><bdi>{{ $of($row) }}</bdi></b><p><code dir="ltr">{{ $row->name }}</code> @include('admin-views.odoo.engine._why', ['code' => $row->reason])</p><small>{{ $streamOf($row) }}</small></div>
                            <div class="k-leaflet__side"><span><code dir="ltr">{{ $row->model }}</code></span><time>{{ dateForItsReaders($row->sent_at, 'j M Y, H:i') }}</time></div>
                            <div class="k-leaflet__do">
                                <form method="POST" action="{{ route('admin.accounting.odoo.shops.waiting.unknown', $row->id) }}">@csrf<input type="hidden" name="is_there" value="1"><h3>{{ translate('odoo_it_is_in_odoo') }}</h3><input class="form-control" type="number" min="1" name="remote_id" required placeholder="{{ translate('odoo_number_in_odoo') }}" aria-label="{{ translate('odoo_number_in_odoo') }}"><input class="form-control" type="text" name="reason" maxlength="190" required placeholder="{{ translate('odoo_what_you_found') }}" aria-label="{{ translate('odoo_what_you_found') }}"><button class="k-btn k-btn--primary k-btn--sm" type="submit">{{ translate('odoo_it_is_this_one') }}</button></form>
                                <form method="POST" action="{{ route('admin.accounting.odoo.shops.waiting.unknown', $row->id) }}">@csrf<input type="hidden" name="is_there" value="0"><h3>{{ translate('odoo_it_is_not_in_odoo') }}</h3><input class="form-control" type="text" name="reason" maxlength="190" required placeholder="{{ translate('odoo_where_you_looked') }}" aria-label="{{ translate('odoo_where_you_looked') }}"><button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('odoo_it_may_be_sent_again') }}</button></form>
                            </div>
                        @elseif ($kind === 'conflicts')
                            <div class="k-leaflet__said"><b><bdi>{{ $of($row) }}</bdi>: <code dir="ltr">{{ $row->field }}</code></b><p>{{ translate('odoo_both_agreed_on') }}: <bdi>{{ $row->agreed === 'null' || $row->agreed === null ? '—' : $row->agreed }}</bdi></p><small>{{ $streamOf($row) }}</small></div>
                            <div class="k-leaflet__side"><span>{{ \App\Services\Odoo\Engine\Words::domain($row->domain) }}</span><time>{{ dateForItsReaders($row->updated_at, 'j M Y, H:i') }}</time></div>
                            <div class="k-leaflet__do k-scales">
                                @foreach (['shop' => [translate('odoo_the_shop_says'), $row->here], 'odoo' => [translate('odoo_odoo_says'), $row->there]] as $wins => [$words, $value])
                                    <form method="POST" action="{{ route('admin.accounting.odoo.shops.waiting.conflict', $row->id) }}">@csrf<input type="hidden" name="wins" value="{{ $wins }}"><input type="hidden" name="shown" value="{{ \App\Services\Odoo\Engine\WaitingRoom::shown($row) }}"><h3>{{ $words }}</h3><p><bdi>{{ \Illuminate\Support\Str::limit((string) $value, 300) }}</bdi></p><button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('odoo_this_one_holds') }}</button></form>
                                @endforeach
                            </div>
                        @elseif ($kind === 'events')
                            <div class="k-leaflet__said"><b><bdi>{{ $of($row) }}</bdi></b><p>@include('admin-views.odoo.engine._why', ['code' => $row->reason])</p><small>{{ $streamOf($row) }}</small></div>
                            <div class="k-leaflet__side"><span>{{ \App\Services\Odoo\Engine\Words::domain($row->domain) }}</span><span><code dir="ltr">{{ $row->name }}</code></span><span>{{ translate('attempts') }}: <span class="k-num">{{ $row->attempts }}</span></span><time>{{ dateForItsReaders($row->created_at, 'j M Y, H:i') }}</time></div>
                            <div class="k-leaflet__do">
                                @if ($row->scope_id === null)
                                    <form method="POST" action="{{ route('admin.accounting.odoo.shops.waiting.event', $row->id) }}">@csrf<input type="hidden" name="do" value="stream"><select class="form-select" name="stream" aria-label="{{ translate('odoo_a_stream') }}">@foreach ($open as $id => $stream)<option value="{{ $id }}">{{ sideBySide([$stream['name'], $stream['row']->company_name]) }}</option>@endforeach</select><button class="k-btn k-btn--primary k-btn--sm" type="submit">{{ translate('odoo_it_belongs_here') }}</button></form>
                                @else
                                    <form method="POST" action="{{ route('admin.accounting.odoo.shops.waiting.event', $row->id) }}">@csrf<input type="hidden" name="do" value="again"><button class="k-btn k-btn--primary k-btn--sm" type="submit"><x-k.icon name="refresh" :size="15" />{{ translate('try_again') }}</button></form>
                                @endif
                                <form method="POST" action="{{ route('admin.accounting.odoo.shops.waiting.event', $row->id) }}">@csrf<input type="hidden" name="do" value="leave"><input class="form-control" type="text" name="reason" maxlength="190" required placeholder="{{ translate('odoo_why_it_need_not_be_told') }}" aria-label="{{ translate('odoo_why_it_need_not_be_told') }}"><button class="k-btn k-btn--ghost k-btn--sm" type="submit">{{ translate('odoo_leave_it_out') }}</button></form>
                            </div>
                        @else
                            <div class="k-leaflet__said"><b><code dir="ltr">{{ $row->model }}</code> <bdi class="k-num">#{{ $row->remote_id }}</bdi></b><p>@if ($row->reason)@include('admin-views.odoo.engine._why', ['code' => $row->reason])@else{{ match ($row->result) { 'conflict' => translate('odoo_would_be_in_conflict'), 'needs_tying' => translate('odoo_would_wait_for_a_tie'), default => translate('odoo_would_be_refused') } }}@endif</p><small>{{ $streamOf($row) }}</small></div>
                            <div class="k-leaflet__side"><span>{{ \App\Services\Odoo\Engine\Words::domain($row->domain) }}</span><time>{{ dateForItsReaders($row->updated_at, 'j M Y, H:i') }}</time></div>
                            <div class="k-leaflet__do">
                                <form method="POST" action="{{ route('admin.accounting.odoo.shops.waiting.heard', $row->id) }}">@csrf<button class="k-btn k-btn--secondary k-btn--sm" type="submit"><x-k.icon name="refresh" :size="15" />{{ translate('odoo_read_it_again') }}</button></form>
                                @if ($row->result === 'needs_tying')<a class="k-btn k-btn--primary k-btn--sm" href="{{ route('admin.accounting.odoo.shops.ties.index', ['stream' => $row->scope_id]) }}">{{ translate('odoo_what_is_which') }}</a>@endif
                            </div>
                        @endif
                    </li>
                @endforeach
            </ol>
            <div class="k-books__pages">{{ $rows->links() }}</div>
        @endif
    </div>
@endsection
