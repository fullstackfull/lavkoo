{{--
    ONE market's own push wording (I1-03).

    Keyed by the message KEY rather than by a row id, because a market has no row for a message until it writes one -- which is the whole
    contract of the override. The platform's words are the placeholder, so an operator can see what this market is sent today, and clearing
    the field again deletes this market's row so that the market follows the platform once more.
--}}
<form action="{{ route('admin.push-notification.update', ['type' => $userType, 'tab' => request('type') ?: 'customer']) }}"
      class="k-pane k-sheet" method="post">
    @csrf
    {{-- The market this save is for, carried once. The controller does not trust it: it accepts only a market this employee may write. --}}
    <input type="hidden" name="market" value="{{ $market }}">
    <p class="k-route__of" role="note">
        {{ translate('you_are_writing_the_wording_of_one_market') }}: <strong>{{ \App\Services\Storefront\StorefrontChoice::nameOf($market) }}</strong>.
        {{ translate('a_message_left_empty_follows_the_platform_wording_shown_as_the_placeholder') }}.
    </p>
    @include('admin-views.push-notification.partials._languages')
    @include('admin-views.push-notification.partials._road', ['stop' => 'admin-views.push-notification.partials._stop-of-a-market'])
    <x-k.save>
        <button type="submit" class="btn btn-primary px-4">{{ translate('save') }}</button>
    </x-k.save>
</form>
