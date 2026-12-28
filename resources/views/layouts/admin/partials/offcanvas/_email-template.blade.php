@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Email_Template') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseET_01" open>
            <summary>{{ translate('get_Email') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_allows_you_to_activate_email_notifications_that_will_be_sent_to_users_when_designated_actions_are_performed_or_events_are_completed.') }}</p>
        </details>
        <details id="collapseET_02">
            <summary>{{ translate('Editor') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_allows_you_to_create_custom_email_templates_that_are_triggered_by_specific_actions_or_events.') . ' ' . translate('use_the_editor_provided_to_fully_set_up_your_template.') . ' ' . translate('a_live_preview_of_your_setup_is_shown_next_to_the_editor.') }}</p>
        </details>
        <details id="collapseET_03">
            <summary>{{ translate('Preview') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_preview_displays_the_email_templates_that_have_been_set_up_in_the_editor_section.') }}
            {{ translate('all_the_modifications_you_have_made_can_be_seen_here.') }}</p>
        </details>
    </div>
</div>
