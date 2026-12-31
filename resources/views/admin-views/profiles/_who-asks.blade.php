{{-- Those who ask for a page of their own, the longest wait first. Pass $asking (ProfileApplication with its type). --}}
@php use App\Services\Profiles\ProfileNames; use App\Services\Profiles\SocialNetworks; @endphp
<x-k.pane class="k-people__room" :title="translate('they_ask_for_a_page')" :note="$asking->isEmpty() ? null : (string) $asking->count()">
    @if ($asking->isEmpty())
        <x-k.empty icon="user-plus" :title="translate('nobody_asks_now')" :text="translate('the_form_stands_at') . ' ' . route('profile.apply')" />
    @endif
    @foreach ($asking as $one)
        <details class="k-people__member">
            <summary>
                <x-k.avatar :name="$one->name()" />
                <span><b><bdi>{{ $one->name() }}</bdi></b><small>{{ app(ProfileNames::class)->of($one->type, 'one') }}</small></span>
                <span class="k-people__state">{{ dateForItsReaders($one->created_at, 'j F') }}</span>
                <x-k.icon name="chevron-down" :size="17" />
            </summary>
            <form method="post" action="{{ route('admin.profiles.members.accept', $one->id) }}">
                @csrf
                <p><bdi dir="ltr">{{ $one->email }}</bdi></p>
                @if ($one->says)<p dir="auto">{{ $one->says }}</p>@endif
                @if ($one->networks)
                    <p class="k-people__asks">@foreach (SocialNetworks::addresses($one->networks) as $network => $address)<a href="{{ $address }}" target="_blank" rel="noopener noreferrer nofollow"><x-k.icon :name="$network" :size="17" /> {{ SocialNetworks::called($network) }}</a>@endforeach</p>
                @endif
                <small>{{ translate('a_yes_makes_a_page_nobody_sees_yet_and_a_link_you_give_to_them') }}</small>
                <div class="k-people__do">
                    <button class="k-btn k-btn--ghost" formaction="{{ route('admin.profiles.members.refuse', $one->id) }}" data-k-sure="{{ translate('what_this_person_wrote_is_deleted_question') }}">{{ translate('say_no') }}</button>
                    <button class="k-btn k-btn--primary">{{ translate('say_yes') }}</button>
                </div>
            </form>
        </details>
    @endforeach
</x-k.pane>
