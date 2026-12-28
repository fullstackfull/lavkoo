{{-- Nobody writes these lines: they are what two pictures of the API differ in. --}}
<nav class="k-segments k-manual__sift" data-k-segments aria-label="{{ translate('filter') }}">
    @foreach (['' => translate('everything'), 'breaking' => translate('old_clients_break'), 'warning' => translate('worth_a_look')] as $value => $label)
        <a href="{{ route('admin.developer.section', array_filter(['section' => 'changelog', 'severity' => $value])) }}" @if (request()->query('severity') === ($value ?: null)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
<div class="k-manual__pair k-manual__pair--wide">
    <section class="k-pane k-page">
        @forelse (collect($data['changes'])->groupBy(fn (object $change): string => substr($change->detected_at, 0, 10)) as $day => $changes)
            <h2>{{ dateForItsReaders(date: $day, format: 'j F Y') }}</h2>
            @foreach ($changes as $change)
                @include('admin-views.telemetry.developer._change', ['change' => $change])
            @endforeach
        @empty
            <x-k.empty scene="hourglass" :title="translate('no_change_has_been_found')" :text="translate('changes_are_found_by_comparing_two_pictures_of_the_api_take_one_now_and_the_next_has_something_to_be_compared_with')" />
        @endforelse
    </section>
    <section class="k-pane k-page">
        <h2>{{ translate('pictures_of_the_api') }}</h2>
        @forelse ($data['snapshots'] as $snapshot)
            <p class="k-shot"><b dir="auto">{{ $snapshot->label }}</b><span class="k-apart"><span>{{ \Carbon\Carbon::parse($snapshot->captured_at)->diffForHumans() }}</span><span>{{ translate('endpoints') }}: <b class="k-num">{{ number_format($snapshot->endpoint_count) }}</b></span>@if ($snapshot->app_version)<bdi>v{{ $snapshot->app_version }}</bdi>@endif</span></p>
        @empty
            <p>{{ translate('no_picture_has_been_taken_yet') }}</p>
        @endforelse
        <form action="{{ route('admin.developer.snapshot') }}" method="POST" class="k-take">
            @csrf
            <x-k.field :label="translate('name_of_this_release')" for="snapshot-label">
                <input type="text" name="label" id="snapshot-label" class="form-control" maxlength="96" dir="auto">
            </x-k.field>
            <button type="submit" class="k-btn k-btn--primary">{{ translate('take_it') }}</button>
        </form>
    </section>
</div>
