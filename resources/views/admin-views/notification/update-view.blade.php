@extends('layouts.admin.app')

@section('title', translate('update_Notification'))

@section('content')
    @php
        use App\Services\SellerCenter\Moment;

        $picture = empty($notification['image']) ? null : getStorageImages(path: $notification->image_full_url, type: 'backend-basic');
    @endphp
    <x-k.area name="supply" script />
    <x-k.area name="messages" script />
    <div class="content container-fluid k-messages">
        <x-k.page-header :title="translate('push_notification_update')" :back="route('admin.notification.index')" :backLabel="translate('what_was_sent')" />
        <x-k.word tone="info">{{ translate('the_phones_that_rang_keep_the_old_words_and_the_list_of_the_app_shows_the_new_ones') }}</x-k.word>
        <x-k.bench>
            <form action="{{route('admin.notification.update',[$notification['id']])}}" data-k-needs method="post" enctype="multipart/form-data"
                  class="k-pane k-sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate">
                @csrf
                @include('admin-views.notification.partials._fields')
                <x-k.save>
                    <button type="reset" class="btn btn-secondary px-4">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn-primary px-4">{{ translate('save_Changes') }}</button>
                </x-k.save>
            </form>
            <x-slot:side>
                @component('admin-views.notification.partials._phone', ['title' => $notification['title'], 'text' => $notification['description'], 'picture' => $picture])
                    <p class="k-lockscreen__to">@if ($sentTo !== '')<span>{{ translate('it_went_to') }}</span><b>{{ $sentTo }}</b>@endif<span class="k-lockscreen__when">{{ Moment::stamp($notification['created_at'], withYear: true) }}</span></p>
                @endcomponent
            </x-slot:side>
        </x-k.bench>
    </div>
@endsection
