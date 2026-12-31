{{-- A sheet that was brought: what it would do or has done, line by line. Expects $work, $lines and $panel, the first part of the addresses. --}}
@php
    use App\Models\ProductWork;
    use App\Models\ProductWorkLine;
    use App\Services\Catalog\Sheets\ReadingOfASheet;

    $isSeen = $work->state === ProductWork::SEEN;
    $counts = $work->settings['counts'];
    $doable = $work->total - $counts[ReadingOfASheet::IS_REFUSED];
    $say = static fn (mixed $cell): string => $cell === null || $cell === '' ? '–' : (is_float($cell) ? rtrim(rtrim(number_format($cell, 3), '0'), '.') : Str::limit(strip_tags((string) $cell), 90));
@endphp
@inject('words', 'App\Services\Catalog\Works\WordsOfAWork')
<x-k.area name="shelf" script />
<div class="content container-fluid">
    <x-k.page-header :title="$isSeen ? translate('what_this_sheet_does') : translate('sheet_of_products')" :back="route($panel . '.products.bulk-import')" :backLabel="translate('Bulk_Import')"
                     :subtitle="$work->settings['file'] . translate('list_comma') . dateForItsReaders($work->created_at, 'j F Y, g:i A')">
        @if ($work->refused > 0 && !$work->isOpen())
            <x-slot:actions>
                <x-k.button :href="route($panel . '.products.sheet.refused', $work)" variant="secondary" icon="download"><span>{{ translate('take_the_refused_lines') }}</span></x-k.button>
            </x-slot:actions>
        @endif
    </x-k.page-header>

    @if ($work->isOpen())
        <section class="k-pane k-in-bulk__road" data-k-goes-on="{{ route($panel . '.products.sheet.go-on', $work) }}" role="status">
            <p><b>{{ $words->state($work) }}</b> <span class="k-num" data-k-percent>{{ $work->progress() }}%</span></p>
            <i class="k-meter__bar" style="--k-part:{{ $work->progress() }}" aria-hidden="true"></i>
            <p class="k-note">{{ translate('it_goes_on_by_itself_when_you_leave_this_page') }}</p>
        </section>
    @endif

    @if ($work->whyItStopped() !== null)
        <div class="k-word k-word--warning" role="alert"><x-k.icon name="alert" :size="17" /><p><b>{{ translate('it_was_stopped') }}:</b> {{ translate($work->whyItStopped()) }}</p></div>
    @endif

    <x-k.totals :items="[
        ['label' => translate('new_products'), 'value' => number_format($counts[ReadingOfASheet::IS_NEW])],
        ['label' => translate('changed'), 'value' => number_format($counts[ReadingOfASheet::IS_CHANGED])],
        ['label' => translate('as_they_were'), 'value' => number_format($counts[ReadingOfASheet::IS_THE_SAME])],
        ['label' => translate('refused_lines'), 'value' => number_format($work->refused)],
    ]" />

    @if ($isSeen && $doable > 0)
        <form action="{{ route($panel . '.products.sheet.begin', $work) }}" method="post" class="k-word k-sheet-begin">
            @csrf
            <p>{{ translate('nothing_is_changed_yet') }}@if ($work->refused > 0) {{ translate('the_refused_lines_are_left_out') }}@endif</p>
            <x-k.button type="submit" variant="primary">{{ translate('do_it_now') }} <span class="k-num">({{ number_format($doable) }})</span></x-k.button>
        </form>
    @endif

    @if ($words->hasChangesThatWait($work))
        <div class="k-word"><x-k.icon name="clock" :size="17" /><p>{{ translate('your_change_waits_for_the_administration_customers_see_the_product_as_it_was_until_then') }}</p></div>
    @endif

    @if ($lines->isEmpty())
        <div class="k-word"><x-k.icon name="check" :size="17" /><p>{{ translate('the_sheet_says_what_stands_already') }}</p></div>
    @else
        <x-k.data-view class="k-in-bulk__list" :searchable="false" :title="translate('lines_of_the_sheet')" :count="number_format($lines->total())">
            <table class="k-table k-in-bulk">
                <thead><tr><th class="k-table__num">{{ translate('line_of_the_sheet') }}</th><th>{{ translate('product') }}</th><th class="k-cell--grows">{{ $isSeen ? translate('what_changes') : translate('changed') }}</th></tr></thead>
                <tbody>
                @foreach ($lines as $line)
                    @php $isRefused = $line->state === ProductWorkLine::REFUSED; @endphp
                    <tr @class(['is-refused' => $isRefused])>
                        <td class="k-table__num"><span class="k-num">{{ $line->line }}</span></td>
                        <td>
                            <b dir="auto">{{ $line->name }}</b>
                            <span class="k-table__under">
                                @if (isset($line->asked['cells']['code']))<bdi class="k-num" dir="ltr">{{ $line->asked['cells']['code'] }}</bdi>@endif
                                @if ($line->asked['variant'] ?? null)<bdi>{{ $line->asked['variant'] }}</bdi>@endif
                            </span>
                        </td>
                        <td class="k-cell--grows">
                            @if ($isRefused)
                                <span class="k-in-bulk__why">@if ($line->change['column'] ?? null)<code dir="ltr">{{ $line->change['column'] }}</code> @endif{{ translate($line->reason) }}</span>
                            @else
                                @if ($line->asked['is_new'])<x-k.badge tone="success">{{ translate('new') }}</x-k.badge>@endif
                                <dl class="k-sheet-cells">
                                    @foreach ($line->change ?? [] as $column => [$was, $is])
                                        <div><dt dir="ltr">{{ $column }}</dt><dd>@if ($was !== null)<s dir="auto">{{ $say($was) }}</s> @endif<b dir="auto">{{ $say($is) }}</b></dd></div>
                                    @endforeach
                                </dl>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <x-slot:pager><div>{!! $lines->links() !!}</div></x-slot:pager>
        </x-k.data-view>
    @endif
</div>
