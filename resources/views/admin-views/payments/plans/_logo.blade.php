{{-- The logo as the provider gives it to its merchants. Until one is there its name stands as text. --}}
<section class="k-pane k-pay-pad">
    <h2 class="k-title">{{ translate('pay_plan_the_logo_of_the_company') }}</h2>
    <p class="k-pay-quiet">{{ translate('pay_plan_only_the_file_the_company_gives_its_merchants_until_then_its_name_stands_as_text') }}</p>
    @if ($mark)<p class="k-pay-quiet">{{ translate('pay_plan_where_the_file_is_from') }}: <bdi>{{ $mark->source }}</bdi>@if ($mark->terms){{ session('direction') === 'rtl' ? '،' : ',' }} {{ translate('pay_plan_terms') }}: <bdi>{{ $mark->terms }}</bdi>@endif</p>@endif
    @if ($mayChangeTheLogo)
        <form action="{{ route('admin.payments.gateways.plans.mark', ['gateway' => $gateway->key]) }}" method="post" enctype="multipart/form-data">
            @csrf
            <div class="k-plan-logos">
                @foreach (['light' => translate('pay_plan_on_a_light_ground'), 'dark' => translate('pay_plan_on_a_dark_ground')] as $ground => $word)
                    <x-k.field :label="$word" for="logo-{{ $ground }}"><x-k.drop shape="5/2" fit="contain" :for="'logo-' . $ground" :src="$mark?->{$ground} ? ($logo[$ground] ?? null) : null" class="is-{{ $ground }}"><input type="file" data-picture="payment_logo" class="upload-file__input single_file_input" id="logo-{{ $ground }}" name="{{ $ground }}" accept=".webp,.png,.jpg,.jpeg,.gif" data-max-size="{{ getFileUploadMaxSize() }}"></x-k.drop></x-k.field>
                @endforeach
            </div>
            <x-media-guide for="payment_logo" />
            <div class="k-pay-fields">
                <x-k.field :label="translate('pay_plan_where_the_file_is_from')" for="logo-source" required><input class="form-control" id="logo-source" name="source" maxlength="500" value="{{ old('source', $mark?->source) }}" required></x-k.field>
                <x-k.field :label="translate('pay_plan_what_the_company_allows_with_it')" for="logo-terms"><input class="form-control" id="logo-terms" name="terms" maxlength="500" value="{{ old('terms', $mark?->terms) }}"></x-k.field>
            </div>
            <x-k.button type="submit">{{ translate('pay_plan_keep_the_logo') }}</x-k.button>
        </form>
    @endif
</section>
