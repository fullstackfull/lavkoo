@php
    use App\Services\Address\AddressCountry;
    use App\Services\Fulfillment\Centre\LogisticsRight;
    use App\Services\Fulfillment\Centre\LogisticsRights;
    use App\Services\Fulfillment\Centre\MarketOfAnAccount;

    $mayChange = app(LogisticsRights::class)->may(right: LogisticsRight::Accounts, country: MarketOfAnAccount::of($standing));
    $to = static fn (string $step): string => route('admin.fulfillment-providers.who-ships.roads.' . $step, array_filter([$standing->account->provider, $standing->account->id, 'service' => $service]));
    $day = static fn (mixed $date): ?string => $date ? dateForItsReaders(date: $date, format: 'j F Y') : null;
    $open = collect($roads)->filter(static fn (array $road): bool => $road['answer']->isOpen)->count();
@endphp
@extends('layouts.admin.app')

@section('title', $standing->name())

@section('content')
    <div class="content container-fluid">
        @include('admin-views.fulfillment.who-ships._head', ['open' => 'roads'])

        <div class="k-roads__top">
            <p>{{ translate('a_road_is_open_only_where_all_three_say_yes') }} {{ translate('open_roads') }}: <b class="k-num">{{ $open }}</b></p>
            @if ($mayChange)<x-k.button variant="secondary" icon="plus" data-bs-toggle="modal" data-bs-target="#k-new-road">{{ translate('write_down_a_road') }}</x-k.button>@endif
        </div>

        @if ($roads === [])
            <x-k.empty scene="rings_link" :title="translate('no_road_is_written_down_yet')" :text="translate('no_road_is_written_down_yet_help')" />
        @else
            @foreach (['road' => 'the_roads_of_the_account', 'cash' => 'cash_at_the_door'] as $what => $title)
                <section @class(['k-pane', 'k-ways', 'k-ways--cash' => $what === 'cash'])>
                    <h2 class="k-title">{{ translate($title) }}</h2>
                    @if ($what === 'cash')<p class="k-note">{{ translate('cash_at_the_door_help') }}</p>@endif
                    <div class="k-ways__names" aria-hidden="true"><span>{{ translate('from_and_to') }}</span><span>{{ translate('what_the_terms_say') }}</span><span>{{ translate('what_was_proved_on_the_account') }}</span><span>{{ translate('what_you_chose') }}</span><span>{{ translate('so_it_is') }}</span></div>
                    <ul>
                        @foreach ($roads as $road)
                            @php
                                $answer = $road['answer'];
                                $row = $road['row'];
                                $isCash = $what === 'cash';
                                $isOpen = $isCash ? $answer->takesCash : $answer->isOpen;
                                $reasons = $isCash ? $answer->cashReasons : $answer->reasons;
                            @endphp
                            <li @class(['is-open' => $isOpen])>
                                <div class="k-ways__road">
                                    <b>{{ AddressCountry::readable($answer->from) }}</b><i aria-hidden="true"></i><b><span class="visually-hidden">{{ translate('to') }}</span> {{ AddressCountry::readable($answer->to) }}</b>
                                    @if ($mayChange && !$isCash)<button class="k-link" type="button" data-bs-toggle="modal" data-bs-target="#k-road-{{ $loop->index }}">{{ translate('write_what_is_known') }}</button>@endif
                                </div>
                                <div data-name="{{ translate('what_the_terms_say') }}">@include('admin-views.fulfillment.who-ships._fact', ['said' => $isCash ? ($row?->cash_terms_say ?? $road['documented']?->cash) : $answer->termsSay, 'note' => $isCash ? null : ($day($row?->terms_read_on ?? $road['documented']?->evidence->readOn))])</div>
                                <div data-name="{{ translate('what_was_proved_on_the_account') }}">@include('admin-views.fulfillment.who-ships._fact', ['said' => $isCash ? $row?->cash_is_proved : $answer->proved, 'note' => $isCash ? $row?->cash_proof : $row?->proof])</div>
                                <div data-name="{{ translate('what_you_chose') }}">@include('admin-views.fulfillment.who-ships._choice', ['said' => $isCash ? $row?->cash_is_chosen : $answer->chosen, 'action' => $to('choose')])</div>
                                <div data-name="{{ translate('so_it_is') }}" class="k-ways__so">
                                    <x-k.badge :tone="$isOpen ? 'success' : 'neutral'">{{ translate($isOpen ? 'it_is_open' : 'closed') }}</x-k.badge>
                                    @if ($isOpen && $isCash && $answer->mostCash)<small>{{ translate('most_cash_for_a_parcel') }}: <span class="k-num">{{ amountWithCode($answer->mostCash, (string) $answer->cashCurrency) }}</span></small>@endif
                                    @if (!$isOpen && $reasons !== [])<small>{{ $reasons[0]->repair() }}</small>@endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        @endif
    </div>

    @if ($mayChange)
        <x-k.dialog id="k-new-road" :title="translate('write_down_a_road')" :of="$standing->name()" :lead="translate('writing_opens_nothing')" size="wide">
            <form method="POST" action="{{ $to('write') }}">@csrf @include('admin-views.fulfillment.who-ships._road-facts', ['id' => 'k-new', 'road' => null])</form>
        </x-k.dialog>
        @foreach ($roads as $road)
            <x-k.dialog :id="'k-road-' . $loop->index" :title="translate('write_what_is_known')" :of="AddressCountry::readable($road['answer']->from) . ' / ' . AddressCountry::readable($road['answer']->to)" :lead="translate('writing_opens_nothing')" size="wide">
                <form method="POST" action="{{ $to('write') }}">@csrf @include('admin-views.fulfillment.who-ships._road-facts', ['id' => 'k-road-' . $loop->index, 'road' => $road])</form>
            </x-k.dialog>
        @endforeach
    @endif
@endsection
