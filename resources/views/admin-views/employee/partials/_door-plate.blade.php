{{-- The plate that will hang at somebody's door while it is written: name, role and the doors that role opens. Expects `employee`, null for somebody new. --}}
@php($face = $employee && $employee['image'] ? getStorageImages(path: $employee->image_full_url, type: 'backend-profile') : null)
<div class="k-doorplate" data-k-doorplate>
    <span class="k-lanyard__face" aria-hidden="true"><x-k.icon name="user" :size="38" /><img data-k-mirror-picture="image" @if ($face) src="{{ $face }}" @else hidden @endif alt=""></span>
    <b dir="auto" data-k-mirror="name"></b>
    <span class="k-doorplate__role" dir="auto" data-k-its-role></span>
    @include('admin-views.custom-role.partials._corridor', ['open' => []])
    <p class="k-doorplate__names" data-k-names="{{ session('direction') === 'rtl' ? '، ' : ', ' }}" data-k-nothing="{{ translate('choose_a_role_and_its_doors_light_up') }}"></p>
    <small data-k-off hidden>{{ translate('this_role_is_switched_off_so_nothing_opens') }}</small>
</div>
