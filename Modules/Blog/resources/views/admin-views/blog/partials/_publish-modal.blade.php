<x-k.dialog id="toggle-status-publish-modal" size="narrow" scene="megaphone" :title="translate('publish_this_article')" :lead="translate('readers_find_it_in_the_blog_at_once')">
    <div class="k-manu__answers">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{translate('Not_Now')}}</button>
        <button type="button" class="btn btn-primary publish-blog" id="publish-blog-submit-btn" data-bs-dismiss="modal">{{ translate('Publish') }}</button>
    </div>
</x-k.dialog>
