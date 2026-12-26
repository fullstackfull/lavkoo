@use('App\Services\Fulfillment\Support\HtmlSanitizer')
@include('theme-sections.partials.heading')
<div class="lk-tabs is-{{ $s['style'] }} ml-reveal" data-lk-tabs>
    <div class="lk-tabs__bar" role="tablist" @if (!empty($s['title'])) aria-label="{{ $s['title'] }}" @endif>
        @foreach ($rawBlocks as $panel)
            <button type="button" role="tab" id="{{ $sectionKey }}-tab-{{ $loop->index }}" aria-controls="{{ $sectionKey }}-panel-{{ $loop->index }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" @if (!$loop->first) tabindex="-1" @endif>{{ $panel['settings']['title'] }}</button>
        @endforeach
    </div>
    @foreach ($rawBlocks as $panel)
        <div class="lk-text" role="tabpanel" id="{{ $sectionKey }}-panel-{{ $loop->index }}" aria-labelledby="{{ $sectionKey }}-tab-{{ $loop->index }}" @if (!$loop->first) hidden @endif>{!! HtmlSanitizer::clean($panel['settings']['content'] ?? '') !!}</div>
    @endforeach
</div>
