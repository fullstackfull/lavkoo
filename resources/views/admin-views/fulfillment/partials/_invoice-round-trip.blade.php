{{-- Torod Point: the confirmation that the invoice number we send comes back in the order list. Expects $invoiceRoundTrip (confirmation, path, minEvidence, maxEvidence), $canOverrideGoLive. --}}
@php($confirmation = $invoiceRoundTrip['confirmation'])
<details class="k-pane k-dock__proof" @if (old('evidence') || $errors->hasAny(['evidence', 'confirm'])) open @endif>
    <summary>
        <x-k.icon :name="$confirmation ? 'check-circle' : 'repeat'" :size="20" />
        <span><b>{{ translate('invoice_round_trip') }}</b><small>{{ $confirmation ? translate('invoice_round_trip_confirmed') : translate('invoice_round_trip_unconfirmed_notice') }}</small></span>
        <x-k.icon name="chevron-down" :size="18" />
    </summary>
    <p>{{ translate('invoice_round_trip_help') }}</p>
    @if ($confirmation)
        <div class="k-dock__promise">
            <b>{{ $confirmation['confirmed_at'] }} · {{ $confirmation['confirmed_by_name'] }} · <code>{{ $confirmation['invoice_path'] }}</code></b>
            <p>{{ $confirmation['evidence'] }}</p>
        </div>
        @if ($canOverrideGoLive)
            <form method="POST" action="{{ $page->url('admin.fulfillment-providers.torod.invoice-round-trip.withdraw') }}">
                @csrf
                <button class="k-btn k-btn--quiet" type="submit" data-k-sure="{{ translate('invoice_round_trip_withdraw_confirm') }}">{{ translate('withdraw_confirmation') }}</button>
            </form>
        @endif
    @else
        @if (!$invoiceRoundTrip['path'])
            <p><b>{{ translate('invoice_round_trip_needs_invoice_path') }}</b></p>
        @elseif (!$canOverrideGoLive)
            <p><b>{{ translate('invoice_round_trip_master_admin_only') }}</b></p>
        @else
            <form method="POST" action="{{ $page->url('admin.fulfillment-providers.torod.invoice-round-trip.confirm') }}">
                @csrf
                <input type="hidden" name="invoice_path" value="{{ $invoiceRoundTrip['path'] }}">
                <x-k.field :label="translate('invoice_round_trip_evidence')" for="invoice_round_trip_evidence" :hint="translate('invoice_round_trip_evidence_help')" required>
                    <textarea class="form-control" id="invoice_round_trip_evidence" name="evidence" rows="2" required
                              minlength="{{ $invoiceRoundTrip['minEvidence'] }}" maxlength="{{ $invoiceRoundTrip['maxEvidence'] }}">{{ old('evidence') }}</textarea>
                </x-k.field>
                <label class="k-dock__forget" for="invoice_round_trip_confirm"><input class="form-check-input" type="checkbox" id="invoice_round_trip_confirm" name="confirm" value="1" required><span><b>{{ translate('invoice_round_trip_statement') }}</b> <code>{{ $invoiceRoundTrip['path'] }}</code></span></label>
                <button class="k-btn k-btn--primary" type="submit">{{ translate('confirm_invoice_round_trip') }}</button>
            </form>
        @endif
    @endif
</details>
