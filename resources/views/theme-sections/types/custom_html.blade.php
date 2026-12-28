@use('App\Services\Fulfillment\Support\HtmlSanitizer')
{{-- Formatted text, printed as the app's own text widget prints it. A theme published before the text was cleaned on saving is cleaned here. --}}
<div class="lk-text is-free ml-reveal ml-custom-html">{!! HtmlSanitizer::clean($s['content'] ?? '') !!}</div>
