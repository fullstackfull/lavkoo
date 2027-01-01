{{-- The cities OTO lists, and of which of them it says it delivers to or collects from. Expects $account, $places, $countriesRead, $asked. --}}
<p>{{ translate('oto_cities_help') }}</p>
<form method="POST" action="{{ route('admin.fulfillment-providers.oto.cities.read', $account->id) }}" class="k-row">@csrf
    <label for="cities-country">{{ translate('country') }}</label><input class="form-control" dir="ltr" id="cities-country" name="country" maxlength="2" size="4" required value="{{ old('country', $account->country) }}">
    <button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="refresh" :size="17" />{{ translate('sync_cities_now') }}</button></form>
@if ($countriesRead->isNotEmpty())<x-k.facts lines :items="$countriesRead->map(static fn ($row): array => [$row->country, $row->listed . ', ' . \Illuminate\Support\Carbon::parse($row->seen)->diffForHumans()])->all()" />@endif
<div class="k-parcels__ask"><form method="GET" class="k-parcels__find"><input class="form-control" type="search" name="q" value="{{ $asked }}" placeholder="{{ translate('city') }}" aria-label="{{ translate('city') }}"><button class="k-round" type="submit" aria-label="{{ translate('search') }}"><x-k.icon name="search" :size="18" /></button></form></div>
@if ($places->isEmpty())
    <x-k.empty :scene="$asked === '' ? 'rings_link' : 'search_none'" :title="translate($asked === '' ? 'oto_no_cities_yet' : 'nothing_by_this_name')" />
@else
    <div class="k-table-wrap"><table class="k-table k-table--folds">
        <thead><tr><th>{{ translate('city') }}</th><th>{{ translate('region') }}</th><th>{{ translate('country') }}</th><th>{{ translate('oto_delivers_there') }}</th><th>{{ translate('oto_collects_there') }}</th></tr></thead>
        <tbody>@foreach ($places as $place)
            <tr>
                <td class="k-cell--grows"><bdi>{{ $place->city_word }}</bdi>@if ($place->missing_since) <x-k.badge tone="warning">{{ translate('oto_place_left_the_list') }}</x-k.badge>@endif</td>
                <td><bdi>{{ $place->state_word ?: '—' }}</bdi></td><td>{{ $place->country }}</td>
                @foreach ([$place->takes_delivery, $place->takes_pickup] as $served)<td><x-k.badge :tone="match ($served) { true => 'success', false => 'danger', default => 'neutral' }">{{ translate(match ($served) { true => 'yes', false => 'no', default => 'oto_not_known' }) }}</x-k.badge></td>@endforeach
            </tr>
        @endforeach</tbody></table></div>
    {{ $places->links() }}
@endif
