@use('App\Services\Fulfillment\Support\HtmlSanitizer')
<div class="lk-text is-{{ $s['text_columns'] }} is-{{ $s['text_size'] }} ml-reveal">{!! HtmlSanitizer::clean($s['content']) !!}</div>
@if (!empty($s['link']))<p class="lk-text__more"><a class="ml-btn" href="{{ $s['link'] }}">{{ $s['button_text'] ?: translate('read_more') }}</a></p>@endif
