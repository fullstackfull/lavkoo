{{-- What the articles are about, in one line that slides on a phone; the search keeps the subject that is chosen. `$here` is the route of the list, `$searchId` the name of its search. --}}
<nav class="lk-journal__subjects" aria-label="{{ translate('subjects') }}">
    <a href="{{ route($here, $blogKeeps) }}" @if (request('category') == '') aria-current="page" @endif>{{ translate('all') }}</a>
    @foreach ($blogCategoryList as $blogCategory)
        <a href="{{ route($here, ['category' => $blogCategory?->name, ...$blogKeeps]) }}" @if (request('category') == $blogCategory?->name) aria-current="page" @endif>{{ $blogCategory->name }}</a>
    @endforeach
</nav>
<form action="{{ route($here, $blogKeeps) }}" method="get" id="{{ $searchId }}-form" class="lk-journal__search" role="search">
    @if (request('locale'))<input type="hidden" name="locale" value="{{ request('locale') }}">@endif
    @if (request('theme'))<input type="hidden" name="theme" value="{{ request('theme') }}">@endif
    @if (request('category'))<input type="hidden" name="category" value="{{ request('category') }}">@endif
    <x-lk.icon name="search" />
    <input type="search" name="search" id="{{ $searchId }}" value="{{ request('search') }}" placeholder="{{ translate('search_in_the_articles') }}" aria-label="{{ translate('search_in_the_articles') }}" required>
</form>
@if (request('search') || request('writer'))
    <p class="lk-journal__found" role="status">
        @if (request('search')){{ translate('found_for_your_search') }}: <b>{{ $found > 0 ? countOf(of: 'article', count: $found) : translate('nothing') }}</b>@else{{ translate('written_by') }} <b>{{ request('writer') }}</b>@endif
        <a href="{{ route($here, array_filter(['category' => request('category'), ...$blogKeeps])) }}"><x-lk.icon name="close" />{{ translate('show_all_articles') }}</a>
    </p>
@endif
