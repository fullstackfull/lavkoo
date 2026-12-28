{{--
    ONE market's own e-mail template (I1-03).

    This replaces the platform's status rather than sitting beside it, because the switch means something different here and a control
    that reads "users will receive this mail" would be misleading: `MarketEmailTemplate` reads an override whose status is 0 as NOT WRITTEN
    and sends the platform's template, so switching a market off makes it FOLLOW THE PLATFORM and keeps its wording for later. A template
    screen cannot stop one market's order confirmations, and should not look as though it can.
--}}
<section class="k-pane k-leaves k-leaves--market">
    <x-k.flag :market="$market" :size="44" class="k-leaves__seal" />
    <div>
        <h2>{{ \App\Services\Notification\WhatALetterIsFor::nameOf(letter: $template['template_name']) }}</h2>
        <p>{{ translate('you_are_writing_the_template_of_one_market') }}: <strong>{{ \App\Services\Storefront\StorefrontChoice::nameOf($market) }}</strong>.
            @if($marketTemplate === null)
                {{ translate('this_market_follows_the_platforms_template_until_you_save_one_of_its_own') }}.
            @else
                {{ translate('the_platforms_template_is_not_changed_by_anything_on_this_screen') }}.
            @endif
        </p>
        <p>{{ translate('switched_off_this_market_follows_the_platforms_template_and_keeps_its_own_wording') }}.</p>
    </div>
    <form action="{{ route('admin.system-setup.email-templates.update-status', [$template['template_name'], $template['user_type']]) }}" method="post" id="email-template-status-form" class="no-reload-form">
        @csrf
        <input type="hidden" name="market" value="{{ $market }}">
        <div class="k-leaves__turn"><label class="k-leaves__said" for="email-template-status">{{ translate('send_this_market_its_own_template') }}</label><label class="switcher" for="email-template-status">
            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="email-template-status"
                   {{ $marketTemplate !== null && $marketTemplate['status'] == 1 ? 'checked' : '' }}
                   data-modal-type="input-change-form" data-modal-form="#email-template-status-form">
            <span class="switcher_control"></span></label></div>
    </form>
    @if($marketTemplate !== null)
        <form class="k-leaves__forget" action="{{ route('admin.system-setup.email-templates.forget-market', [$template['template_name'], $template['user_type']]) }}" method="post">
            @csrf
            <input type="hidden" name="market" value="{{ $market }}">
            <button type="submit" class="k-btn k-btn--ghost"><x-k.icon name="undo" :size="17" />{{ translate('remove_this_markets_template') }}</button>
        </form>
    @endif
</section>
