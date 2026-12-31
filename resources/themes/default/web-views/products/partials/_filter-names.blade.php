{{-- One group of names that narrows a list: brands, publishing houses, authors, shades, options. Expects $title and $rows [[id, name, count or null, href, on]], a shade with its `shade` as well; $key ("brand_ids") when several may be chosen in place, $search what its field asks for.
     Each is a link to its own page, so it also opens in a new tab; with a $key the script turns it into a tick. --}}
<fieldset class="lk-narrow__part" data-lk-names>
    <legend>{{ $title }}</legend>
    @if (count($rows) > 8 && ($search ?? null))
        <span class="lk-narrow__search"><x-lk.icon name="search" /><input type="search" autocomplete="off" placeholder="{{ $search }}" aria-label="{{ $search }}" data-lk-names-search></span>
    @endif
    <ul class="lk-narrow__names" @if ($key ?? null) data-lk-many="{{ $key }}" @endif data-lk-more="8">
        @foreach ($rows as $row)
            <li><a href="{{ $row['href'] }}" @if ($key ?? null) data-value="{{ $row['id'] }}" @endif @if ($row['on']) aria-current="true" @endif><span class="lk-narrow__box @if ($row['shade'] ?? null) is-shade @endif" @if ($row['shade'] ?? null) style="--shade: {{ $row['shade'] }}" @endif aria-hidden="true"></span><span dir="auto">{{ $row['name'] }}</span>@if ($row['count'] !== null)<small>{{ $row['count'] }}</small>@endif</a></li>
        @endforeach
    </ul>
    <p class="lk-narrow__none" hidden>{{ translate('No_Data_Found') }}</p>
    @if (count($rows) > 8)<button type="button" class="lk-narrow__more" data-lk-more-of aria-expanded="false" data-less="{{ translate('show_less') }}">{{ translate('show_all') }}: <bdi>{{ count($rows) }}</bdi></button>@endif
</fieldset>
