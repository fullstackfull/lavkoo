<ol class="k-match-list">
    @foreach ($items as $item)
        @php($age = $item->case === null ? null : (int) max(0, $item->case->opened_on->diffInDays($today)))
        <li class="k-match-row is-weight-{{ $item->case?->weight ?? 0 }}">
            <a class="k-match-row__what" href="{{ route('admin.accounting.odoo.matching.event', $item->id) }}">
                <small>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'kind', code: $item->kind) }}</small>
                <b><bdi>{{ $item->name() }}</bdi></b>
                <span>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'reason', code: $item->reason) }}</span>
            </a>
            <div class="k-match-row__stands">
                @include('admin-views.odoo.matching._state', ['state' => $item->state])
                <small>{{ dateForItsReaders($item->happened_on, 'j M Y') }}</small>
                @if ($age !== null && in_array($item->case->state->value, ['open', 'waiting', 'handed_over'], true))<small>{{ translate('odoo_matching_open_for') }} {{ countOf(of: 'day', count: $age) }}</small>@endif
                @if ($item->case?->person)<small><x-k.icon name="user" :size="13" /> <bdi>{{ $item->case->person->name }}</bdi></small>@endif
            </div>
            <dl class="k-match-row__sums">
                <div><dt>{{ translate('odoo_matching_here') }}</dt><dd>@include('admin-views.odoo.matching._amount', ['amount' => $item->amount, 'currency' => $item->currency])</dd></div>
                <div><dt>{{ translate('odoo_matching_there') }}</dt><dd>@include('admin-views.odoo.matching._amount', ['amount' => $item->other_amount, 'currency' => $item->currency])</dd></div>
                <div class="is-difference"><dt>{{ translate('odoo_matching_column_difference') }}</dt><dd>@include('admin-views.odoo.matching._amount', ['amount' => $item->difference, 'currency' => $item->currency])</dd></div>
            </dl>
        </li>
    @endforeach
</ol>
