@php
    use App\Enums\Fulfillment\FulfillmentStatus;
    use App\Services\Fulfillment\AccountOfThePage;
    use App\Services\Fulfillment\Centre\LogisticsRight;
    use App\Services\Fulfillment\Centre\LogisticsRights;
    use App\Services\Fulfillment\Centre\MarketOfAnAccount;

    $mayChange = app(LogisticsRights::class)->may(right: LogisticsRight::Accounts, country: MarketOfAnAccount::of($standing));
    $at = [$standing->account->provider, $standing->account->id];
    $to = static fn (string $step, array $more = []): string => route('admin.fulfillment-providers.who-ships.needs.' . $step, [...$at, ...$more]);
    $termsLeft = array_values(array_diff($termsMissing, ['user_name', 'password', 'account_pin']));
    $keysLeft = array_values(array_intersect($termsMissing, ['user_name', 'password', 'account_pin']));
    $unfinished = $places->filter(static fn (array $place): bool => filter_var($place['is_used'] ?? false, FILTER_VALIDATE_BOOLEAN) && $place['lacks'] !== []);
    $isComplete = $termsMissing === [] && $hasAPlace && $unfinished->isEmpty();
    $means = collect(old('means', collect($statusMap)->map(static fn ($state, $code): array => ['code' => $code, 'state' => $state])->values()->all()));
@endphp
@extends('layouts.admin.app')

@section('title', $standing->name())

@section('content')
    <div class="content container-fluid k-by-hand">
        @include('admin-views.fulfillment.who-ships._head', ['open' => 'needs'])

        <section class="k-pane k-night k-stage k-lacks">
            <h2>{{ translate($isComplete ? 'everything_it_needs_is_written' : 'this_is_still_missing') }}</h2>
            @if ($isComplete)
                <p>{{ translate('you_still_choose_what_it_does_and_where') }}</p>
            @else
                <ul>
                    @if ($keysLeft !== [])<li><b>{{ translate('keys_of_the_account') }}</b> <a class="k-link" href="{{ route('admin.fulfillment-providers.who-ships.account', $at) }}">{{ translate('the_account') }}</a></li>@endif
                    @if ($termsLeft !== [])<li><b>{{ translate('words_of_the_agreement') }}</b> <span>{{ collect($termsLeft)->map(static fn (string $term): string => translate('aramex_term_' . $term))->implode('، ') }}</span></li>@endif
                    @if (!$hasAPlace)<li><b>{{ translate('a_place_the_parcels_leave_from') }}</b></li>@endif
                    @foreach ($unfinished as $place)<li><b><bdi>{{ ($place['name'] ?? '') ?: $place['code'] }}</bdi></b> <span>{{ collect($place['lacks'])->map(static fn (string $word): string => translate('place_' . $word))->implode('، ') }}</span></li>@endforeach
                </ul>
            @endif
        </section>

        <x-k.pane :title="translate('where_its_parcels_leave_from')" :note="translate($isAramex ? 'where_its_parcels_leave_from_help' : 'where_its_parcels_leave_from_by_hand')">
            <div class="k-leave">
                @foreach ($places as $place)
                    @php $isUsed = filter_var($place['is_used'] ?? false, FILTER_VALIDATE_BOOLEAN); @endphp
                    <article>
                        <div>
                            <h3><bdi>{{ ($place['name'] ?? '') ?: $place['code'] }}</bdi> @if (!$isUsed)<x-k.badge>{{ translate('not_in_use') }}</x-k.badge>@elseif ($place['lacks'] !== [])<x-k.badge tone="warning">{{ translate('not_complete') }}</x-k.badge>@endif</h3>
                            <p><bdi>{{ collect([$place['line1'] ?? null, $place['city'] ?? null, \App\Services\Fulfillment\Centre\NameOfACountry::of($place['country'] ?? null)])->filter()->implode('، ') }}</bdi></p>
                            @if (($place['ready_from'] ?? '') !== '' && ($place['closes_at'] ?? '') !== '')<p>{{ translate('the_courier_comes_between') }} <bdi class="k-num" dir="ltr">{{ $place['ready_from'] }} - {{ $place['collected_until'] ?? '' }}</bdi></p>@endif
                            <p class="k-note">@if ($warehouses->get($place['code'])){{ translate('our_warehouse_there') }}: <bdi>{{ $warehouses->get($place['code']) }}</bdi>@else{{ translate('no_warehouse_of_ours_is_tied_to_it') }} <a href="{{ route('admin.fulfillment-providers.desk.places', ['carrier' => $standing->config->provider->slug(), AccountOfThePage::FIELD => $standing->account->id]) }}">{{ translate('tie_it_by_its_code') }}</a> <bdi class="k-num" dir="ltr">{{ $place['code'] }}</bdi>@endif</p>
                        </div>
                        @if ($mayChange)
                            <details @if (old('code_of_the_form') === $place['code']) open @endif><summary>{{ translate('edit_this_place') }} <x-k.icon name="chevron-down" :size="16" /></summary>@include('admin-views.fulfillment.who-ships._place-form', ['place' => $place, 'mark' => $place['code']])</details>
                        @endif
                    </article>
                @endforeach
                @if ($mayChange)
                    <details @if ($places->isEmpty() || old('code_of_the_form') === 'new') open @endif><summary>{{ translate('write_a_place') }} <x-k.icon name="chevron-down" :size="16" /></summary>@include('admin-views.fulfillment.who-ships._place-form', ['place' => ['is_used' => true, 'country' => $standing->config->country], 'mark' => 'new'])</details>
                @elseif ($places->isEmpty())
                    <p class="k-note">{{ translate('no_place_is_written_down_yet') }}</p>
                @endif
            </div>
        </x-k.pane>

        @if ($terms !== [])
            <x-k.pane :title="translate('words_of_the_agreement')" :note="translate('words_of_the_agreement_help')">
                <form method="POST" action="{{ $to('terms') }}" class="k-agreed">@csrf
                    <fieldset @disabled(!$mayChange)>
                        @foreach ($terms as $heap => $names)
                            <section>
                                <h3>{{ translate('agreed_' . $heap) }}</h3>
                                <div class="k-fields">
                                    @foreach ($names as $name)
                                        <x-k.field :label="translate('aramex_term_' . $name)" :for="'k-' . $name" :error="$errors->first($name)" :required="in_array($name, ['account_number', 'account_entity', 'product_group', 'product_type', 'payment_type', 'weight_unit'], true)">
                                            <input class="form-control" id="k-{{ $name }}" name="{{ $name }}" value="{{ old($name, $kept[$name] ?? '') }}" maxlength="{{ $name === 'test_address' ? 250 : 60 }}" dir="ltr">
                                        </x-k.field>
                                    @endforeach
                                </div>
                            </section>
                        @endforeach
                        <section>
                            <h3>{{ translate('what_their_codes_of_tracking_mean') }}</h3>
                            <p class="k-note">{{ translate('a_code_that_is_not_here_changes_no_parcel') }}</p>
                            <ul>
                                @foreach ($means->pad($means->count() + 4, ['code' => '', 'state' => '']) as $number => $row)
                                    <li>
                                        <input class="form-control" name="means[{{ $number }}][code]" value="{{ $row['code'] ?? '' }}" maxlength="100" dir="ltr" aria-label="{{ translate('their_code') }}" placeholder="{{ translate('their_code') }}">
                                        <select class="form-select" name="means[{{ $number }}][state]" aria-label="{{ translate('its_meaning') }}"><option value="">{{ translate('its_meaning') }}</option>@foreach ($states as $state)<option value="{{ $state }}" @selected(($row['state'] ?? '') === $state)>{{ translate(FulfillmentStatus::from($state)->labelKey()) }}</option>@endforeach</select>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    </fieldset>
                    @if ($mayChange)<x-k.step-up id="k-terms" action="credential_change" /><x-k.button variant="primary" type="submit">{{ translate('save') }}</x-k.button>@endif
                </form>
            </x-k.pane>
        @endif
    </div>
@endsection
