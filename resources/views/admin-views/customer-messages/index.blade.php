@use('App\Services\CustomerMessages\MessageFigures')
@use('App\Services\CustomerMessages\MessageRules')
@extends('layouts.admin.app')

@section('title', translate('messages_to_customers'))

@section('content')
    <x-k.area name="messages" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('messages_to_customers')" :subtitle="translate('what_the_shop_says_by_itself_each_thing_once_on_one_channel')" />

        <form action="{{ route('admin.customer-messages.update') }}" method="post">
            @csrf
            <fieldset class="k-tidings" @disabled(!$mayDecide)>
            @foreach ([false, true] as $areOffers)
                <section class="k-tidings__of">
                    <h2>{{ $areOffers ? translate('offers_to_whoever_agreed') : translate('what_a_customer_asked_for_or_is_owed') }}</h2>
                    @if ($areOffers)
                        <p>{{ $offersCanLeave ? translate('they_leave_within_the_hours_below_and_every_one_can_be_stopped_by_its_reader') : translate('no_offer_leaves_yet_because_customers_are_not_asked_for_their_consent_on_this_installation') }}</p>
                    @endif
                    <ol>
                        @foreach (array_filter($kinds, static fn ($kind) => $kind->isMarketing() === $areOffers) as $kind)
                            @php
                                [$switch, $most] = [MessageRules::switchOf($kind), MessageRules::mostOf($kind)];
                                $figure = $figures[$kind->value] ?? null;
                            @endphp
                            <li class="k-pane k-tiding">
                                <x-k.scene :name="$kind->scene()" :height="88" />
                                <h3><label for="{{ $switch }}">{{ $kind->name() }}</label></h3>
                                <label class="switcher" for="{{ $switch }}">
                                    <input type="hidden" name="{{ $switch }}" value="0">
                                    <input type="checkbox" class="switcher_input" id="{{ $switch }}" name="{{ $switch }}" value="1" data-k-name="{{ $kind->name() }}" @checked(old($switch, $values[$switch]))>
                                    <span class="switcher_control"></span>
                                </label>
                                <p class="k-tiding__when">{{ $kind->whenItLeaves() }}</p>
                                <div class="k-tiding__most form-group">
                                    <label for="{{ $most }}">{{ translate('at_most_for_one_customer_in_seven_days') }}</label>
                                    <input type="number" class="form-control" id="{{ $most }}" name="{{ $most }}" min="{{ $rules[$most]['min'] }}" max="{{ $rules[$most]['max'] }}" required value="{{ old($most, $values[$most]) }}" data-k-name="{{ $kind->name() }}: {{ translate('at_most_for_one_customer_in_seven_days') }}">
                                </div>
                                <footer>
                                    @if ($figure)
                                        <span>{{ translate('sent') }} <b class="k-num">{{ number_format($figure['sent']) }}</b></span>
                                        <span>{{ translate('opened') }} <b class="k-num">{{ number_format($figure['opened']) }}</b></span>
                                        @if ($figure['waiting'])<span>{{ translate('waiting') }} <b class="k-num">{{ number_format($figure['waiting']) }}</b></span>@endif
                                    @else
                                        <span>{{ translate('none_in_the_last_30_days') }}</span>
                                    @endif
                                    <a href="{{ route('admin.customer-messages.letter', ['kind' => $kind->value]) }}" target="_blank" rel="noopener">{{ translate('read_its_letter') }}</a>
                                </footer>
                                @if ($figure && $figure['reasons'])
                                    <details>
                                        <summary>{{ translate('not_sent') }} <b class="k-num">{{ number_format(array_sum($figure['reasons'])) }}</b></summary>
                                        <x-k.figures :rows="collect($figure['reasons'])->map(static fn (int $count, string $reason): array => ['label' => MessageFigures::reasonInWords($reason), 'value' => number_format($count)])->values()->all()" />
                                    </details>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endforeach

            <section class="k-pane k-tidings__rules">
                <h2>{{ translate('for_all_of_them') }}</h2>
                @foreach ([MessageRules::CHANNELS, MessageRules::MOST_OFFERS, MessageRules::EARLIEST, MessageRules::LATEST, MessageRules::PRICE_SHARE, MessageRules::REVIEW_AFTER_DAYS] as $key)
                    <x-k.line :label="translate($rules[$key]['label'])" :for="$key === MessageRules::CHANNELS ? null : $key" :hint="empty($rules[$key]['help']) ? null : translate($rules[$key]['help'])" kind="middle">
                        @if ($key === MessageRules::CHANNELS)
                            <div class="k-answers" id="{{ $key }}" role="group" aria-label="{{ translate($rules[$key]['label']) }}">
                                @foreach ($rules[$key]['options'] as $channel)
                                    <label class="k-answer"><input type="checkbox" name="{{ $key }}[]" value="{{ $channel }}" @checked(in_array($channel, (array) old($key, $values[$key]), true))><span>{{ translate($channel) }}</span></label>
                                @endforeach
                            </div>
                        @else
                            @include('admin-views.settings.partials._policy-field', ['field' => $rules[$key], 'value' => $values[$key]])
                        @endif
                        @error($key)<p class="k-field__error" role="alert">{{ $message }}</p>@enderror
                    </x-k.line>
                @endforeach
            </section>

            @if ($mayDecide)
                <x-k.save><x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button></x-k.save>
            @endif
            </fieldset>
        </form>
    </div>
@endsection
