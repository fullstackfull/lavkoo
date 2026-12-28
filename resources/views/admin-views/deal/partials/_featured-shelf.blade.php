{{-- The shelf a featured deal is made on: what is typed under it stands on it at once. Pass $deal, null for a new one. --}}
<section class="k-stage k-shelf-made" aria-label="{{ translate('what_customers_see') }}">
    <h2 dir="auto" data-k-mirror="title" data-k-empty="{{ translate('the_name_of_the_deal') }}"></h2>
    @include('admin-views.deal.partials._what-stands-on-the-shelf')
    <div class="k-shelved__days">
        <time data-k-mirror="start_date" data-k-mirror-as="day"></time>
        <span class="k-hung" data-k-days-hung style="--k-long:1;--k-past:0" hidden></span>
        <time data-k-mirror="end_date" data-k-mirror-as="day"></time>
    </div>
</section>
