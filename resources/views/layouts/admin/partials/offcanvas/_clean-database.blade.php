@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('clean_database') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseCeanDB_01" open>
            <summary>{{ translate('clean_database') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_shows_how_data_is_organized_across_different_parts_of_the_database.') }}
            {{ translate('before_cleaning_any_data,_carefully_verify_its_dependencies,_as_it_could_affect_other_sections_due_to_the_sensitive_nature_of_this_information.') }}</p>
        </details>
    </div>
</div>
