{{-- The pictures the theme studio put into the pages of the shop, as contact sheets: a line for every page, a strip for every section of it. --}}
<section class="k-contacts" id="theme-banner-groups">
    <header class="k-contacts__head">
        <h2 class="k-title">{{ translate('theme_banners_grouped_by_section') }}</h2>
        @if (Route::has('admin.theme.builder.index'))
            <a href="{{ route('admin.theme.builder.index') }}" class="k-btn k-btn--secondary k-btn--sm">{{ translate('Open_Theme_Builder') }}</a>
        @endif
    </header>
    @foreach (collect($themeGroups)->groupBy('page') as $page => $sections)
        <div class="k-contacts__page">
            <h3>{{ translate($page) }}</h3>
            <div class="k-contacts__strips">
                @foreach ($sections as $group)
                    <figure class="k-contacts__strip">
                        <div>
                            @foreach ($group['cards'] as $card)
                                @php
                                    $editable = !empty($card['banner_id']);
                                    $frames = $card['frames'] ?? array_filter([$card['image'] ?? null]);
                                @endphp
                                <a href="{{ $editable ? route('admin.banner.update', ['id' => $card['banner_id']]) : (Route::has('admin.theme.builder.index') ? route('admin.theme.builder.index', ['page' => $group['page']]) : '#') }}"
                                   @class(['k-contact', 'is-' . ($card['span'] ?? 'small'), 'is-off' => empty($card['published']) && $editable, 'is-linked' => $editable])
                                   data-k-tip="{{ implode(' — ', array_filter([$card['title'] ?? '', !empty($card['span']) ? translate($card['span'] . '_tile') : '', $editable ? translate('edit') : translate('in_builder')])) }}"
                                   aria-label="{{ ($editable ? translate('edit') : translate('in_builder')) . ' ' . ($card['title'] ?? '') }}">
                                    <img src="{{ $card['image'] ?: dynamicAsset(path: 'public/assets/back-end/img/400x400/img2.jpg') }}" alt="" loading="lazy">
                                    @if ($editable && empty($card['published']))<b class="k-contact__off">{{ translate('unpublished') }}</b>@endif
                                    @if (count($frames) > 1)
                                        <span class="k-contact__more">@foreach ($frames as $frame)<img src="{{ $frame }}" alt="" loading="lazy">@endforeach</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                        <figcaption>
                            {{ $group['label'] }}
                            @if (!empty($group['display']) || !empty($group['layout']))<span>{{ translate($group['display'] ?: $group['layout']) }}</span>@endif
                            @if ($group['status'] !== 'published')<b>{{ translate($group['status']) }}</b>@endif
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        </div>
    @endforeach
</section>
