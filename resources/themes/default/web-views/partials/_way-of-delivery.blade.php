{{-- How each part of the basket is brought. Expects $parts (offers by cart group) and $shops (their names, where there are several). --}}
<h2>{{ translate('how_would_you_like_it_brought') }}</h2>
<p>{{ translate('the_price_of_delivery_stays_the_same') }}</p>
@foreach ($parts as $part => $offers)
    @php($name = 'way-' . $loop->index)
    <form class="lk-brought__part" role="radiogroup" aria-label="{{ translate('how_would_you_like_it_brought') }}{{ $shops->has($part) ? ': ' . $shops[$part] : '' }}">
        <input type="hidden" name="part" value="{{ $part }}">
        @if ($shops->has($part))<h3><bdi>{{ $shops[$part] }}</bdi></h3>@endif
        <x-lk.choice :title="translate('the_shop_chooses_for_me')" :text="translate('the_shop_chooses_for_me_text')">
            <x-slot:input><input type="radio" name="way" value="0" id="{{ $name }}-0" @checked($offers->chosenOption === null)></x-slot:input>
        </x-lk.choice>
        @foreach ($offers->offers as $offer)
            @php($days = preg_match('/^(\d+)\s*to\s*(\d+)\s*working\s*days$/i', (string) $offer->time, $found) === 1 ? str_replace([':from', ':to'], [$found[1], $found[2]], translate('from_:from_to_:to_working_days')) : null)
            @php($when = $offer->promisedOn ? translate('expected_on') . ' ' . dateForItsReaders($offer->promisedOn, 'l, j M') : $days)
            <x-lk.choice :title="$offer->name" :text="$when">
                <x-slot:input><input type="radio" name="way" value="{{ $offer->optionId }}" id="{{ $name }}-{{ $offer->optionId }}" @checked($offers->chosenOption === $offer->optionId)></x-slot:input>
                @if ($offer->isCollectedByTheCustomer())<span class="lk-choice__text">{{ translate('you_collect_it_from_a_place_of_the_carrier') }}</span>@endif
                @if (!$offer->takesCash())<span class="lk-choice__text">{{ translate('only_when_you_pay_now') }}</span>@endif
            </x-lk.choice>
            @if ($offers->points[$offer->optionId] ?? [])
                <details class="lk-brought__points">
                    <summary>{{ translate('places_of_the_carrier_in_your_city') }}</summary>
                    <p>{{ translate('the_carrier_tells_you_which_place') }}</p>
                    <ul>@foreach ($offers->points[$offer->optionId] as $point)<li><b><bdi>{{ $point['name'] }}</bdi></b> <span><bdi>{{ $point['address'] }}</bdi></span> <small><bdi>{{ $point['hours'] }}</bdi></small></li>@endforeach</ul>
                </details>
            @endif
        @endforeach
        @if ($offers->slots)
            <x-lk.field :label="translate('the_time_you_would_like')" for="{{ $name }}-time" :free="true" :hint="translate('the_time_you_would_like_hint')" class="lk-brought__time">
                <x-lk.select><select id="{{ $name }}-time" name="time">
                    <option value="">{{ translate('any_time') }}</option>
                    @foreach (collect($offers->slots)->groupBy('day') as $day => $slots)<optgroup label="{{ dateForItsReaders($day, 'l, j M') }}">@foreach ($slots as $slot)@php($key = $offers::slotKey($slot))<option value="{{ $key }}" @selected($offers->chosenSlot === $key)>{{ $slot['from'] }} - {{ $slot['to'] }}</option>@endforeach</optgroup>@endforeach
                </select></x-lk.select>
            </x-lk.field>
        @endif
    </form>
@endforeach
