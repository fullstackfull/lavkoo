{{-- The departments of the shop down the side of a phone's menu, and what the chosen one holds in pictures beside them. --}}
<div class="lk-phone-departments" data-lk-tabs>
    @if ($menu['image'])
        <{{ $menu['link'] ? 'a' : 'div' }} class="lk-phone-departments__campaign" @if ($menu['link']) href="{{ $menu['link'] }}" @endif>@include('theme-sections.partials.picture', ['card' => $menu])</{{ $menu['link'] ? 'a' : 'div' }}>
    @endif
    @if ($links)
        <div class="lk-menu-links">
            @foreach ($links as $menuLink)
                <a class="lk-menu-link is-{{ $menuLink['tone'] }}" href="{{ $menuLink['link'] }}"><span>{{ $menuLink['text'] }}</span></a>
            @endforeach
        </div>
    @endif
    <div class="lk-phone-departments__side" role="tablist" aria-orientation="vertical" aria-label="{{ translate('categories') }}">
        @foreach ($departments as $department)
            <button type="button" role="tab" id="lk-department-{{ $department->id }}" aria-controls="lk-department-{{ $department->id }}-held" aria-selected="{{ $loop->first ? 'true' : 'false' }}" @if (!$loop->first) tabindex="-1" @endif>
                <img loading="lazy" width="40" height="40" {{ sizedPicture(getStorageImages(path: $department->icon_full_url, type: 'category'), sizes: '40px') }} alt="">
                <span>{{ $department->name }}</span>
            </button>
        @endforeach
    </div>
    <div class="lk-phone-departments__held">
        @foreach ($departments as $department)
            <div role="tabpanel" id="lk-department-{{ $department->id }}-held" aria-labelledby="lk-department-{{ $department->id }}" @if (!$loop->first) hidden @endif>
                <a class="lk-phone-departments__all" href="{{ route('category-products', ['slug' => $department->wordInItsAddress()]) }}"><span>{{ $department->name }}</span><span>{{ translate('view_all') }}</span></a>
                @if ($department->childes->isNotEmpty())
                    <div class="lk-phone-departments__grid">
                        @foreach ($department->childes as $held)
                            <a href="{{ route('category-products', ['slug' => $held->wordInItsAddress()]) }}">
                                <img loading="lazy" width="120" height="120" {{ sizedPicture(getStorageImages(path: $held->icon_full_url, type: 'category'), sizes: '120px') }} alt="">
                                <span>{{ $held->name }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>
    <a class="lk-phone-departments__more" href="{{ route('categories') }}">{{ translate('view_more') }}</a>
</div>
