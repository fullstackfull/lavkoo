{{-- "Documents and matching" on the page of a record. $type and $record say which. Nothing is drawn while the centre is off for its company, or for whoever may not see it. --}}
@php($papers = app(\App\Services\Odoo\Matching\RecordPapers::class)->of($type, $record))
@if ($papers !== null)
    <x-k.area name="matching" />
    <x-k.pane :title="translate('documents_and_matching')" class="k-match-onpage" id="documents-and-matching">
        @if ($papers->isEmpty())
            <p class="k-note">{{ translate('odoo_matching_nothing_speaks_of_this_record') }}. {{ translate('odoo_matching_it_may_not_have_been_compared_yet') }}</p>
        @else
            @include('admin-views.odoo.matching._rows', ['items' => $papers, 'today' => now()])
        @endif
    </x-k.pane>
@endif
