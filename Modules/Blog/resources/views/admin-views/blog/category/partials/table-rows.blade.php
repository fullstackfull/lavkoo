@if($categories->count() > 0)
    <ul class="k-topics__list">
        @foreach($categories as $key => $category)
            <li class="k-topics__tab">
                <span class="k-topics__name"><b><bdi>{{ $category->nameForItsReaders() }}</bdi></b><small>{{ $category->blogs_count > 0 ? countOf(of: 'article', count: $category->blogs_count) : translate('no_article_in_it_yet') }}</small></span>
                <button type="button" class="k-round k-round--small edit-category-btn" data-route="{{ route('admin.blog.category.info') }}" data-id="{{ $category->id }}" aria-label="{{ translate('change_the_name') }}" data-k-tip="{{ translate('change_the_name') }}"><x-k.icon name="edit" :size="16" /></button>
                <button type="button" class="k-round k-round--small delete-category" data-route="{{ route('admin.blog.category.delete') }}" data-id="{{ $category->id }}" aria-label="{{ translate('delete') }}" data-k-tip="{{ translate('delete') }}"><x-k.icon name="trash" :size="16" /></button>
                <form action="{{ route('admin.blog.category.status-update') }}" class="blog-category-status-form" method="post" id="blog-list-status-{{ $category->id }}-form">
                    @csrf
                    <input type="hidden" name="category_id" value="{{ $category->id }}">
                    <label class="switcher" for="blog-category-status-{{ $category->id }}">
                        <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="blog-category-status-{{ $category->id }}" aria-label="{{ translate('Status') }}"
                               {{ $category->status == 1 ? 'checked' : '' }}
                               data-modal-type="input-change-form"
                               data-modal-form="#blog-list-status-{{ $category->id }}-form"
                               data-on-title="{{ asked(translate('show_this_category')) }}"
                               data-off-title="{{ asked(translate('are_you_sure_to_turn_off_the_category')) }}"
                               data-on-message="<p>{{ translate('readers_can_choose_it_and_its_articles_carry_its_name') }}</p>"
                               data-off-message="<p>{{ translate('once_you_turn_off_it_will_not_be_accessed_when_selecting_the_category') }}</p>"
                               data-on-button-text="{{ translate('turn_on') }}"
                               data-off-button-text="{{ translate('turn_off') }}">
                        <span class="switcher_control"></span>
                    </label>
                </form>
            </li>
        @endforeach
    </ul>
    {{ $categories->appends(request()->except('page'))->render() }}
@else
    <x-k.empty scene="{{ filled(request('searchValue')) ? 'search_none' : 'shelf' }}" :title="translate(filled(request('searchValue')) ? 'no_category_like_this' : 'There_are_currently_no_blogs_category_available')" />
@endif
