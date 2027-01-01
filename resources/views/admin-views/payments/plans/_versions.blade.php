<nav class="k-versions" aria-label="{{ translate('versions') }}">
    @foreach ($versions as $version)
        <a href="{{ route('admin.payments.plans.version', ['number' => $version->number, 'market' => $market->key]) }}" @if ($version->number === $openNumber) aria-current="page" @endif>
            <b class="k-num">{{ $version->number }}</b><span>{{ $version->words ?? '–' }}</span>
            <small>{{ dateForItsReaders($version->created_at, 'j M, H:i') }}</small>
        </a>
    @endforeach
</nav>
