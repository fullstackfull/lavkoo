{{-- Whether it is shown, and what the customer reads. An empty line leaves the answer to the line above it. --}}
@php($rows = ($mayWriteAll ? ['*' => null] : []) + $markets)
<form action="{{ route('admin.payments.gateways.save', ['gateway' => $gateway->key, 'section' => 'running']) }}" method="post" class="k-pane k-sheet" data-k-save-bar>
    @csrf
    <x-k.part :title="translate('gateway_section_running')" :lead="translate('a_market_that_says_nothing_follows_every_market')">
        <div class="k-pay-rows">
            @foreach ($rows as $key => $market)
                @php($says = $draft->content->offerOf(gateway: $gateway->key, market: $key === '*' ? null : $key))
                <fieldset class="k-pay-row">
                    <legend>@if ($market)<x-k.flag :market="$key" :size="24" />@endif<span>{{ $market?->name ?? translate('every_market') }}</span></legend>
                    <x-k.field :label="translate('shown')" for="running-on-{{ $loop->index }}">
                        <select class="form-select" id="running-on-{{ $loop->index }}" name="rows[{{ $key }}][on]">
                            <option value="">{{ translate($market ? 'as_in_every_market' : 'where_an_account_serves') }}</option>
                            <option value="0" @selected(($says['on'] ?? null) === false)>{{ translate('hidden') }}</option>
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('name_in_arabic')" for="running-ar-{{ $loop->index }}">
                        <input class="form-control" id="running-ar-{{ $loop->index }}" name="rows[{{ $key }}][name_ar]" dir="rtl" maxlength="60" value="{{ $says['name_ar'] ?? '' }}">
                    </x-k.field>
                    <x-k.field :label="translate('name_in_english')" for="running-en-{{ $loop->index }}">
                        <input class="form-control" id="running-en-{{ $loop->index }}" name="rows[{{ $key }}][name_en]" dir="ltr" maxlength="60" value="{{ $says['name_en'] ?? '' }}">
                    </x-k.field>
                    <x-k.field :label="translate('mode')" for="running-mode-{{ $loop->index }}">
                        <select class="form-select" id="running-mode-{{ $loop->index }}" name="rows[{{ $key }}][environment]">
                            <option value="">{{ translate($market ? 'as_in_every_market' : 'nobody_said') }}</option>
                            <option value="test" @selected(($says['environment'] ?? null) === 'test')>{{ translate('test') }}</option>
                            <option value="live" @selected(($says['environment'] ?? null) === 'live')>{{ translate('live') }}</option>
                        </select>
                    </x-k.field>
                </fieldset>
            @endforeach
        </div>
    </x-k.part>
    @include('admin-views.payments.gateways._keep')
</form>
@if ($moved !== [])
    <section class="k-pane k-pay-pad">
        <h2 class="k-title">{{ translate('old_settings_and_new_ones') }}</h2>
        <p class="k-pay-quiet">{{ translate('what_you_write_here_counts_for_it_only_after_it_is_moved') }}</p>
        <ul class="k-pay-moves">
            @foreach ($moved as $key => $isMoved)
                <li><x-k.flag :market="$key" :size="34" /><span>{{ $markets[$key]->name }}</span><x-k.badge :tone="$isMoved ? 'success' : 'warning'">{{ translate($isMoved ? 'new_settings' : 'gateway_state_old_settings') }}</x-k.badge><x-k.button size="sm" variant="ghost" :href="route('admin.payments.gateways.move', ['gateway' => $gateway->key, 'market' => $key])">{{ translate($isMoved ? 'open' : 'look_at_moving_it') }}</x-k.button></li>
            @endforeach
        </ul>
    </section>
@endif
