{{-- The names of a place in one language. Expects $language, $ofTheLanguage, $mayEdit and $change. --}}
<li><span>{{ $language === '' ? translate('no_language_said') : strtoupper($language) }}</span>
    <ul>@foreach ($ofTheLanguage as $one)
        <li @class(['is-refused' => $one->is_refused])><b dir="auto">{{ $one->name }}</b> <small>{{ translate('name_kind_' . $one->kind) }}@if ($one->written_by) · {{ translate('written_by_the_shop') }}@elseif ($one->source) · {{ $one->source }}@endif @if ($one->is_refused) · {{ translate('not_used') }}@endif</small>
            @if ($mayEdit && !$one->is_refused)<form method="POST" action="{{ $change }}" data-k-asks="{{ translate('this_name_is_no_longer_used_sure') }}">@csrf<input type="hidden" name="change" value="refuse_name"><input type="hidden" name="name_id" value="{{ $one->id }}"><button class="k-round" type="submit" aria-label="{{ translate('stop_using_the_name') }}: {{ $one->name }}" data-k-tip="{{ translate('stop_using_the_name') }}"><x-k.icon name="close" :size="15" /></button></form>@endif</li>
    @endforeach</ul></li>
