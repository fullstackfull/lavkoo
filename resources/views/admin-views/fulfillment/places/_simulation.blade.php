{{-- What every connected carrier would be sent for an address that is only tried out. --}}
<form method="GET" action="{{ $here('simulation') }}" class="k-trees__try">
    <x-k.field :label="translate('places_to_country')" for="try-country"><select class="form-control" id="try-country" name="country">@foreach ($countries as $country)<option value="{{ $country }}" @selected($country === $asked['country'])>{{ $country }}</option>@endforeach</select></x-k.field>
    <x-k.field :label="translate('places_from_country')" for="try-origin" :hint="translate('places_from_country_hint')"><input class="form-control" id="try-origin" name="origin" maxlength="2" value="{{ $asked['origin'] ?? '' }}"></x-k.field>
    <x-k.field :label="translate('address_city')" for="try-city" :hint="translate('places_try_as_a_customer_writes_it')"><input class="form-control" id="try-city" name="city" maxlength="120" value="{{ $asked['city'] ?? ($place?->names['ar'] ?? '') }}" required></x-k.field>
    <x-k.field :label="translate('address_region')" for="try-state"><input class="form-control" id="try-state" name="state" maxlength="120" value="{{ $asked['state'] ?? '' }}"></x-k.field>
    <button class="k-btn k-btn--primary" type="submit"><x-k.icon name="search" :size="17" />{{ translate('places_try_it') }}</button>
</form>
<p class="k-trees__note">{{ translate('places_simulation_help') }}</p>

@if ($wasAsked && $place === null)
    <x-k.empty scene="search_none" :title="translate('places_not_recognised')" :text="translate('places_not_recognised_help')" />
@elseif ($place !== null)
    <section class="k-roads">
        <article class="k-roads__city">
            <div><h3>{{ $place->names['ar'] ?? $place->name }} / <bdi dir="ltr">{{ $place->names['en'] ?? $place->name }}</bdi></h3><p>{{ implode(' / ', array_column($place->path, 'name')) }} <span class="k-num">#{{ $place->id }}</span></p></div>
            @if ($rehearsed === [])
                <p class="k-roads__none">{{ translate('places_no_carrier_is_worked_with') }}</p>
            @else
                <ul>
                    @foreach ($rehearsed as $one)
                        <li @class(['is-tied' => $one['answer']->service->value === 'served'])>
                            <i class="k-match__thread" aria-hidden="true"></i>
                            <div>
                                <h4>{{ $one['scope'] ? $nameOfScope($scopes->firstWhere('id', $one['scope']->id)) : $carrierName($one['carrier']) }}</h4>
                                <p><x-k.badge :tone="['served' => 'success', 'not_served' => 'danger', 'needs_link' => 'warning'][$one['answer']->service->value] ?? 'neutral'">{{ translate('place_answer_' . $one['answer']->service->value) }}</x-k.badge>@if ($one['answer']->reason)<span>{{ translate('place_why_' . $one['answer']->reason) }}</span>@endif</p>
                                @if ($one['answer']->fields !== [])<p>@foreach ($one['answer']->fields as $field => $value)<span><code dir="ltr">{{ $field }}</code>: <bdi><b>{{ $value }}</b></bdi></span>@endforeach</p>@endif
                                @if ($one['link'])<p><span>{{ translate('places_link') }} <span class="k-num">#{{ $one['link']->id }}</span></span><span>{{ translate($one['link']->method === \App\Services\Geography\Matching\AutomaticLinks::METHOD ? 'city_method_auto_unique' : 'city_method_manual') }}</span>@if ($one['link']->rule_name)<span>{{ translate('place_rule_' . $one['link']->rule_name) }}</span>@endif</p>@endif
                            </div><div></div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </article>
    </section>
@endif
