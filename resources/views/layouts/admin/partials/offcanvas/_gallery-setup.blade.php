@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Local_Storage') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseGallery_01" open>
            <summary>{{ translate('Local_Storage') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('local_storage_refers_to_the_main_server_where_your_website_is_hosted.') . ' ' . translate('it_is_used_to_store_product_images_and_other_media_files_directly_on_your_server,_allowing_you_to_manage_and_access_them_without_relying_on_external_storage_services.') }}</p>
        </details>
        <details id="collapseGallery_02">
            <summary>{{ translate('3rd-party_storage') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('3rd-party_storage_means_you_keep_your_product_pictures_on_a_different_online_storage_place_(like_google_cloud_or_amazon_s3)_instead_of_directly_on_servers.') }}
            {{ translate('this_can_help_your_website_load_images_faster_for_customers.') }}</p>
        </details>
        <details id="collapseGallery_03">
            <summary>{{ translate('Public_Folder') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('the_public_folder_makes_some_of_your_files_and_folders_viewable_by_anyone_online,_even_if_they_dont_have_an_account.') }}</p>
        </details>
        <details id="collapseGallery_04">
            <summary>{{ translate('add_image_option') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('admin_can_add_images_one_by_one,_or_use_multiple_image_uploads_to_add_many_pictures_at_the_same_time.') }}
            {{ translate('this_is_how_you_put_photos_on_your_website_for_people_to_see.') }}</p>
        </details>
        <details id="collapseGallery_05">
            <summary>{{ translate('add_zip_file_option') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('the_add_zip_file_option_allows_you_to_upload_multiple_files,_such_as_images_or_documents,_in_a_compressed_zip_archive.') }}
            {{ translate('this_can_significantly_speed_up_the_process_of_adding_several_items_to_your_platform_at_once,_saving_you_time_and_effort.') }}</p>
        </details>
    </div>
</div>
