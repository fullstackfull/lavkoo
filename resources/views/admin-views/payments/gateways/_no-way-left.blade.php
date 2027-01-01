{{-- The markets and places where nobody could pay any more. It has to be said that this is meant. --}}
@if ($withoutAWay !== [])
    <div class="k-no-way" role="alert">
        <h2>{{ translate('this_takes_the_last_way_to_pay_away') }}</h2>
        <ul>
            @foreach (collect($withoutAWay)->groupBy('market') as $market => $gone)
                <li>@isset($markets[$market])<x-k.flag :market="$market" :size="22" />@endisset<b>{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $market) }}</b><span>{{ sideBySide($gone->map(static fn (array $one): string => \App\Services\Payments\Panel\WordsOfPaying::channel($one['channel']))->all()) }}</span></li>
            @endforeach
        </ul>
        <label><input class="form-check-input" type="checkbox" name="even_without_a_way" value="1" required><span>{{ translate('i_know_nobody_can_pay_there_until_this_is_changed') }}</span></label>
    </div>
@endif
