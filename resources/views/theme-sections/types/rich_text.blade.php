@use('App\Services\Fulfillment\Support\HtmlSanitizer')
@php $folds = (int) ($s['fold_after'] ?? 0); $words = $sectionKey . '-words'; @endphp
<div class="lk-text is-{{ $s['text_columns'] }} is-{{ $s['text_size'] }} ml-reveal"@if ($folds) id="{{ $words }}" data-lk-fold style="--lk-fold:{{ $folds }}"@endif>{!! HtmlSanitizer::clean($s['content']) !!}</div>
@if ($folds)<p class="lk-text__fold" hidden><button type="button" aria-expanded="false" aria-controls="{{ $words }}" data-less="{{ translate('show_less') }}">{{ translate('read_more') }}</button></p>@endif
@if (!empty($s['link']))<p class="lk-text__more"><a class="ml-btn" href="{{ $s['link'] }}">{{ $s['button_text'] ?: translate('read_more') }}</a></p>@endif
