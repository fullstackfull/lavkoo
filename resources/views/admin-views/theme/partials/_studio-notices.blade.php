{{-- What is to be known about this version, each in one line under the shop that opens upwards. --}}
<div id="ts-notices" class="tb-notices">
    {{-- What would stop this version going live. Publishing is refused while any of these stands, so it is said here, next to the sections it names, rather than as a rejection on the
         way out. --}}
    @if (!empty($publishCheck['blocking']))
        <details class="tb-note tb-note--stop">
            <summary><x-k.icon name="alert" :size="16" /> {{ translate('this_version_cannot_be_published_yet') }} <b class="k-num">{{ count($publishCheck['blocking']) }}</b></summary>
            <div class="tb-note__body">
                <ul>
                    @foreach ($publishCheck['blocking'] as $finding)
                        <li>
                            @if ($finding['section_id'] && $finding['page'] === $page)
                                <button type="button" class="tb-jump" data-tb-jump="{{ $finding['section_id'] }}">{{ translate($finding['label']) }}</button>
                            @else
                                {{ translate($finding['label']) }}
                                @if ($finding['page'] !== $page)<span class="tb-compat__where">({{ translateIfKnown($finding['page']) }})</span>@endif
                            @endif
                            <span>{{ translate($finding['reason_key']) }}. {{ translate($finding['fix_key']) }}.</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </details>
    @endif

    {{-- Go-live checklist: composing sections changes nothing for customers until a version is published. The way there is one click, right here. --}}
    @if ($goLive && !$goLive['live'])
        <details class="tb-note tb-golive">
            <summary><i class="tb-note__glow" aria-hidden="true"></i> {{ translate('this_design_is_not_live_yet') }}</summary>
            <div class="tb-note__body">
                <p>{{ translate('publish_this_version_to_show_its_sections_and_colours_to_customers') }}</p>
                @if (!$goLive['active'] && $goLive['published'])
                    <form method="post" action="{{ route('admin.theme.activate') }}">
                        @csrf
                        <input type="hidden" name="id" value="{{ $theme->id }}">
                        <input type="hidden" name="return_to_builder" value="{{ $page }}">
                        <button type="submit" class="k-btn k-btn--secondary k-btn--block">{{ translate('show_it_to_customers') }}</button>
                    </form>
                @endif
                @if ($editable)
                    <form method="post" action="{{ route('admin.theme.version.publish') }}">
                        @csrf
                        <input type="hidden" name="version_id" value="{{ $version->id }}">
                        <input type="hidden" name="return_to_builder" value="{{ $page }}">
                        @include('admin-views.theme.partials._show-to-customers')
                        <button type="submit" class="k-btn k-btn--primary k-btn--block">{{ translate('publish_this_version') }}</button>
                    </form>
                @endif
            </div>
        </details>
    @endif

    {{-- App coverage: which of this version's sections the customer app cannot draw. Shown while the merchant can still act on it (swap the section, or accept the web-only gap knowingly)
         rather than discovered on a shopper's phone. --}}
    @if (!empty($compatibility['withheld']))
        <details class="tb-note tb-compat">
            <summary><x-k.icon name="smartphone" :size="16" /> {{ translate('the_mobile_app_will_show') }} <b class="k-num" dir="ltr">{{ $compatibility['app_supported'] }} / {{ $compatibility['sections'] }}</b></summary>
            <div class="tb-note__body">
                <p>{{ translate('these_render_on_the_website_only') }}:</p>
                <ul>
                    @foreach ($compatibility['withheld'] as $gap)
                        <li>
                            {{ translate($gap['label']) }}@if($gap['count'] > 1) ×{{ $gap['count'] }}@endif:
                            {{ translate($gap['reason']) }}
                        </li>
                    @endforeach
                </ul>
            </div>
        </details>
    @endif

    @if (!empty($bannerGaps) && $editable)
        <details class="tb-note" id="tb-gap-note">
            <summary><x-k.icon name="image" :size="16" /> {{ translate('some_of_your_published_banners_will_not_show_on_this_composed_home_page') }} <b class="k-num">{{ count($bannerGaps) }}</b></summary>
            <div class="tb-note__body">
                <p>{{ translate('a_composed_home_replaces_the_built_in_page_add_a_banners_from_dashboard_section_for_each_type_you_still_want') }}</p>
                @foreach ($bannerGaps as $gap)
                    <button type="button" class="k-btn k-btn--secondary k-btn--block tb-gap-add"
                            data-banner-type="{{ $gap['type'] }}"
                            data-layout="{{ $gap['type'] === 'Main Banner' ? 'carousel' : 'grid' }}"><x-k.icon name="plus" :size="16" /> {{ $gap['label'] }}: {{ $gap['count'] }}</button>
                @endforeach
            </div>
        </details>
    @endif
</div>
