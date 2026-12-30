{{-- The ticket that is open: what was said and what is known. Expects `ticket` and `known`. --}}
@php
    use App\Services\Storefront\StorefrontChoice;
@endphp
<section class="k-parley__sheet" data-k-ticket="{{ $ticket['id'] }}" data-k-state="{{ $ticket['status'] }}" aria-label="{{ translate('what_was_said') }}">
    <header class="k-parley__head">
        <a class="k-round k-parley__back" href="{{ route('admin.support-ticket.view', array_filter(request()->only('searchValue', 'status', 'priority', 'page'))) }}" aria-label="{{ translate('all_the_tickets') }}"><x-k.icon name="chevron-start" :size="19" directional /></a>
        <h2 dir="auto" title="{{ $ticket['subject'] }}">{{ $ticket['subject'] }}</h2>
        @include('admin-views.support-ticket.partials._state-switch', ['at' => 'open-form', 'class' => 'k-parley__do'])
    </header>
    <div class="k-parley__said" id="show_msg" data-k-said tabindex="0">@include('admin-views.support-ticket.partials._said')</div>
    <footer class="k-parley__foot">
        <p class="k-parley__shut"><x-k.icon name="lock" :size="17" /> {{ translate('an_answer_opens_the_ticket_again') }}</p>
        <x-k.answer :action="route('admin.support-ticket.replay', $ticket['id'])" name="replay" :limit="189" :placeholder="translate('write_your_answer')"
                    :pictures="['guide' => 'ticket_reply', 'accept' => getFileUploadFormats(skip: '.svg,.gif'), 'label' => translate('add_pictures')]">
            <input type="hidden" name="id" value="{{ $ticket['id'] }}">
            <input type="hidden" name="adminId" value="1">
        </x-k.answer>
    </footer>
</section>
<aside class="k-parley__known" aria-label="{{ translate('what_is_known') }}">
    @include('admin-views.support-ticket.partials._customer')
    <section class="k-parley__part">
        <h3>{{ translate('support_ticket') }}</h3>
        <x-k.facts lines>
            <div data-k-ticket="{{ $ticket['id'] }}" data-k-state="{{ $ticket['status'] }}">
                <dt>{{ translate('status') }}</dt>
                <dd>
                    <span data-k-when="open">{{ translate('the_ticket_is_open') }}</span><span data-k-when="close">{{ translate('the_ticket_is_closed') }}</span>
                    @if ($ticket['status'] === 'pending')<span data-k-when="pending">{{ translate('the_ticket_waits') }}</span>@endif
                </dd>
            </div>
            <div><dt>{{ translate('priority') }}</dt><dd>@include('admin-views.support-ticket.partials._urgency', ['priority' => $ticket['priority']])</dd></div>
            <div><dt>{{ translate('what_it_is_about') }}</dt><dd>{{ ucfirst(translateIfKnown(mb_strtolower($ticket['type']))) }}</dd></div>
            <div><dt>{{ translate('number_of_the_ticket') }}</dt><dd class="k-num">{{ $ticket['id'] }}</dd></div>
            @if ($ticket['created_at'])<div><dt>{{ translate('written_first_on') }}</dt><dd>{{ dateForItsReaders($ticket['created_at'], 'j F Y, g:i A') }}</dd></div>@endif
            @if (StorefrontChoice::isTold(country: $ticket['storefront_country']))<div><dt>{{ translate('market') }}</dt><dd class="k-parley__market"><x-k.flag :market="$ticket['storefront_country']" :size="20" /> {{ StorefrontChoice::nameOf(country: $ticket['storefront_country']) }}</dd></div>@endif
        </x-k.facts>
    </section>
</aside>
