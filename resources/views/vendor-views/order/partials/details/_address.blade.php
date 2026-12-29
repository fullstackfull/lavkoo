{{-- The label of the parcel, or the address of its bill. Expects $order, $copy (the address the order keeps), $heading and $window (the window that changes it, or null where it is only read). --}}
@php
    use App\Services\Address\AddressCountry;
    use App\Services\Address\AddressSnapshotLines;
@endphp
<div class="k-order__to">
    <h4>{{ $heading }}</h4>
    @if($window && $order['order_status'] != 'delivered')
        @if ($mayWork)<button type="button" class="k-round k-round--small" data-toggle="modal" data-target="#{{ $window }}" aria-label="{{ translate('change_the_address') }}" data-k-tip="{{ translate('change_the_address') }}"><x-k.icon name="edit" :size="17" /></button>@endif
    @endif
    <table>
        <tbody>
        <tr class="is-name">
            <td>{{translate('name')}}</td> <td>:</td>
            <td><b dir="auto">{{$copy->contact_person_name ?? null}}</b> {{ $order->is_guest ? '('. translate('guest_customer') .')':''}}</td>
        </tr>
        <tr class="is-phone">
            <td>{{translate('contact')}}</td> <td>:</td>
            <td><a class="k-num" dir="ltr" href="tel:{{$copy->phone ?? null}}">{{$copy->phone ?? null}}</a></td>
        </tr>
        @if ($order->is_guest && ($copy->email ?? null))
            <tr class="is-whole">
                <td>{{translate('email')}}</td> <td>:</td>
                <td><a dir="ltr" href="mailto:{{$copy->email}}">{{$copy->email}}</a></td>
            </tr>
        @endif
        <tr>
            <td>{{translate('country')}}</td> <td>:</td>
            <td>{{ AddressCountry::readable(country: $copy->country ?? null) ?: translate('empty') }}</td>
        </tr>
        @foreach(AddressSnapshotLines::location($copy) as $line)
            <tr>
                <td>{{translate($line['label'])}}</td> <td>:</td>
                <td><bdi>{{$line['value']}}</bdi></td>
            </tr>
        @endforeach
        <tr class="is-whole">
            <td>{{ translate('Address') }}</td> <td>:</td>
            <td><bdi>{{$copy->address ?? translate('empty')}}</bdi></td>
        </tr>
        </tbody>
    </table>
</div>
