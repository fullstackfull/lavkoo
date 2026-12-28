{{-- What the marketplace promises its sellers about when they are paid, and whether one person may both approve and pay. Both are changed rarely, so they wait beside the page. --}}
<div class="offcanvas offcanvas-end k-terms" tabindex="-1" id="payment-terms-drawer" aria-labelledby="payment-terms-name">
    <div class="offcanvas-header">
        <h2 id="payment-terms-name">{{ translate('payment_terms') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <form action="{{ route('admin.marketplace.settlements.toggle-maker-checker') }}" method="post" class="k-terms__duties {{ $makerChecker ? 'is-on' : '' }}">
            @csrf
            <input type="hidden" name="status" value="{{ $makerChecker ? 0 : 1 }}">
            <span class="k-terms__two" aria-hidden="true"><x-k.icon name="user" /><x-k.icon name="user" /></span>
            <h3>{{ translate('separation_of_duties') }}</h3>
            <x-k.badge :tone="$makerChecker ? 'success' : 'neutral'">{{ $makerChecker ? translate('enabled') : translate('Disabled') }}</x-k.badge>
            <p>{{ translate('when_on_the_admin_who_approves_a_settlement_cannot_also_mark_it_paid_off_by_default') }}</p>
            <x-k.step-up id="maker-checker" :asks="$makerChecker" class="k-terms__proof" />
            <button class="k-btn {{ $makerChecker ? 'k-btn--secondary' : 'k-btn--primary' }}">{{ $makerChecker ? translate('turn_off') : translate('turn_on') }}</button>
        </form>
        <form action="{{ route('admin.marketplace.settlements.terms') }}" method="post" class="k-terms__days">
            @csrf
            <p class="k-note">{{ translate('what_the_marketplace_promises_its_sellers_about_when_they_are_paid') }}</p>
            @foreach ($termFields as $key => $field)
                <x-k.field :label="translate($field['label'])" :for="$key" :hint="!empty($field['help']) ? translate($field['help']) : null" :error="$errors->first($key)">
                    @include('admin-views.settings.partials._policy-field', ['key' => $key, 'field' => $field, 'value' => $terms[$key]])
                </x-k.field>
            @endforeach
            <x-k.step-up id="payment-terms" :asks="$termsAskASecondPerson" class="k-terms__proof" />
            <x-k.save><button class="k-btn k-btn--primary">{{ translate('save_Changes') }}</button></x-k.save>
        </form>
    </div>
</div>
