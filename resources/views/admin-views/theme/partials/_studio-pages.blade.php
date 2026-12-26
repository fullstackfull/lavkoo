@use('App\Services\Theme\ShopScreens')
@php($addressOf = fn (string $slug): string => route('admin.theme.builder.index', ['page' => $slug, 'version' => $version->id, 'channel' => $channel]))
<ul class="ts-pages">
    @foreach ($pages as $availablePage)
        @php($isOwn = $availablePage['kind'] === 'custom')
        @if ($availablePage['kind'] === ShopScreens::ZONE && !$loop->first && $pages[$loop->index - 1]['kind'] !== ShopScreens::ZONE)
            <li class="ts-pages__head">{{ translate('pages_the_shop_already_has') }}</li>
        @endif
        <li class="{{ $availablePage['slug'] === $page ? 'is-current' : '' }} {{ $availablePage['enabled'] ? '' : 'is-off' }}">
            <a href="{{ $addressOf($availablePage['slug']) }}" @if($availablePage['slug'] === $page) aria-current="page" @endif>
                <strong dir="auto">{{ $titleOfPage($availablePage['slug']) }}</strong>
                <small dir="auto">{{ $isOwn ? '/p/' . $availablePage['slug'] : match (true) {
                    $availablePage['slug'] === 'home' => '/',
                    $availablePage['kind'] === ShopScreens::ZONE => translate('on_the_website_and_in_the_app'),
                    default => translate('on_every_page'),
                } }}</small>
            </a>
            @if ($isOwn && $editable && !empty($availablePage['id']))
                <form method="post" action="{{ route('admin.app-builder.pages.update') }}">
                    @csrf
                    <input type="hidden" name="page_id" value="{{ $availablePage['id'] }}">
                    <input type="hidden" name="enabled" value="{{ $availablePage['enabled'] ? 0 : 1 }}">
                    <button type="submit" class="tb-item__eye" title="{{ translate($availablePage['enabled'] ? 'turn_this_page_off' : 'turn_this_page_on') }}"
                            aria-label="{{ translate($availablePage['enabled'] ? 'turn_this_page_off' : 'turn_this_page_on') }}"><i class="fi {{ $availablePage['enabled'] ? 'fi-rr-eye' : 'fi-rr-eye-crossed' }}"></i></button>
                </form>
            @endif
        </li>
    @endforeach
</ul>
@if ($editable)
    <form method="post" action="{{ route('admin.app-builder.pages.store') }}" class="ts-new-page">
        @csrf
        <input type="hidden" name="version_id" value="{{ $version->id }}">
        <input type="hidden" name="channel" value="{{ $channel }}">
        <label for="ts-page-title">{{ translate('new_page') }}</label>
        <input type="text" id="ts-page-title" name="title" class="tb-input" maxlength="80" required placeholder="{{ translate('name_of_the_page') }}">
        <label for="ts-page-slug">{{ translate('address_in_latin_letters') }}</label>
        <input type="text" id="ts-page-slug" name="slug" class="tb-input" maxlength="60" pattern="[a-z0-9\-]+" dir="ltr" placeholder="gift-guide">
        <label class="ts-check"><input type="checkbox" name="shared" value="1" checked> {{ translate('on_the_website_and_in_the_app') }}</label>
        <button type="submit" class="tb-icon-btn tb-icon-btn--primary ts-wide">{{ translate('Add_Page') }}</button>
    </form>
    <a class="tb-hint" href="{{ route('admin.app-builder.pages', ['channel' => $channel]) }}">{{ translate('manage_pages') }}</a>
@endif
