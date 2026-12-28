<x-k.dialog id="toggle-status-publish-modal" size="narrow" scene="megaphone" :title="translate('are_you_sure_to_publish_the_blog_on_the_website')" :lead="translate('once_you_publish_the_blog_it_will_be_displayed_on_the_website_for_viewers')">
    <div class="k-manu__answers">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{translate('Not_Now')}}</button>
        <button type="button" class="btn btn-primary publish-blog" id="publish-blog-submit-btn" data-bs-dismiss="modal">{{ translate('Publish') }}</button>
    </div>
</x-k.dialog>
