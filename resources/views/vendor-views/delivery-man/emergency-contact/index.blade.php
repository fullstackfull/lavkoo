@extends('layouts.vendor.app')

@section('title',translate('emergency_Contact'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    @php
        $asks = session('direction') === 'rtl' ? '؟' : '?';
        $shown = $contacts->getCollection()->where('status', 1);
    @endphp
    <x-k.area name="team" script />
    <x-k.area name="shop-riders" />

    <div class="content container-fluid">
        <x-k.page-header :title="translate('emergency_contact')" :subtitle="translate('whom_a_rider_calls_when_something_goes_wrong_on_the_road')" />

        <div class="k-help-line">
            <figure class="k-handset" aria-hidden="true">
                <div class="k-handset__glass">
                    <b>{{ translate('emergency_contact') }}</b>
                    <ul>
                        @forelse ($shown->take(5) as $contact)
                            <li><i><x-k.icon name="phone" :size="17" /></i><span dir="auto">{{ $contact['name'] }}<small dir="ltr">{{ $contact['phone'] }}</small></span></li>
                        @empty
                            <li class="is-none">{{ translate('a_rider_in_trouble_finds_no_number_in_their_app') }}</li>
                        @endforelse
                    </ul>
                </div>
                <figcaption>{{ translate('this_is_what_your_riders_see') }}</figcaption>
            </figure>

            <div class="k-help-line__desk">
                @if (count($contacts) > 0)
                    <ul class="k-help-line__list">
                        @foreach($contacts as $contact)
                            <li @class(['is-off' => $contact->status != 1])>
                                <span class="k-help-line__who"><b dir="auto">{{ $contact['name'] }}</b><a dir="ltr" href="tel:{{ $contact['phone'] }}">{{ $contact['phone'] }}</a></span>
                                <form action="{{route('vendor.delivery-man.emergency-contact.index')}}" method="post" id="contact_status{{$contact['id']}}-form" class="contact_status_form">
                                    @csrf @method('patch')
                                    <input hidden name="id" value="{{$contact['id']}}">
                                    <label class="switcher">
                                        <input type="checkbox" class="switcher_input toggle-switch-message" id="contact_status{{$contact['id']}}" name="status" value="1" {{ $contact->status == 1 ? 'checked':'' }} aria-label="{{ translate('riders_see_this_number') }}: {{ $contact['name'] }}"
                                               data-modal-id="toggle-status-modal"
                                               data-toggle-id="contact_status{{$contact['id']}}"
                                               data-on-title="{{ translate('show_this_number_to_the_riders') . $asks }}"
                                               data-off-title="{{ translate('hide_this_number_from_the_riders') . $asks }}"
                                               data-on-message="<p>{{ translate('they_find_it_in_their_app_at_once') }}</p>"
                                               data-off-message="<p>{{ translate('they_no_longer_find_it_in_their_app_and_it_stays_in_this_book') }}</p>">
                                        <span class="switcher_control"></span>
                                    </label>
                                </form>
                                <button type="button" class="k-round k-round--small emergency-contact-update-view" title="{{translate('edit')}}" aria-label="{{ translate('edit') }}: {{ $contact['name'] }}"
                                        data-action="{{ route('vendor.delivery-man.emergency-contact.update',['id'=>$contact->id]) }}"><x-k.icon name="edit" :size="16" /></button>
                                <button type="button" class="k-round k-round--small delete delete-data" data-id="delete-contact-{{$contact->id}}" title="{{ translate('delete')}}" aria-label="{{ translate('delete') }}: {{ $contact['name'] }}"><x-k.icon name="trash" :size="16" /></button>
                                <form action="{{route('vendor.delivery-man.emergency-contact.index')}}" method="post" id="delete-contact-{{$contact->id}}">
                                    @csrf @method('delete')
                                    <input type="hidden" name="id" value="{{ $contact->id }}">
                                </form>
                            </li>
                        @endforeach
                    </ul>
                    @if ($contacts->hasPages())<div class="k-pager"><span></span><div>{!! $contacts->appends(request()->except('page'))->links() !!}</div></div>@endif
                @endif

                <section class="k-help-line__new">
                    <h2>{{ translate('write_a_number_down') }}</h2>
                    <form action="{{route('vendor.delivery-man.emergency-contact.index')}}" method="post" data-k-first-what-is-wrong>
                        @csrf
                        <x-k.field :label="translate('contact_name')" for="contact-name" required>
                            <input type="text" name="name" id="contact-name" class="form-control" dir="auto" value="{{ old('name') }}" placeholder="{{ translate('for_example_the_night_desk') }}" required>
                        </x-k.field>
                        <x-k.field :label="translate('phone')" for="contact-phone" required>
                            <input type="tel" name="phone" id="contact-phone" class="form-control" value="{{ old('phone') }}" required>
                        </x-k.field>
                        <div class="k-help-line__send">
                            <button type="submit" class="k-btn k-btn--primary">{{ translate('add_this_number') }}</button>
                            <button type="reset" id="reset" class="k-btn k-btn--ghost">{{translate('reset')}}</button>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </div>
    <div class="modal fade emergency-contact-update-modal" tabindex="-1" role="dialog" aria-labelledby="k-contact-title" aria-hidden="true"></div>
@endsection

@push('script_2')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor/emergency-contact.js') }}"></script>
@endpush
