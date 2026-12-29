<section class="k-invite__reasons" aria-labelledby="the-reasons">
    <header class="k-invite__head">
        <div>
            <h2 id="the-reasons">{{ translate('your_reasons') }}</h2>
            <p>{{ translate('sellers_read_them_in_this_order') }}</p>
        </div>
        <div class="k-invite__do">
            <form action="{{ route('admin.pages-and-media.vendor-registration-settings.with-us') }}" method="get" class="k-search" role="search">
                <x-k.icon name="search" :size="16" />
                <input type="search" name="searchValue" class="k-input" placeholder="{{ translate('Search_by_title') }}" aria-label="{{ translate('Search_by_title') }}" value="{{ requestString('searchValue') }}">
                <button type="submit" class="visually-hidden">{{ translate('search') }}</button>
            </form>
            <x-k.button variant="primary" icon="plus" data-k-make>{{ translate('a_new_reason') }}</x-k.button>
        </div>
    </header>
    <x-k.maker>
        <form action="{{route('admin.pages-and-media.vendor-registration-reason.add')}}" method="post" class="k-pane k-sheet form-advance-validation  form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
            @csrf
            <input hidden name="type" value="vendor_registration">
            <x-k.part :title="translate('a_new_reason')" :lead="translate('say_what_a_seller_gains_and_not_what_the_shop_is_proud_of')">
                @include('admin-views.business-settings.vendor-registration-setting.partial._reason-words', ['reason' => null])
                <x-k.line :label="translate('sellers_see_it_at_once')" for="reason-status" kind="switch">
                    <label class="switcher" for="reason-status"><input type="checkbox" class="switcher_input" id="reason-status" name="status" value="1" checked><span class="switcher_control"></span></label>
                </x-k.line>
            </x-k.part>
            <x-k.save making>
                <button type="reset" class="btn btn-secondary">{{ translate('Reset') }}</button>
                <button type="submit" class="btn btn-primary">{{ translate('save') }}</button>
            </x-k.save>
        </form>
    </x-k.maker>

    @if(count($vendorRegistrationReasons) == 0)
        <div class="k-pane">
            @if(requestString('searchValue') !== '')
                <x-k.empty scene="search_none" :title="translate('no_reason_holds_these_words')">
                    <x-slot:action><x-k.button :href="route('admin.pages-and-media.vendor-registration-settings.with-us')">{{ translate('show_all_reasons') }}</x-k.button></x-slot:action>
                </x-k.empty>
            @else
                <x-k.empty scene="shelf" :title="translate('no_reason_is_written_yet')" :text="translate('three_or_four_are_enough_what_it_costs_how_fast_money_arrives_how_many_customers_there_are')">
                    <x-slot:action><x-k.button variant="primary" data-k-make>{{ translate('a_new_reason') }}</x-k.button></x-slot:action>
                </x-k.empty>
            @endif
        </div>
    @else
        <ol class="k-reasons">
            @foreach($vendorRegistrationReasons as $key=> $vendorRegistrationReason)
                @include("admin-views.business-settings.vendor-registration-setting.partial._edit-reason-offcanvas", ['vendorRegistrationReason' => $vendorRegistrationReason])
            @endforeach
        </ol>
        <div class="k-pager">{{ $vendorRegistrationReasons->links() }}</div>
    @endif
</section>
@stack('dialogs-of-the-reasons')
