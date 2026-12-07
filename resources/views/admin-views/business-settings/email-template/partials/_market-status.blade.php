{{--
    ONE market's own e-mail template (I1-03).

    This replaces the platform's status card rather than sitting beside it, because the switch means something different here and a control
    that reads "users will receive this mail" would be misleading: `MarketEmailTemplate` reads an override whose status is 0 as NOT WRITTEN
    and sends the platform's template, so switching a market off makes it FOLLOW THE PLATFORM and keeps its wording for later. A template
    screen cannot stop one market's order confirmations, and should not look as though it can.
--}}
<div class="card mb-3">
    <div class="card-body">
        <div class="alert alert-soft-info mb-4">
            {{ translate('you_are_writing_the_template_of_one_market') }}: <strong>{{ $market }}</strong>.
            @if($marketTemplate === null)
                {{ translate('this_market_follows_the_platforms_template_until_you_save_one_of_its_own') }}.
            @else
                {{ translate('the_platforms_template_is_not_changed_by_anything_on_this_screen') }}.
            @endif
        </div>
        <div class="row align-items-center g-3">
            <div class="col-md-8 col-xl-9">
                <h2>{{ translate('send_this_market_its_own_template') }}?</h2>
                <p class="mb-0 fs-12">{{ translate('switched_off_this_market_follows_the_platforms_template_and_keeps_its_own_wording') }}.</p>
            </div>
            <div class="col-md-4 col-xl-3">
                <form action="{{ route('admin.system-setup.email-templates.update-status', [$template['template_name'], $template['user_type']]) }}"
                      method="post" id="email-template-status-form" class="no-reload-form">
                    @csrf
                    <input type="hidden" name="market" value="{{ $market }}">
                    <div class="d-flex justify-content-between align-items-center gap-3 border rounded px-20 py-3 user-select-none">
                        <span class="fw-medium text-dark">{{ translate('Status') }}</span>
                        <label class="switcher" for="email-template-status">
                            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status"
                                   id="email-template-status"
                                   {{ $marketTemplate !== null && $marketTemplate['status'] == 1 ? 'checked' : '' }}
                                   data-modal-type="input-change-form" data-modal-form="#email-template-status-form">
                            <span class="switcher_control"></span>
                        </label>
                    </div>
                </form>
            </div>
            @if($marketTemplate !== null)
                <div class="col-12">
                    <form action="{{ route('admin.system-setup.email-templates.forget-market', [$template['template_name'], $template['user_type']]) }}"
                          method="post">
                        @csrf
                        <input type="hidden" name="market" value="{{ $market }}">
                        <button type="submit" class="btn btn-outline-danger">
                            {{ translate('remove_this_markets_template') }}
                        </button>
                    </form>
                </div>
            @endif
        </div>
    </div>
</div>
