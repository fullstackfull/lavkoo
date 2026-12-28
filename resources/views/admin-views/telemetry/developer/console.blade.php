{{-- The console stands on the page of each endpoint; here is what it may do and where to find it. --}}
<section class="k-pane k-page k-page--console">
    <div>
        <h2>{{ $data['is_open'] ? translate('every_endpoint_can_be_tried_on_its_own_page') : translate('trying_endpoints_is_switched_off') }}</h2>
        <p>{{ translate('what_is_sent_is_a_real_request_to_this_shop') }}</p>
        <ul class="k-may">
            <li class="{{ $data['is_open'] ? 'is-open' : 'is-shut' }}">{{ translate('reading') }}</li>
            <li class="{{ $data['is_open'] && $data['may_write'] ? 'is-open' : 'is-shut' }}">{{ translate('writing') }}</li>
            <li class="is-shut">{{ translate('money_signing_in_and_removing_never') }}</li>
        </ul>
        @if (!$data['may_use'])<p class="k-note">{{ translate('you_may_read_the_manual_but_sending_requests_needs_a_right_of_its_own_ask_the_owner_for_it') }}</p>@endif
        <p class="k-manual__next">
            @if ($data['is_open'])<a href="{{ route('admin.developer.section', ['section' => 'explorer', 'method' => 'GET']) }}">{{ translate('choose_an_endpoint') }}</a>@endif
            <a href="{{ route('admin.developer.section', ['section' => 'settings']) }}">{{ translate('what_the_console_may_do') }}</a>
        </p>
    </div>
    <x-k.scene name="door" :height="150" />
</section>
