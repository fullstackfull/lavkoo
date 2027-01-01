@extends('layouts.admin.app')

@section('title', translate('rules_of_shipping'))

@php
    use App\Services\Fulfillment\Centre\LogisticsRight;
    use App\Services\Fulfillment\Centre\LogisticsRights;
    use App\Services\Fulfillment\Decision\Rules\RuleInWords;

    $rights = app(LogisticsRights::class);
    $mayWrite = $shown === null && $rights->may(right: LogisticsRight::WritePolicy);
    $mayPut = $rights->may(right: LogisticsRight::ApprovePolicy);
    $to = static fn (string $step, mixed $with = []): string => route('admin.fulfillment-providers.who-ships.rules' . $step, $with);
    $when = static fn (mixed $time): string => $time ? dateForItsReaders(date: $time, format: 'j F Y, H:i') : '';
    $who = static fn (?int $id): string => $people[$id] ?? translate('nobody_by_name');
    $counts = $shown ?? $current;
    $ofTheVersion = $counts === null ? null : $history->firstWhere('number', $counts->number);
@endphp

@section('content')
    <x-k.area name="dispatch" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('rules_of_shipping')" :subtitle="translate('rules_of_shipping_subtitle')" :back="route('admin.fulfillment-providers.who-ships.index')" :back-label="translate('who_ships_for_whom')">
            <x-slot:actions>
                <x-k.button variant="secondary" :href="route('admin.fulfillment-providers.who-ships.warehouses')">{{ translate('order_from_several_places') }}</x-k.button>
                <x-k.button variant="secondary" :href="route('admin.fulfillment-providers.who-ships.try')">{{ translate('try_an_order') }}</x-k.button>
                @if ($mayWrite)<x-k.button variant="primary" icon="plus" :href="$to('.edit', 0)">{{ translate('write_a_rule') }}</x-k.button>@endif
            </x-slot:actions>
        </x-k.page-header>

        <section class="k-pane k-night k-stage k-decree">
            <p class="k-decree__number"><span>{{ translate('version') }}</span><b class="k-num">{{ $counts?->number ?? 0 }}</b></p>
            <div>
                <h2>{{ translate(match (true) { $shown !== null => 'an_older_version', $current === null => 'no_rule_is_in_force_yet', $isOn => 'the_rules_choose_the_company', default => 'the_rules_are_switched_off' }) }}</h2>
                <p>{{ translate($shown !== null ? 'you_only_look_at_it' : ($current !== null && $isOn ? 'bans_are_asked_first_then_your_order' : 'every_parcel_goes_as_it_always_went')) }}</p>
                @if ($ofTheVersion)<p>{{ sideBySide([$when($ofTheVersion->saved_at), $who($ofTheVersion->saved_by)]) }}@if ($ofTheVersion->note)<q>{{ $ofTheVersion->note }}</q>@endif</p>@endif
            </div>
            @if ($shown !== null)
                <div class="k-decree__do">
                    @if ($mayPut && $current !== null && $shown->number !== $current->number)
                        <form method="POST" action="{{ $to('.back', $shown->number) }}">@csrf<input type="hidden" name="based_on" value="{{ $current->number }}"><x-k.step-up id="k-back" action="integration_switch" /><x-k.button variant="primary" type="submit">{{ translate('go_back_to_this_version') }}</x-k.button></form>
                    @endif
                    <x-k.button variant="secondary" :href="$to('')">{{ translate('what_is_in_force_now') }}</x-k.button>
                </div>
            @elseif ($mayPut && $current !== null)
                <div class="k-decree__do">
                    <x-k.button :variant="$isOn ? 'secondary' : 'primary'" data-bs-toggle="modal" data-bs-target="#k-rules-turn">{{ translate($isOn ? 'switch_the_rules_off' : 'switch_the_rules_on') }}</x-k.button>
                </div>
            @endif
        </section>

        @if ($draft)
            <section class="k-draft-waits" aria-labelledby="k-waits-name">
                <div>
                    <h2 id="k-waits-name">{{ translate('a_draft_waits') }}</h2>
                    <p>{{ translate('a_draft_ships_nothing') }} {{ sideBySide([$when($draft->updated_at), $who($draft->written_by)]) }}</p>
                    <dl>
                        @foreach (['new' => 'new_in_the_draft', 'changed' => 'changed_in_the_draft', 'gone' => 'taken_out_in_the_draft'] as $kind => $word)
                            @if ($changes[$kind] !== [])<div><dt>{{ translate($word) }}</dt><dd>{{ sideBySide($changes[$kind]) }}</dd></div>@endif
                        @endforeach
                    </dl>
                </div>
                <div class="k-draft-waits__do">
                    <x-k.button variant="secondary" :href="$to('.effect')">{{ translate('see_what_it_would_change') }}</x-k.button>
                    @if ($mayPut)<x-k.button variant="primary" data-bs-toggle="modal" data-bs-target="#k-force">{{ translate('put_it_into_force') }}</x-k.button>@endif
                    @if ($mayWrite)<form method="POST" action="{{ $to('.throw-away') }}">@csrf<x-k.button variant="ghost" type="submit">{{ translate('throw_the_draft_away') }}</x-k.button></form>@endif
                </div>
            </section>
        @endif

        @if ($bans->isEmpty() && $assigns->isEmpty())
            <x-k.empty icon="truck" :title="translate('no_rule_is_written_yet')" :text="translate('no_rule_is_written_yet_help')" />
        @endif
        @foreach (['ban' => [$bans, 'what_is_forbidden_first'], 'assign' => [$assigns, 'who_ships_by_your_order']] as $kind => [$laws, $word])
            @if ($laws->isNotEmpty())
                <section class="k-laws k-laws--{{ $kind }}" aria-labelledby="k-laws-{{ $kind }}">
                    <h2 class="k-title" id="k-laws-{{ $kind }}">{{ translate($word) }}</h2>
                    <ol>
                        @foreach ($laws as $law)
                            <li @class(['is-off' => !$law['rule']->isOn])>
                                @if ($kind === 'ban')<span class="k-laws__mark"><x-k.icon name="close-circle" :size="26" /></span>@else<b class="k-laws__mark k-num">{{ $loop->iteration }}</b>@endif
                                <div>
                                    <h3>{{ $law['rule']->title }}@if (!$law['rule']->isOn) <x-k.badge>{{ translate('switched_off_rule') }}</x-k.badge>@endif</h3>
                                    @include('admin-views.fulfillment.who-ships._words', ['words' => $law['words']])
                                </div>
                                @if ($mayWrite)
                                    <div class="k-laws__do">
                                        <x-k.button variant="secondary" size="sm" :href="$to('.edit', $law['rule']->id)">{{ translate('edit') }}</x-k.button>
                                        <form method="POST" action="{{ $to('.take-out', $law['rule']->id) }}">@csrf<x-k.button variant="ghost" size="sm" type="submit">{{ translate('take_the_rule_out') }}</x-k.button></form>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif
        @endforeach

        <p class="k-laws__back"><x-k.icon name="refresh" :size="18" /><span>{{ RuleInWords::ofReturnsWithoutARule() }}</span></p>

        @if ($history->isNotEmpty())
            <section class="k-past" aria-labelledby="k-past-name">
                <h2 class="k-title" id="k-past-name">{{ translate('all_versions') }}</h2>
                <ol>
                    @foreach ($history as $version)
                        <li @class(['is-now' => $version->number === $current?->number])>
                            <a href="{{ $to('', $version->number === $current?->number ? [] : ['version' => $version->number]) }}"><b class="k-num">{{ $version->number }}</b><span class="visually-hidden">{{ translate('version') }}</span></a>
                            <div><p>{{ $who($version->saved_by) }}</p><time>{{ $when($version->saved_at) }}</time></div>
                            <p>{{ $version->note }}@if ($version->made_from) {{ strtr(translate('taken_back_from_version'), [':number' => $version->made_from]) }}@endif</p>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
    </div>

    @if ($draft && $mayPut)
        <x-k.dialog id="k-force" :title="translate('put_it_into_force')" :lead="translate($isOn ? 'from_now_on_new_parcels_follow_it' : 'it_counts_once_the_rules_are_switched_on')" size="narrow">
            <form method="POST" action="{{ $to('.force') }}">
                @csrf
                <x-k.field :label="translate('why_is_it_changed')" for="k-note"><input class="form-control" id="k-note" name="note" maxlength="250"></x-k.field>
                <x-k.step-up id="k-force-step" action="integration_switch" />
                <div class="k-dialog__foot"><x-k.button variant="primary" type="submit">{{ translate('put_it_into_force') }}</x-k.button></div>
            </form>
        </x-k.dialog>
    @endif
    @if ($mayPut && $shown === null && $current !== null)
        <x-k.dialog id="k-rules-turn" :title="translate($isOn ? 'switch_the_rules_off' : 'switch_the_rules_on')" :lead="translate($isOn ? 'what_happens_when_the_rules_go_off' : 'what_happens_when_the_rules_go_on')" size="narrow">
            <form method="POST" action="{{ $to('.turn') }}">
                @csrf
                <input type="hidden" name="is_on" value="{{ $isOn ? 0 : 1 }}">
                <x-k.step-up id="k-rules-turn-step" action="integration_switch" />
                <div class="k-dialog__foot"><x-k.button :variant="$isOn ? 'danger' : 'primary'" type="submit">{{ translate($isOn ? 'switch_the_rules_off' : 'switch_the_rules_on') }}</x-k.button></div>
            </form>
        </x-k.dialog>
    @endif
@endsection
