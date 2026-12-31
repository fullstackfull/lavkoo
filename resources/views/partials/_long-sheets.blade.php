@use('App\Models\LongSheet')
@use('App\Services\Documents\LongSheets')
@use('Illuminate\Support\Str')
{{-- The long lists a person asked for. Expects $sheets and $fetchedAt (sheet → address of its file). A page with a list still in work opens itself again. --}}
@if ($sheets->whereIn('status', [LongSheet::WAITING, LongSheet::WRITING])->isNotEmpty())
    @push('css_or_js')<meta http-equiv="refresh" content="20">@endpush
@endif
@if ($sheets->isEmpty())
    <x-k.empty icon="download" :title="translate('no_list_waits_for_you')" :text="strtr(translate('a_list_of_more_than_:count_lines_is_prepared_here'), [':count' => number_format(LongSheets::LINES)])" />
@else
    <section class="k-pane k-traits">
        <ul>
            @foreach ($sheets as $sheet)
                <li class="k-trait">
                    <div class="k-trait__name">
                        <h2><bdi>{{ $sheet->name ?? Str::headline(str_replace('/', ' ', Str::after((string) parse_url($sheet->address, PHP_URL_PATH), $sheet->panel === 'admin' ? 'admin/' : 'vendor/'))) }}</bdi></h2>
                        <p>{{ translate('lines') }}: <b class="k-num">{{ number_format($sheet->lines) }}</b></p>
                    </div>
                    <div class="k-strips">
                        @switch($sheet->status)
                            @case(LongSheet::READY)<x-k.badge tone="success">{{ translate('ready') }}</x-k.badge>@break
                            @case(LongSheet::FAILED)<x-k.badge tone="danger">{{ translate('it_could_not_be_prepared_ask_for_it_again') }}</x-k.badge>@break
                            @default<x-k.badge tone="info">{{ translate('it_is_being_prepared') }}</x-k.badge>
                        @endswitch
                        <x-k.chip :key="translate('asked_for_at')"><time datetime="{{ $sheet->created_at }}">{{ dateForItsReaders(date: $sheet->created_at, format: 'j F') }} <bdi class="k-num">{{ $sheet->created_at->format('H:i') }}</bdi></time></x-k.chip>
                    </div>
                    @if ($sheet->status === LongSheet::READY)<x-k.button variant="primary" size="sm" icon="download" :href="$fetchedAt($sheet)">{{ translate('download') }}</x-k.button>@endif
                </li>
            @endforeach
        </ul>
        <p class="text-muted mt-3 mb-2">{{ strtr(translate('a_file_is_kept_for_:days_days'), [':days' => LongSheets::DAYS_KEPT]) }}</p>
    </section>
@endif
