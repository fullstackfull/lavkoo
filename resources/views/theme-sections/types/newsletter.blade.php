{{-- A letter with a line on it to write one's address on. `panel` is the whole sheet, `split` has the promise beside the sheet, `inline` is only the line between two sections. --}}
@php $newsStyle = $s['style'] ?? 'panel'; @endphp
<div class="ml-news ml-news--{{ $newsStyle }} ml-reveal">
    @if (!empty($s['title']) || !empty($s['subtitle']))
        <div class="ml-news__said">
            @if (!empty($s['title']))<h2>{{ $s['title'] }}</h2>@endif
            @if (!empty($s['subtitle']))<p>{{ $s['subtitle'] }}</p>@endif
        </div>
    @endif
    @if ($newsStyle !== 'inline')<span class="ml-news__stamp" aria-hidden="true"><x-lk.scene name="rings" height="64" /></span>@endif
    <form class="ml-news-form" action="{{ route('subscription') }}" method="post">
        @csrf
        <label><x-lk.icon name="mail" /><input type="email" name="subscription_email" required autocomplete="email" dir="auto" placeholder="{{ translate('your_email_address') }}" aria-label="{{ translate('email') }}"></label>
        <button type="submit" class="ml-btn">{{ translate('subscribe') }}</button>
    </form>
</div>
