{{-- An account the administrator wanted to close while something is open with the customer. $asked: id, name, matters --}}
@use('App\Services\Platform\Policy')
@use('App\Services\Privacy\ClosedAccounts')
@use('App\Services\Privacy\OpenMattersOfACustomer')
<div class="k-notices">
    <details class="k-notice" role="alert" open>
        <summary><x-k.icon name="alert" :size="18" /><strong>{{ translate('this_account_was_not_closed_yet') }}: <bdi>{{ $asked['name'] }}</bdi></strong><span>{{ translate('show_details') }}</span></summary>
        @foreach (OpenMattersOfACustomer::inWords($asked['matters']) as $matter)<p><b>{{ $matter }}</b></p>@endforeach
        <p>{{ translate('you_may_close_it_all_the_same_the_conversations_stay_until_this_is_settled') }} {{ translate('days_the_conversations_of_a_closed_account_wait_at_most') }}: <span class="k-num">{{ app(Policy::class)->int(ClosedAccounts::DAYS_KEPT) }}</span></p>
        <p><button class="k-btn k-btn--secondary k-btn--sm" form="k-close-all-the-same">{{ translate('close_the_account_all_the_same') }}</button></p>
    </details>
</div>
<form action="{{ route('admin.customer.delete', [$asked['id']]) }}" method="post" id="k-close-all-the-same" hidden>
    @csrf @method('delete')
    <input type="hidden" name="all_the_same" value="1">
</form>
