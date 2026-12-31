@use('App\Models\GroupMessage')
@use('App\Services\CustomerMessages\GroupMessageResults')
@use('App\Services\CustomerMessages\MessageFigures')
@use('App\Services\Storefront\StorefrontChoice')
@extends('layouts.admin.app')

@section('title', $message->title)

@section('content')
    <x-k.area name="messages" script />
    <div class="content container-fluid k-messages">
        <x-k.page-header :title="$message->title" :back="route('admin.customer-messages.groups.index')" :backLabel="translate('groups_and_newsletter')">
            <x-slot:actions>
                @include('admin-views.customer-messages.groups._state', ['message' => $message])
                @if ($message->mayBeStopped() && ($message->status !== GroupMessage::LEFT || ($result['waiting'] ?? 0) > 0))
                    <form action="{{ route('admin.customer-messages.groups.stop', ['message' => $message->id]) }}" method="post">@csrf<x-k.button type="submit" variant="danger">{{ translate('stop_it') }}</x-k.button></form>
                @endif
            </x-slot:actions>
        </x-k.page-header>

        <x-k.bench>
            @if ($message->isStillWritten())
                <section class="k-pane k-sheet">
                    <x-k.part :title="translate('who_gets_it')" :lead="sideBySide([$audience, $message->market ? StorefrontChoice::nameOf($message->market) : null])">
                        @if ($preview === null)
                            <p>{{ translate('how_many_they_are_is_shown_to_whoever_may_read_the_customers') }}</p>
                        @else
                            <x-k.totals :items="[
                                ['label' => translate('in_the_group'), 'value' => number_format($preview['people'])],
                                ['label' => translate('can_be_reached_and_agreed'), 'value' => $preview['agreed'] === null ? '—' : number_format($preview['agreed'])],
                            ]" />
                            <p class="k-groups__note">{{ $preview['agreed'] === null ? translate('the_group_is_large_so_each_one_is_asked_about_as_the_message_leaves') : translate('the_highest_number_for_one_customer_and_the_hours_are_kept_as_it_leaves') }}</p>
                        @endif
                    </x-k.part>
                    <x-k.part :title="translate('try_it_on_yourself')" :lead="translate('it_goes_to_your_own_address_and_number_and_to_nobody_else')">
                        <form action="{{ route('admin.customer-messages.groups.try-out', ['message' => $message->id]) }}" method="post">
                            @csrf
                            <x-k.button type="submit" icon="send">{{ translate('send_me_a_test') }}</x-k.button>
                        </form>
                    </x-k.part>
                    <x-k.part :title="translate('let_it_leave')" :lead="$missing">
                        <form class="k-groups__leave" action="{{ route('admin.customer-messages.groups.schedule', ['message' => $message->id]) }}" method="post">
                            @csrf
                            <x-k.field :label="translate('day_and_hour')" for="group-leaves" :hint="translate('left_empty_it_leaves_now')">
                                <input class="form-control" type="datetime-local" id="group-leaves" name="leaves_at" value="{{ old('leaves_at') }}">
                                @error('leaves_at')<p class="k-field__error" role="alert">{{ $errors->first('leaves_at') }}</p>@enderror
                            </x-k.field>
                            <x-k.button type="submit" variant="primary" :disabled="$missing !== null">{{ translate('let_it_leave') }}</x-k.button>
                        </form>
                    </x-k.part>
                </section>
                <form action="{{ route('admin.customer-messages.groups.delete', ['message' => $message->id]) }}" method="post">@csrf<x-k.button type="submit" variant="ghost" icon="trash">{{ translate('throw_it_away') }}</x-k.button></form>
            @else
                <x-k.totals :items="[
                    ['label' => translate('sent'), 'value' => number_format($result['sent'] ?? 0)],
                    ['label' => translate('opened'), 'value' => number_format($result['opened'] ?? 0)],
                    ['label' => translate('bought_after_opening'), 'value' => number_format($result['bought'] ?? 0), 'note' => strtr(translate('within_:days_days'), [':days' => GroupMessageResults::DAYS_TO_BUY])],
                    ['label' => translate('waiting'), 'value' => number_format($result['waiting'] ?? 0)],
                ]" />
                <section class="k-pane k-sheet"><x-k.part :title="translate('who_did_not_get_it_and_why')" :lead="sideBySide([$audience, $message->market ? StorefrontChoice::nameOf($message->market) : null])">
                    @if (($result['reasons'] ?? []) === [])
                        <p>{{ translate('nobody_was_left_out') }}</p>
                    @else
                        <x-k.figures :rows="collect($result['reasons'])->map(static fn (int $count, string $reason): array => ['label' => MessageFigures::reasonInWords($reason), 'value' => number_format($count)])->values()->all()" />
                    @endif
                </x-k.part></section>
            @endif
            <x-slot:side>
                @component('admin-views.notification.partials._phone', ['written' => true, 'title' => $message->title, 'text' => $message->text, 'note' => sideBySide(array_map(static fn (string $channel): string => translate($channel === 'push' ? 'push_notification' : $channel), $message->channels))])
                    @if ($message->link)<p class="k-lockscreen__to"><span>{{ translate('it_opens') }}</span> <a href="{{ $message->link }}" target="_blank" rel="noopener" dir="ltr">{{ \Illuminate\Support\Str::limit($message->link, 60) }}</a></p>@endif
                @endcomponent
            </x-slot:side>
        </x-k.bench>
    </div>
@endsection
