{{-- The three heights of the tree: how many categories stand at each, and which of them this page shows. Pass $heights and $height. --}}
<nav class="k-heights" aria-label="{{ translate('Category_Setup') }}">
    @foreach ([['categories', 'admin.category.view'], ['sub_Categories', 'admin.sub-category.view'], ['sub_Sub_Categories', 'admin.sub-sub-category.view']] as $at => [$name, $route])
        <a class="k-heights__one k-heights__one--{{ $at }}" href="{{ route($route) }}" @if ($at === $height) aria-current="page" @endif>
            <i aria-hidden="true"></i>
            <span>{{ translate($name) }}</span>
            <b class="k-num">{{ $heights[$at] }}</b>
        </a>
    @endforeach
</nav>
