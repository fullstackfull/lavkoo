@extends('layouts.admin.app')

@section('title',translate('emergency_Contact'))

@section('content')
    @php $asks = session('direction') === 'rtl' ? '؟' : '?'; @endphp
    <x-k.area name="team" />

    <div class="content container-fluid">
        <x-k.page-header :title="translate('who_does_a_rider_call_for_help')" :subtitle="translate('every_rider_of_the_platform_finds_these_numbers_in_their_app')" />

        <div class="k-numbers">
            <section class="k-numbers__leaf" aria-label="{{ translate('emergency_contact') }}">
                @if ($contacts->total() > 0)
                    <ul>
                        @foreach($contacts as $contact)
                            @php $number = str_starts_with($contact['phone'], '+') ? $contact['phone'] : \App\Models\DeliveryMan::countryCodeWithItsPlus($contact['country_code']) . $contact['phone']; @endphp
                            <li @class(['is-off' => $contact['status'] != 1])>
                                <span class="k-numbers__who">
                                    <b dir="auto">{{ $contact['name'] }}</b>
                                    <a dir="ltr" href="tel:{{ $number }}"><x-k.icon name="phone" :size="16" />{{ $number }}</a>
                                </span>
                                <form action="{{ route('admin.delivery-man.emergency-contact.ajax-status-change') }}" method="post" id="emergency-contact-status{{$contact->id}}-form" class="no-reload-form">
                                    @csrf
                                    <input name="id" value="{{$contact['id']}}" hidden>
                                    <label class="switcher" for="emergency-contact-status{{$contact->id}}">
                                        <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="emergency-contact-status{{$contact->id}}"
                                               {{ $contact['status'] == 1 ? 'checked' : '' }} aria-label="{{ translate('riders_see_this_number') }}: {{ $contact['name'] }}"
                                               data-modal-type="input-change-form"
                                               data-modal-form="#emergency-contact-status{{$contact->id}}-form"
                                               data-on-image="{{ dynamicAsset(path: 'public/assets/backend/media/toggle-modal-icons/turn-on.svg') }}"
                                               data-off-image="{{ dynamicAsset(path: 'public/assets/backend/media/toggle-modal-icons/turn-off.svg') }}"
                                               data-on-title="{{ translate('show_this_number_to_the_riders') . $asks }}"
                                               data-off-title="{{ translate('hide_this_number_from_the_riders') . $asks }}"
                                               data-on-message="<p>{{ translate('they_find_it_in_their_app_at_once') }}</p>"
                                               data-off-message="<p>{{ translate('they_no_longer_find_it_in_their_app_and_it_stays_in_this_book') }}</p>"
                                               data-on-button-text="{{ translate('show') }}"
                                               data-off-button-text="{{ translate('hide') }}">
                                        <span class="switcher_control"></span>
                                    </label>
                                </form>
                                <span class="k-numbers__do">
                                    <button type="button" class="k-round k-round--small emergency-contact-update-view" title="{{translate('edit')}}" aria-label="{{ translate('edit') }}: {{ $contact['name'] }}"
                                            data-action="{{route('admin.delivery-man.emergency-contact.update',['id'=>$contact->id])}}"><x-k.icon name="edit" :size="16" /></button>
                                    <button type="button" class="k-round k-round--small delete delete-data" data-id="delete-contact-{{$contact->id}}" title="{{ translate('delete')}}" aria-label="{{ translate('delete') }}: {{ $contact['name'] }}"><x-k.icon name="trash" :size="16" /></button>
                                </span>
                                <form action="{{route('admin.delivery-man.emergency-contact.destroy')}}" method="post" id="delete-contact-{{$contact->id}}">
                                    @csrf @method('delete')
                                    <input type="hidden" name="id" value="{{ $contact->id }}">
                                </form>
                            </li>
                        @endforeach
                    </ul>
                    @if ($contacts->hasPages())<div class="k-numbers__turn">{!! $contacts->appends(request()->except('page'))->links() !!}</div>@endif
                @else
                    <div class="k-numbers__empty">
                        <x-k.icon name="phone" :size="30" />
                        <b>{{ translate('the_book_is_empty') }}</b>
                        <p>{{ translate('a_rider_in_trouble_finds_no_number_in_their_app') }}</p>
                    </div>
                @endif
            </section>
            <i class="k-numbers__spine" aria-hidden="true"></i>
            <section class="k-numbers__leaf is-new" aria-labelledby="k-numbers-new">
                <h2 id="k-numbers-new">{{ translate('write_a_number_down') }}</h2>
                <form action="{{route('admin.delivery-man.emergency-contact.add')}}" method="post" class="form-advance-validation non-ajax-form-validate" novalidate="novalidate">
                    @csrf
                    <x-k.field :label="translate('contact_name')" for="contact-name" required>
                        <input type="text" name="name" id="contact-name" class="k-input" dir="auto" value="{{ old('name') }}" placeholder="{{ translate('for_example_the_night_desk') }}" data-required-msg="{{translate('contact_name_field_is_required')}}" required>
                    </x-k.field>
                    <x-k.field :label="translate('phone')" for="contact-phone" required>
                        <input value="{{old('phone')}}" type="tel" name="phone" id="contact-phone" class="k-input" data-required-msg="{{translate('contact_phone_field_is_required')}}" required>
                    </x-k.field>
                    <div class="k-numbers__send">
                        <button type="submit" class="k-btn k-btn--primary">{{ translate('add_to_the_book') }}</button>
                        <button type="reset" id="reset" class="k-btn k-btn--ghost">{{translate('reset')}}</button>
                    </div>
                </form>
            </section>
        </div>
    </div>
    <div class="modal fade emergency-contact-update-modal" tabindex="-1" aria-labelledby="k-contact-title" aria-hidden="true"></div>
@endsection

@push('script')
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/admin/emergency-contact.js')}}"></script>
@endpush
