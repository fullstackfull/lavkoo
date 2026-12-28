<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('AI_Configuration_Guideline') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapsePurpose" open>
            <summary>{{ translate('Purpose') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('To_configure_your_preferred_AI_provider_(e.g.,_OpenAI)_by_entering_the_necessary_credentials_and_managing_usage_limits_for_AI_based_features_like_content_generation_or_image_processing') }}</p>
        </details>
        <details id="collapseAiFeatureToggle">
            <summary>{{ translate('AI_Feature_Toggle') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('Use_this_switch_to_turn_AI_features_on_or_off_for_your_platform.') }}</p>
            <ul>
                <li>{{ translate('When_ON') }}: {{ translate('AI_tools_like_content_and_image_generation_will_work.') }}</li>
                <li>{{ translate('When_OFF') }}: {{ translate('all_AI_features_will_stop_working_until_you_turn_it_back_on.') }}</li>
            </ul>
        </details>
        <details id="collapseAiFeatureEnableOpenAlConfigurationToggle">
            <summary>{{ translate('Enable OpenAl Configuration') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <ol class="k-told-steps">
                <li>{{ translate('Go to the OpenAl API platform and') }} <a target="_blank" href="{{ 'https://platform.openai.com/docs/overview' }}">{{ translate('Sign up') }}</a> {{ translate('or') }} <a target="_blank" href="{{ 'https://platform.openai.com/docs/overview' }}">{{ translate('Log in.') }}</a></li>
                <li>{{ translate('Create_a_new_API_key_and_use_it_in_the_OpenAI_API_key_section.') }}</li>
                <li>{{ translate('Get your OpenAI Organization ID and enter it here for access and billing.') }}</li>
            </ol>
        </details>
        <details id="collapseVendorLimitsOnUsingAIToggle">
            <summary>{{ translate('Vendor Limits On Using AI') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <h3>{{ translate('Limit_For_Section_Wise_Data_Generation') }}</h3>
            <p>{{ translate('Set how many times AI can generate data for each element of the vendor panel or app') }}</p>
            <h3>{{ translate('Limit_For_Image_Based_Data_Generation') }}</h3>
            <p>{{ translate('Set how many times AI can generate data from an image upload in vendor panel or vendor app') }}</p>
        </details>
        <details id="collapseTip">
            <summary>{{ translate('Tip') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('you_need_to_enter_the_correct_api_details_and_limits_so_the_AI_tools_(like_text_or_image_generation)_can_work_without_errors.') }}</p>
        </details>
    </div>
</div>
