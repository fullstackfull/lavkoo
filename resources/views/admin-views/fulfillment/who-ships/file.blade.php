@php
    use App\Models\DirectFile;
    use App\Services\Fulfillment\Centre\LogisticsRight;
    use App\Services\Fulfillment\Centre\LogisticsRights;
    use App\Services\Fulfillment\Centre\MarketOfAnAccount;
    use App\Services\Fulfillment\Providers\Direct\DirectFileDesk;

    $mayBook = app(LogisticsRights::class)->may(right: LogisticsRight::Book, country: MarketOfAnAccount::of($standing));
    $isTaken = $file->state === DirectFile::TAKEN;
    $fresh = (int) ($counts[DirectFileDesk::NEW] ?? 0);
    $isOfSteps = $file->kind === DirectFileDesk::STEPS;
@endphp
@extends('layouts.admin.app')

@section('title', $file->name)

@section('content')
    <div class="content container-fluid k-by-hand">
        @include('admin-views.fulfillment.who-ships._head', ['open' => 'files'])

        <section class="k-pane k-night k-stage k-looked">
            <div><h2><bdi>{{ $file->name }}</bdi></h2><p>{{ translate('direct_file_' . $file->kind) }}. {{ translate($isTaken ? 'this_file_was_taken' : 'nothing_has_changed_yet') }}</p></div>
            <ul>@foreach ($counts as $verdict => $many)<li><b class="k-num">{{ number_format($many) }}</b> {{ translate('direct_row_' . $verdict) }}</li>@endforeach</ul>
            @if (!$isTaken && $fresh > 0 && $mayBook)
                <form method="POST" action="{{ route('admin.fulfillment-providers.who-ships.files.take', [$standing->account->provider, $standing->account->id, $file->id]) }}">@csrf<x-k.button variant="primary" type="submit">{{ translate('take_the_new_lines') }}: <span class="k-num">{{ number_format($fresh) }}</span></x-k.button></form>
            @endif
        </section>

        <x-k.pane :title="translate('lines')">
            <div class="k-table-wrap">
                <table class="k-table k-table--folds">
                    <thead><tr><th class="k-table__num">{{ translate('line') }}</th><th>{{ translate($isOfSteps ? 'waybill_number' : 'our_number_of_the_parcel') }}</th><th>{{ translate($isOfSteps ? 'status' : 'waybill_number') }}</th><th>{{ translate('result_of_the_line') }}</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td class="k-table__num"><span class="k-num">{{ $row->line }}</span></td>
                                <td><bdi class="k-num" dir="ltr">{{ ($isOfSteps ? $row->waybill_number : $row->reference) ?? '—' }}</bdi></td>
                                <td class="k-cell--grows">
                                    @if ($isOfSteps)<bdi dir="ltr">{{ $row->state_word ?? '—' }}</bdi>@if ($row->happened_at) <span class="k-note">{{ dateForItsReaders(date: $row->happened_at, format: 'j M Y H:i') }}</span>@endif
                                    @else<bdi class="k-num" dir="ltr">{{ $row->waybill_number ?? '—' }}</bdi>@endif
                                </td>
                                <td><x-k.badge :tone="match ($row->verdict) { DirectFileDesk::NEW => 'success', DirectFileDesk::REPEATED => 'neutral', default => 'danger' }">{{ translate('direct_row_' . $row->verdict) }}</x-k.badge></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $rows->links() }}
        </x-k.pane>
    </div>
@endsection
