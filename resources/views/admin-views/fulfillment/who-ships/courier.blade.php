@php
    use App\Models\DirectParcel;
    use App\Services\Fulfillment\Centre\LogisticsRight;
    use App\Services\Fulfillment\Centre\LogisticsRights;
    use App\Services\Fulfillment\Centre\MarketOfAnAccount;

    $market = MarketOfAnAccount::of($standing);
    $may = static fn (LogisticsRight $right): bool => app(LogisticsRights::class)->may(right: $right, country: $market);
    $mayBook = $may(LogisticsRight::Book);
    $mayCancel = $may(LogisticsRight::Cancel);
    $at = [$standing->account->provider, $standing->account->id];
    $to = static fn (string $step, array $more = []): string => route('admin.fulfillment-providers.who-ships.courier.' . $step, [...$at, ...$more]);
    $standsAt = static fn ($visit): string => $visit->cancel_state === DirectParcel::MADE ? 'cancelled' : $visit->state;
    $tones = ['asked' => 'warning', 'made' => 'success', 'refused' => 'danger', 'cancelled' => 'neutral'];
    $hours = ['ready_at' => 'parcels_are_ready_at', 'latest_at' => 'courier_comes_no_later_than', 'closes_at' => 'the_place_closes_at'];
@endphp
@extends('layouts.admin.app')

@section('title', $standing->name())

@section('content')
    <div class="content container-fluid k-by-hand">
        @include('admin-views.fulfillment.who-ships._head', ['open' => 'courier'])

        <section class="k-pane k-night k-stage k-visit">
            <header>
                <h2>{{ translate('the_courier_comes') }}</h2>
                <p><b class="k-num">{{ number_format($waiting->sum()) }}</b> {{ translate('booked_parcels_wait_for_the_courier') }}</p>
                <p>{{ translate('calling_off_a_visit_cancels_no_parcel') }}</p>
            </header>
            @if (!$mayAsk)
                <p class="k-kept__why">{{ translate('open_asking_for_the_courier_first') }} <a class="k-link" href="{{ route('admin.fulfillment-providers.who-ships.work', $at) }}">{{ translate('what_it_does') }}</a></p>
            @elseif ($waiting->isEmpty())
                <p class="k-kept__why">{{ translate('a_parcel_appears_here_once_it_is_booked') }}</p>
            @elseif ($mayBook)
                <form method="POST" action="{{ $to('ask') }}">@csrf
                    <div class="k-fields">
                        <x-k.field :label="translate('where_the_courier_comes')" for="k-place" :error="$errors->first('place')" required>
                            <select class="form-select" id="k-place" name="place" required>@foreach ($waiting as $place => $many)<option value="{{ $place }}" @selected(old('place') === (string) $place)>{{ $places[$place] ?? $place }} ({{ number_format($many) }})</option>@endforeach</select>
                        </x-k.field>
                        <x-k.field :label="translate('the_day')" for="k-day" :error="$errors->first('day')" required><input class="form-control" type="date" id="k-day" name="day" min="{{ now()->toDateString() }}" value="{{ old('day') }}" required></x-k.field>
                        @foreach ($hours as $hour => $says)
                            <x-k.field :label="translate($says)" :for="'k-' . $hour" :error="$errors->first($hour)" required><input class="form-control" type="time" id="k-{{ $hour }}" name="{{ $hour }}" value="{{ old($hour) }}" required></x-k.field>
                        @endforeach
                    </div>
                    <x-k.button variant="primary" type="submit">{{ translate('ask_the_courier_to_come') }}</x-k.button>
                </form>
            @endif
        </section>

        @if ($dearer->isNotEmpty())
            <x-k.pane :title="translate('their_price_went_up_before_they_left')" :note="translate('these_parcels_wait_for_your_answer_the_customer_pays_no_more')">
                <ul class="k-dearer">
                    @foreach ($dearer as $parcel)
                        <li>
                            <div>
                                @if ($parcel->provider_fulfillment_id)<a class="k-link" href="{{ route('admin.fulfillment-providers.fulfillments.show', $parcel->provider_fulfillment_id) }}">{{ translate('order') }} <span dir="ltr">#{{ $parcel->order_id }}</span></a>@else<b>{{ translate('order') }} <span dir="ltr">#{{ $parcel->order_id }}</span></b>@endif
                                <small><bdi dir="ltr">{{ $parcel->reference }}</bdi></small>
                            </div>
                            <p><s class="k-num">{{ amountWithCode(amount: $parcel->price, currencyCode: $parcel->price_currency) }}</s> <b class="k-num">{{ amountWithCode(amount: $parcel->price_to_review, currencyCode: $parcel->price_currency) }}</b></p>
                            @if ($mayBook)<form method="POST" action="{{ $to('price', [$parcel->id]) }}">@csrf<input type="hidden" name="price" value="{{ $parcel->price_to_review }}"><x-k.button size="sm" type="submit">{{ translate('take_the_new_price') }}</x-k.button></form>@endif
                        </li>
                    @endforeach
                </ul>
            </x-k.pane>
        @endif

        <x-k.pane :title="translate('its_visits')">
            @if ($visits->isEmpty())
                <x-k.empty scene="rings" :title="translate('no_visit_was_asked_for_yet')" />
            @else
                <div class="k-table-wrap">
                    <table class="k-table k-table--folds">
                        <thead><tr><th>{{ translate('the_day') }}</th><th>{{ translate('where_the_courier_comes') }}</th><th class="k-table__num">{{ translate('parcels_in_the_visit') }}</th><th>{{ translate('status') }}</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($visits as $visit)
                                @php $stands = $standsAt($visit); @endphp
                                <tr>
                                    <td class="k-visit__when"><span><span>{{ dateForItsReaders(date: $visit->ready_at, format: 'l j M') }}</span> <small>{{ dateForItsReaders(date: $visit->ready_at, format: 'g:i A') }} – {{ dateForItsReaders(date: $visit->latest_at, format: 'g:i A') }}</small></span></td>
                                    <td class="k-cell--grows"><bdi>{{ $places[$visit->place_code] ?? $visit->place_code }}</bdi>@if ($visit->status_text)<p class="k-note"><bdi>{{ $visit->status_text }}</bdi></p>@endif</td>
                                    <td class="k-table__num"><span class="k-num">{{ number_format($visit->parcels_count) }}</span></td>
                                    <td><x-k.badge :tone="$tones[$stands] ?? 'neutral'">{{ translate('pickup_state_' . $stands) }}</x-k.badge>@if ($stands === 'made' && $visit->cancel_state === DirectParcel::ASKED)<p class="k-note">{{ translate('calling_it_off_has_no_answer_yet') }}</p>@endif</td>
                                    <td class="k-table__num">
                                        <div class="k-row">
                                            @if ($mayBook && in_array($stands, ['asked', 'made'], true))<form method="POST" action="{{ $to('look', [$visit->id]) }}">@csrf<x-k.button variant="ghost" size="sm" type="submit">{{ translate('ask_how_it_stands') }}</x-k.button></form>@endif
                                            @if ($mayBook && $stands === 'asked')
                                                <details class="k-visit__sure"><summary>{{ translate('no_visit_was_found_there') }}</summary><p>{{ translate('press_only_after_you_looked_at_the_company') }}</p><form method="POST" action="{{ $to('not-asked', [$visit->id]) }}">@csrf<x-k.button size="sm" type="submit">{{ translate('let_these_parcels_wait_again') }}</x-k.button></form></details>
                                            @endif
                                            @if ($mayCancel && $mayCallOff && $stands === 'made' && $visit->carrier_guid && $visit->closes_at->isFuture())
                                                <details class="k-visit__sure"><summary>{{ translate('call_it_off') }}</summary><form method="POST" action="{{ $to('call-off', [$visit->id]) }}">@csrf<x-k.field :label="translate('reason')" :for="'k-why-' . $visit->id" required><input class="form-control" id="k-why-{{ $visit->id }}" name="why" maxlength="200" required></x-k.field><x-k.button size="sm" type="submit">{{ translate('call_it_off') }}</x-k.button></form></details>
                                            @endif
                                        </div>
                                    </td>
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
