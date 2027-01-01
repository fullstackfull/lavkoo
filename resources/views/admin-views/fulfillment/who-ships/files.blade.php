@php
    use App\Http\Controllers\Admin\Fulfillment\WhoShips\FilesByHandController;
    use App\Models\DirectFile;
    use App\Services\Fulfillment\Centre\LogisticsRight;
    use App\Services\Fulfillment\Centre\LogisticsRights;
    use App\Services\Fulfillment\Centre\MarketOfAnAccount;
    use App\Services\Fulfillment\Providers\Direct\DirectFileDesk;

    $mayBook = app(LogisticsRights::class)->may(right: LogisticsRight::Book, country: MarketOfAnAccount::of($standing));
    $at = [$standing->account->provider, $standing->account->id];
    $to = static fn (string $step, array $more = []): string => route('admin.fulfillment-providers.who-ships.files.' . $step, [...$at, ...$more]);
@endphp
@extends('layouts.admin.app')

@section('title', $standing->name())

@section('content')
    <div class="content container-fluid k-by-hand">
        @include('admin-views.fulfillment.who-ships._head', ['open' => 'files'])

        <section class="k-pane k-night k-stage k-carried">
            <header><h2>{{ translate('you_carry_its_files') }}</h2><p>{{ translate('you_carry_its_files_help') }}</p></header>
            <ol>
                <li>
                    <h3>{{ translate('take_the_parcels_that_wait') }}</h3>
                    <p><b class="k-num">{{ number_format($waiting) }}</b> {{ translate('parcels_without_a_waybill') }}</p>
                    @if (!$isOpen)
                        <p class="k-kept__why">{{ translate('open_booking_as_a_simulation_to_get_this_file') }}</p>
                    @elseif ($mayBook && $waiting > 0)
                        <form method="POST" action="{{ $to('waiting') }}">@csrf
                            <x-k.button variant="primary" type="submit" name="as" value="xlsx">{{ translate('download_as_excel') }}</x-k.button>
                            <x-k.button variant="ghost" size="sm" type="submit" name="as" value="csv">CSV</x-k.button>
                        </form>
                        <p class="k-note">{{ translate('this_file_holds_names_and_addresses') }}</p>
                    @endif
                    @if ($inHand > 0)
                        <p><b class="k-num">{{ number_format($inHand) }}</b> {{ translate('parcels_in_a_file_that_wait_for_their_number') }}</p>
                        @if ($isOpen && $mayBook)
                            <form method="POST" action="{{ $to('waiting') }}">@csrf<input type="hidden" name="lost" value="1"><x-k.button variant="ghost" size="sm" icon="download" type="submit" name="as" value="xlsx">{{ translate('i_lost_the_file_give_it_again') }}</x-k.button></form>
                        @endif
                    @endif
                </li>
                @foreach (FilesByHandController::KINDS as $kind)
                    <li>
                        <h3>{{ translate('bring_back_' . $kind) }}</h3>
                        <p>{{ translate('bring_back_' . $kind . '_help') }}</p>
                        @if ($mayBook)
                            <form method="POST" action="{{ $to('look', [$kind]) }}" enctype="multipart/form-data">@csrf
                                <x-k.field :label="translate('file_of_the_company')" for="k-{{ $kind }}" :error="$errors->first($kind)"><input class="form-control" type="file" id="k-{{ $kind }}" name="{{ $kind }}" data-picture="parcels_by_hand" accept=".csv,.xlsx" required><x-media-guide for="parcels_by_hand" /></x-k.field>
                                <x-k.button type="submit">{{ translate('look_at_the_file') }}</x-k.button>
                            </form>
                            <form method="POST" action="{{ $to('empty', [$kind]) }}">@csrf<x-k.button variant="ghost" size="sm" icon="download" type="submit">{{ translate('an_empty_file_to_fill') }}</x-k.button></form>
                        @endif
                        @if ($kind === DirectFileDesk::STEPS)
                            <details><summary>{{ translate('words_for_the_state') }} <x-k.icon name="chevron-down" :size="16" /></summary><p><bdi dir="ltr">{{ implode(', ', DirectFileDesk::STATES) }}</bdi></p></details>
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>

        <x-k.pane :title="translate('files_you_brought')">
            @if ($files->isEmpty())
                <x-k.empty scene="rings" :title="translate('no_file_was_brought_yet')" />
            @else
                <div class="k-table-wrap">
                    <table class="k-table k-table--folds">
                        <thead><tr><th>{{ translate('name_of_the_file') }}</th><th>{{ translate('kind_of_the_file') }}</th><th class="k-table__num">{{ translate('lines') }}</th><th>{{ translate('status') }}</th></tr></thead>
                        <tbody>
                            @foreach ($files as $file)
                                <tr>
                                    <td class="k-cell--grows"><a href="{{ $to('file', [$file->id]) }}"><bdi>{{ $file->name }}</bdi></a><p class="k-note">{{ dateForItsReaders(date: $file->created_at, format: 'j M Y H:i') }}</p></td>
                                    <td>{{ translate('direct_file_' . $file->kind) }}</td>
                                    <td class="k-table__num"><span class="k-num">{{ number_format($file->rows_read) }}</span></td>
                                    <td>@if ($file->state === DirectFile::TAKEN)<x-k.badge tone="success">{{ translate('rows_taken') }}: <span class="k-num">{{ number_format($file->rows_taken) }}</span></x-k.badge>@else<x-k.badge tone="warning">{{ translate('only_looked_at') }}</x-k.badge>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-k.pane>
        @include('admin-views.fulfillment.who-ships._statements')
    </div>
@endsection
