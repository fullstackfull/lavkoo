{{-- What each kind of document still needs before it can go out. Each word leads to its field. --}}
@php
    $kinds = [
        'invoices' => 'odoo_missing_invoices', 'payments' => 'odoo_missing_payments', 'commissions' => 'odoo_missing_commissions', 'creators' => 'odoo_missing_creators',
        'sellers' => 'odoo_missing_sellers', 'payouts' => 'odoo_missing_payouts', 'entries' => 'odoo_missing_entries',
    ];
    $wordOf = static fn (string $field): string => str_starts_with($field, 'journal.')
        ? translate('odoo_choice_journal_of') . ' ' . ($ways[substr($field, 8)] ?? substr($field, 8))
        : translate('odoo_choice_' . ($field === 'seller_sales' ? 'sellers_all' : $field));
@endphp
<div class="k-sheet">
<x-k.part :title="translate('odoo_missing')" :lead="translate('odoo_missing_help')">
    <x-k.facts lines>
        @foreach ($kinds as $kind => $word)
            <div>
                <dt>{{ translate($word) }}</dt>
                <dd>
                    @forelse ($missing[$kind] as $field)<a href="#{{ str_replace('.', '_', $field) }}">{{ $wordOf($field) }}</a>@if (!$loop->last){{ session('direction') === 'rtl' ? '،' : ',' }} @endif @empty{{ translate('odoo_missing_nothing') }}@endforelse
                </dd>
            </div>
        @endforeach
    </x-k.facts>
</x-k.part>
</div>
