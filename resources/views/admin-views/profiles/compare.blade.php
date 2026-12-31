@php use App\Models\Profile\ProfileChangeRequest; use App\Models\Profile\PublicProfile; use App\Services\Profiles\ProfileSettingWords; $__isWaiting = $change->state === ProfileChangeRequest::WAITING; $__name = $profile->displayName() ?: $profile->slug; @endphp
@extends('layouts.admin.app')

@section('title', $__name)

@section('content')
    <x-k.area name="people" script />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="$__name" :subtitle="$change->sent_at ? translate('sent') . ': ' . dateForItsReaders($change->sent_at, 'j F Y g:i A') : null" :back="route('admin.profiles.members.index')" :backLabel="translate('their_own_changes')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('admin.profiles.edit', $profile) }}">{{ translate('open_the_page') }}</a>
                <form method="post" action="{{ route('admin.profiles.members.look', $change) }}" target="_blank">@csrf<button class="k-btn k-btn--secondary"><x-k.icon name="eye" :size="16" /> {{ translate('look_with_these_changes') }}</button></form>
            </x-slot:actions>
        </x-k.page-header>

        @if ($errors->any())<div class="k-word k-word--danger" role="alert"><x-k.icon name="alert" :size="17" /><p>{{ $errors->first() }}</p></div>@endif
        @unless ($__isWaiting)<div class="k-word"><x-k.icon name="info" :size="17" /><p>{{ translate('this_does_not_wait_for_you_now') }}</p></div>@endunless
        @if ($profile->status !== PublicProfile::ACTIVE)<div class="k-word k-word--warning"><x-k.icon name="eye-off" :size="17" /><p>{{ translate('customers_do_not_see_this_page_now') }}: {{ ProfileSettingWords::status($profile->status) }}. {{ translate('your_yes_does_not_show_it') }}</p></div>@endif
        @if ($left)<div class="k-word k-word--warning"><x-k.icon name="lock" :size="17" /><p>{{ translate('they_may_not_change_this_any_more_so_it_stays_as_it_is') }}: {{ sideBySide(array_map(ProfileSettingWords::ability(...), $left)) }}</p></div>@endif

        @if (array_filter($changes) === [])
            <x-k.pane class="k-people__room"><x-k.empty icon="check-circle" :title="translate('nothing_is_different_from_the_page')" /></x-k.pane>
        @endif

        @if ($changes['words'])
            <x-k.pane class="k-people__room" :title="ProfileSettingWords::ability('words')">
                @include('admin-views.profiles._compared-words', ['words' => $changes['words']])
            </x-k.pane>
        @endif

        @if ($changes['pictures'])
            <x-k.pane class="k-people__room" :title="ProfileSettingWords::ability('pictures')">
                <div class="k-people__two">
                    @foreach ($changes['pictures'] as $picture)
                        <div>
                            <h3>{{ $picture['label'] }}</h3>
                            @foreach (['now' => translate('on_the_page_now'), 'then' => translate('after_your_yes')] as $when => $label)
                                <figure @class(['is-then' => $when === 'then'])><small>{{ $label }}</small>@if ($picture[$when])<img class="is-{{ $picture['place'] }}" src="{{ $picture[$when] }}" alt="{{ $picture['label'] }}: {{ $label }}">@else<p>{{ translate('no_picture') }}</p>@endif</figure>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </x-k.pane>
        @endif

        @if ($changes['networks'])
            <x-k.pane class="k-people__room" :title="ProfileSettingWords::ability('networks')">
                <div class="k-people__two">
                    @foreach ($changes['networks'] as $account)
                        <div>
                            <h3>{{ $account['name'] }}</h3>
                            @foreach (['now' => translate('on_the_page_now'), 'then' => translate('after_your_yes')] as $when => $label)
                                <div @class(['is-then' => $when === 'then'])><small>{{ $label }}</small><p>@if ($account[$when])<a href="{{ $account[$when] }}" target="_blank" rel="noopener noreferrer nofollow"><bdi dir="ltr">{{ $account[$when] }}</bdi></a>@else–@endif</p></div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </x-k.pane>
        @endif

        @if ($changes['goods'])
            <x-k.pane class="k-people__room" :title="ProfileSettingWords::ability('goods')">
                @foreach ($changes['goods'] as $list)
                    <section class="k-people__change">
                        <h3><bdi>{{ $list['title'] }}</bdi> <span class="k-badge{{ ['new' => ' k-badge--success', 'gone' => ' k-badge--danger'][$list['state']] ?? '' }}">{{ ['new' => translate('new_list'), 'gone' => translate('removed_from_the_page')][$list['state']] ?? translate('changed') }}</span>@if ($list['state'] !== 'gone' && !$list['is_shown']) <span class="k-badge">{{ translate('hidden') }}</span>@endif</h3>
                        @if ($list['words'])@include('admin-views.profiles._compared-words', ['words' => $list['words']])@endif
                        <ul>
                            @foreach ($list['products'] as $line)
                                <li>
                                    <img src="{{ getStorageImages(path: $line['product']->thumbnail_full_url, type: 'backend-product') }}" alt="" width="52" height="52" loading="lazy">
                                    <div><b dir="auto">{{ $line['product']->nameForItsReader() }}</b>@if ($line['said'])<small dir="auto"><s>{{ $line['said'] }}</s></small>@endif @if ($line['says'])<small dir="auto">{{ $line['says'] }}</small>@endif @if ($line['beside'])@include('admin-views.profiles._beside-shown', ['shown' => $line['beside']])@endif</div>
                                    @if ($line['is_new'])<span class="k-badge k-badge--success">{{ translate('new') }}</span>@elseif ($line['beside_changed'])<span class="k-badge">{{ $line['beside'] ? translate('another_picture_or_film') : translate('without_its_picture_or_film') }}</span>@endif
                                </li>
                            @endforeach
                            @foreach ($list['gone'] as $product)
                                <li class="is-gone"><img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="52" height="52" loading="lazy"><div><b dir="auto">{{ $product->nameForItsReader() }}</b></div><span class="k-badge k-badge--danger">{{ translate('removed_from_the_page') }}</span></li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </x-k.pane>
        @endif

        @if ($changes['look'])
            <x-k.pane class="k-people__room" :title="ProfileSettingWords::ability('look')">
                <div class="k-people__two">
                    @foreach ($changes['look'] as $choice)
                        <div><h3>{{ $choice['name'] }}</h3><div><small>{{ translate('on_the_page_now') }}</small><p>{{ $choice['now'] }}</p></div><div class="is-then"><small>{{ translate('after_your_yes') }}</small><p>{{ $choice['then'] }}</p></div></div>
                    @endforeach
                </div>
            </x-k.pane>
        @endif

        @if ($__isWaiting)
            <form method="post" action="{{ route('admin.profiles.members.approve', $change) }}" class="k-pane k-people__room k-people__word">
                @csrf
                <input type="hidden" name="seen" value="{{ $seen }}">
                <x-k.field :label="translate('what_has_to_be_different')" for="reason" :hint="translate('only_when_you_send_it_back_the_person_reads_it')" :error="$errors->first('reason') ?: null"><textarea class="form-control" id="reason" name="reason" rows="2" maxlength="500" dir="auto">{{ old('reason') }}</textarea></x-k.field>
                <div class="k-people__do">
                    <button class="k-btn k-btn--secondary" formaction="{{ route('admin.profiles.members.send-back', $change) }}"><x-k.icon name="undo" :size="16" /> {{ translate('send_it_back') }}</button>
                    <button class="k-btn k-btn--primary"><x-k.icon name="check" :size="16" /> {{ translate('approve_and_put_it_on_the_page') }}</button>
                </div>
            </form>
        @endif
    </div>
@endsection
