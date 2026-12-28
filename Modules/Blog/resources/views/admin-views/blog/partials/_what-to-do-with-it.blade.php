{{-- The switch of one article and what can be done with it. Pass $blog and the $title it is called by. --}}
<form action="{{ route('admin.blog.blog-status-update', $blog->id) }}" class="single-blog-status-form no-reload-form" method="post" id="blog-list-status{{ $blog->id }}-form" data-id="blog-list-status-form">
    @csrf
    <input type="hidden" name="product_id" value="">
    <label class="switcher" for="single-blog-status-{{ $blog->id }}" @unless ($blog->is_published) data-k-tip="{{ translate('it_can_be_shown_once_it_is_published') }}" @endunless>
        <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="single-blog-status-{{ $blog->id }}"
               aria-label="{{ translate('readers_see_it') }}: {{ $title }}"
               {{$blog['status'] == 1 && $blog->is_published ? 'checked' : ''}}
               {{ $blog->is_published ? '' : 'disabled' }}
               data-modal-type="input-change-form"
               data-modal-form="#blog-list-status{{ $blog->id }}-form"
               data-on-title="{{ asked(translate('show_this_article_to_readers')) }}"
               data-off-title="{{ asked(translate('take_this_article_off_the_page')) }}"
               data-on-message="<p>{{ translate('it_stands_in_the_blog_of_the_shop_again') }}</p>"
               data-off-message="<p>{{ translate('it_leaves_the_blog_of_the_shop_and_stays_in_this_list') }}</p>">
        <span class="switcher_control"></span>
    </label>
</form>
<div class="k-mag__acts">
    @if($blog->is_published && $blog->status == 1)
        <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" target="_blank" rel="noopener" href="{{ route('frontend.blog.details', ['slug' => $blog->slug]) }}" data-k-tip="{{ translate('see_it_in_the_shop') }}" aria-label="{{ translate('see_it_in_the_shop') }}: {{ $title }}"><x-k.icon name="external" :size="16" /></a>
    @endif
    @if($blog->is_draft == 1 && $blog->is_published)
        <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" href="{{ route('admin.blog.draft-edit', $blog->id) }}" data-k-tip="{{ translate('go_on_with_its_draft') }}" aria-label="{{ translate('go_on_with_its_draft') }}: {{ $title }}"><x-k.icon name="file-text" :size="16" /></a>
    @endif
    @if($blog->is_published)
        <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" href="{{ route('admin.blog.edit', ['id' => $blog->id]) }}" data-k-tip="{{ translate('edit') }}" aria-label="{{ translate('edit') }}: {{ $title }}"><x-k.icon name="edit" :size="16" /></a>
    @endif
    <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon delete-data-without-form" data-id="{{ $blog->id }}" data-action="{{ route('admin.blog.delete') }}" data-sure="{{ translate('delete_this_article') }}" data-text="“{{ $title }}” {{ translate('cannot_be_brought_back_once_it_is_deleted') }}" data-k-tip="{{ translate('delete') }}" aria-label="{{ translate('delete') }}: {{ $title }}"><x-k.icon name="trash" :size="16" /></button>
</div>
