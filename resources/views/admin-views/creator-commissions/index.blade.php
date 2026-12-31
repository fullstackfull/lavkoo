@php
    use App\Services\Profiles\Commission\CommissionStage;
    use App\Services\Profiles\Commission\CommissionWords;
    use App\Services\Profiles\ProfileSettingWords;
    $__steps = [CommissionStage::OFF, CommissionStage::TRIAL, CommissionStage::REAL];
    $__at = array_search($stage, $__steps, true);
    $__isTrial = $stage === CommissionStage::TRIAL;
@endphp
@extends('layouts.admin.app')

@section('title', translate('what_people_earn'))

@section('content')
    <x-k.area name="people" script />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="translate('what_people_earn')" :subtitle="translate('the_shop_writes_down_what_it_owes_and_pays_nobody_by_itself')" />
        @include('admin-views.creator-commissions._head', ['at' => 'money'])

        <section class="k-pane k-night k-stage k-far" aria-label="{{ translate('how_far_the_shop_has_gone') }}">
            <x-k.steps :items="array_map(CommissionWords::stage(...), $__steps)" :at="$__at" />
            <div class="k-far__said">
                <h2>{{ CommissionWords::stage($stage) }}</h2>
                <p>{{ CommissionWords::whatItDoes($stage) }}</p>
                @if ($since)<small>{{ translate('since') }} <bdi>{{ dateForItsReaders($since, 'j F Y g:i A') }}</bdi></small>@endif
            </div>
            @if ($stage !== CommissionStage::OFF)@include('admin-views.creator-commissions._figures', ['isTrial' => $__isTrial])@endif
            @if ($isTheMaster)
                <div class="k-far__do">
                    @if ($stage !== CommissionStage::OFF)<form method="post" action="{{ route('admin.creator-commissions.turn') }}">@csrf<input type="hidden" name="to" value="{{ $__steps[$__at - 1] }}"><button class="k-btn k-btn--ghost" data-k-sure="{{ CommissionWords::whatItDoes($__steps[$__at - 1]) }}">{{ $__at === 1 ? translate('turn_it_off') : translate('back_to_the_trial') }}</button></form>@endif
                    @if ($stage !== CommissionStage::REAL)<form method="post" action="{{ route('admin.creator-commissions.turn') }}">@csrf<input type="hidden" name="to" value="{{ $__steps[$__at + 1] }}"><button class="k-btn k-btn--primary" data-k-sure="{{ CommissionWords::whatItDoes($__steps[$__at + 1]) }}">{{ $__at === 0 ? translate('begin_the_trial') : translate('make_it_real') }}</button></form>@endif
                </div>
            @endif
        </section>

        @if ($stage !== CommissionStage::OFF && !$somebodyElse)
            <div class="k-word k-word--warning"><x-k.icon name="alert" :size="17" /><p>{{ translate('nobody_else_here_may_approve_so_give_another_administrator_this_permission_first') }}</p></div>
        @endif

        @if ($asked->isNotEmpty())
            <x-k.pane class="k-people__room" :title="translate('waits_for_a_second_person')" :note="(string) $asked->count()">
                <ul class="k-asked">
                    @foreach ($asked as $one)
                        <li>
                            <div>
                                <b>{{ CommissionWords::asked($one->workflow) }}</b>
                                <small>@if ($one->amount !== null)<bdi class="k-num">{{ amountWithCode(amount: $one->amount, currencyCode: $one->currency) }}</bdi> @endif<span dir="auto">{{ $one->request_note }}</span></small>
                            </div>
                            @if ($one->workflow === 'creator_rule')<a class="k-btn k-btn--secondary" href="{{ route('admin.creator-commissions.rules.index') }}">{{ translate('read_it') }}</a>
                            @elseif ($one->subject_id)<a class="k-btn k-btn--secondary" href="{{ route('admin.creator-commissions.statements.show', $one->subject_id) }}">{{ translate('read_it') }}</a>
                            @else @include('admin-views.creator-commissions._answer', ['asked' => $one]) @endif
                        </li>
                    @endforeach
                </ul>
            </x-k.pane>
        @endif

        @if ($stage !== CommissionStage::OFF)
            <x-k.pane class="k-people__room" :title="translate('each_person')">
                @if ($each->isEmpty())
                    <x-k.empty icon="coins" :title="translate('nothing_is_earned_yet')" :text="translate('make_an_agreement_and_the_next_order_somebody_brings_stands_here')"><x-slot:action><a class="k-btn k-btn--primary" href="{{ route('admin.creator-commissions.rules.index') }}">{{ translate('agreements') }}</a></x-slot:action></x-k.empty>
                @else
                    <div class="table-responsive">
                        <table class="k-table k-people__sums">
                            <thead><tr><th>{{ translate('person') }}</th><th class="text-end">{{ translate('expected') }}</th><th class="text-end">{{ translate('of_it_ready') }}</th>@unless ($__isTrial)<th class="text-end">{{ translate('approved_and_not_paid') }}</th><th class="text-end">{{ translate('line_is_paid') }}</th>@endunless</tr></thead>
                            <tbody>
                                @foreach ($each as $row)
                                    <tr>
                                        <td><a href="{{ route('admin.creator-commissions.lines.index', ['person' => $row['profile_id']]) }}"><bdi>{{ $people[$row['profile_id']] ?? $row['profile_id'] }}</bdi></a></td>
                                        @foreach (['expected' => translate('expected'), 'ready' => translate('of_it_ready')] + ($__isTrial ? [] : ['approved' => translate('approved_and_not_paid'), 'paid' => translate('line_is_paid')]) as $what => $called)
                                            <td class="text-end" data-k-called="{{ $called }}"><span class="k-num">{{ amountWithCode(amount: $row[$what], currencyCode: $row['currency']) }}</span></td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-k.pane>
        @endif

        @if ($round)
            <div @class(['k-word', 'k-word--good' => $round['differences'] === [], 'k-word--danger' => $round['differences'] !== []])>
                <x-k.icon :name="$round['differences'] === [] ? 'check' : 'alert'" :size="17" />
                <div>
                    <p>{{ translate('every_night_each_line_is_held_against_its_order') }} <bdi>{{ dateForItsReaders($round['at'], 'j F Y g:i A') }}</bdi>. {{ $round['differences'] === [] ? translate('everything_agrees') : translate('these_do_not_agree_and_a_person_has_to_look') }}</p>
                    @if ($round['differences'] !== [])<ul>@foreach (array_slice($round['differences'], 0, 10) as $difference)<li dir="ltr">{{ $difference }}</li>@endforeach</ul>@endif
                </div>
            </div>
        @endif

        @if ($isTheMaster)
            <form method="post" action="{{ route('admin.creator-commissions.agree') }}" class="k-pane k-sheet">
                @csrf
                <x-k.part :title="translate('what_holds_for_all_of_them')" :lead="translate('orders_that_are_written_already_keep_what_held_for_them')">
                    @foreach ($keys as $key => $rule)
                        @php $__now = $settings->get($key); $__id = 'setting-' . str_replace('.', '-', $key); @endphp
                        @if ($rule['type'] === 'notes')
                            <x-k.line :label="ProfileSettingWords::name($key)" :hint="translate('where_small_coins_are_gone_what_is_left_is_carried_to_the_next_payment')" kind="middle">
                                <div class="k-notes">@foreach ([...array_map(static fn (float $note, string $code): array => [$code, $note], $__now, array_keys($__now)), ['', '']] as $place => [$code, $note])
                                    <span><input class="form-control" name="notes[{{ $place }}][code]" value="{{ $code }}" maxlength="3" dir="ltr" placeholder="IQD" aria-label="{{ translate('currency') }}"><input class="form-control" type="number" step="any" min="0" name="notes[{{ $place }}][note]" value="{{ $note }}" aria-label="{{ ProfileSettingWords::name($key) }}"></span>
                                @endforeach</div>
                            </x-k.line>
                        @elseif ($rule['type'] === 'int')
                            <x-k.line :label="ProfileSettingWords::name($key)" :for="$__id" kind="middle"><input class="form-control" type="number" id="{{ $__id }}" name="settings[{{ $key }}]" min="{{ $rule['min'] }}" max="{{ $rule['max'] }}" value="{{ $__now }}"></x-k.line>
                        @else
                            <x-k.line :label="ProfileSettingWords::name($key)" :for="$__id" kind="switch"><input type="hidden" name="settings[{{ $key }}]" value="0"><label class="switcher"><input class="switcher_input" type="checkbox" id="{{ $__id }}" name="settings[{{ $key }}]" value="1" @checked($__now)><span class="switcher_control"></span></label></x-k.line>
                        @endif
                    @endforeach
                </x-k.part>
                <x-k.save><button type="submit" class="btn btn-primary px-4">{{ translate('save') }}</button></x-k.save>
            </form>
        @endif
    </div>
@endsection
