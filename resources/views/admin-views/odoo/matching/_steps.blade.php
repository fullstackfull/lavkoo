<x-k.story>
    @foreach ($steps as $step)
        <x-k.moment :name="\App\Services\Odoo\Matching\MatchingWords::of(group: 'step', code: $step->what)" :when="sideBySide([dateForItsReaders($step->created_at, 'j M Y, g:i A'), $step->by_admin === null ? translate('odoo_matching_by_itself') : ($step->person?->name ?? '#' . $step->by_admin)])" :state="$loop->first ? 'now' : null">
            @if (isset($step->after['event']))<bdi>{{ $step->after['event'] }}</bdi>@endif
            @if (isset($step->after['difference']))<span>{{ translate('odoo_matching_column_difference') }}: @include('admin-views.odoo.matching._amount', ['amount' => $step->after['difference'], 'currency' => $step->after['currency'] ?? ''])</span>@endif
            @if ($step->note)<p dir="auto">{{ $step->note }}</p>@endif
        </x-k.moment>
    @endforeach
</x-k.story>
