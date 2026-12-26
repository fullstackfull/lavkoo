<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ session()->get('direction') ?? 'ltr' }}">

<head>
    <meta charset="utf-8">
    <title>{{ translate('maintenance_Mode_On') }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ $web_config['fav_icon']['path'] ?? ''}}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ $web_config['fav_icon']['path'] ?? '' }}">
    <link rel="stylesheet" media="screen" href="{{theme_asset(path: 'public/assets/front-end/css/theme.css')}}">
    @include('errors.partials.look')
</head>

<body>

<div class="container full-height">
    <div class="min-vh-100 row justify-content-between align-items-center maintenance-mode-container">
        <div class="col-12">
            <div class="text-center text-primary">
                <img class="object-fit-contain height-300px" src="{{ theme_asset(path: 'public/assets/front-end/img/maintenance-mode-icon.png') }}" alt="{{ translate('maintenance') }}">
            </div>
            <div class="text-center mt-2 mt-lg-3">
                @if($maintenanceMessages['maintenance_message'])
                    <h2 class="title">{{ $maintenanceMessages['maintenance_message'] }}</h2>
                @else
                    <h2 class="title">{{ translate('we_are_working_on_something_special') }} !</h2>
                @endif

                @if(!empty($until))
                    <p class="info">{{ translate('the_stop_is_expected_to_end') }}: <span dir="ltr">{{ $until }} UTC</span></p>
                @endif

                @if($maintenanceMessages['message_body'])
                    <p class="info">{{ $maintenanceMessages['message_body'] }}</p>
                @else
                    <p class="info">
                        {{ translate('we_apologize_for_any_inconvenience.') }}
                        {{ translate('for_immediate_assistance_please_contact_with_our_support_team') }}
                    </p>
                @endif
            </div>
            {{-- Only where one storefront of several is stopped. Choosing is a form, as in the top bar: it changes what the site serves. --}}
            @if(!empty($openStorefronts))
                <div class="text-center mt-4">
                    <p class="info">{{ translate('our_other_stores') }}</p>
                    @foreach($openStorefronts as $storefront)
                        <form action="{{ route('storefront.choose') }}" method="post" class="d-inline-block m-1">
                            @csrf
                            <input type="hidden" name="storefront" value="{{ $storefront['country'] }}">
                            <button type="submit" class="btn btn-outline-primary">{{ $storefront['name'] }}</button>
                        </form>
                    @endforeach
                </div>
            @endif
            <div class="text-center my-5">

                @if($maintenanceMessages['business_number'] == 1 && $maintenanceMessages['business_email'] == 1)
                    <p class="info">{{ translate('Any_query') }}<br>{{ translate('Feel_free_to_call_or_mail_Us.') }}</p>
                @elseif($maintenanceMessages['business_number'] == 1)
                    <p class="info">{{ translate('Any_query') }}<br>{{ translate('Feel_free_to_call_Us.') }}</p>
                @elseif($maintenanceMessages['business_email'] == 1)
                    <p class="info">{{ translate('Any_query') }}<br>{{ translate('Feel_free_to_mail_Us.') }}</p>
                @endif

                @if($maintenanceMessages['business_number'] == 1)
                    @php($supportTelephone = app(\App\Services\Storefront\MarketSupportTelephone::class)->shown())
                    <div>
                        <a href="tel:{{ $supportTelephone }}"><bdi dir="ltr">{{ $supportTelephone }}</bdi></a>
                    </div>
                @endif

                @if($maintenanceMessages['business_email'] == 1)
                    <div>
                        <a href="mailto:{{ getWebConfig(name: 'company_email')}}">{{ getWebConfig(name: 'company_email') }}</a>
                    </div>
                @endif
            </div>
        </div>
    </div>

</div>

<script src="{{ theme_asset(path: 'public/assets/front-end/vendor/jquery/dist/jquery-2.2.4.min.js') }}"></script>
<script src="{{ theme_asset(path: 'public/assets/front-end/js/theme.js')}}"></script>
</body>

</html>
