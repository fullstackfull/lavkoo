{{-- Written before the page opens: the first word translated puts the reader's language in force, which is what the next line names. --}}
@php($title = translate('site_under_maintenance'))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ session()->get('direction') ?? 'ltr' }}">

<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ $web_config['fav_icon']['path'] ?? '' }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ $web_config['fav_icon']['path'] ?? '' }}">
    <link rel="stylesheet" media="screen" href="{{dynamicAsset(path: 'public/assets/front-end/css/theme.css')}}">
    @include('errors.partials.look')
</head>

<body>

<div class="container rtl full-height">
    <div class="row vh-100 align-content-center">
        <div class="col-12">
            <div class="text-center">
                <div class="text-primary"><img class="object-fit-contain height-300px" loading="lazy" src="{{dynamicAsset(path: 'public/assets/front-end/img/maintenance-mode-icon.png')}}" alt="{{ translate('Maintenance_Mode') }}"></div>
                <h3 class="mt-3">
                    {{ translate('the_store_is_under_a_short_maintenance_break_and_will_be_back_within_minutes') }}
                </h3>
                <br>
            </div>
        </div>
    </div>
</div>

<script src="{{ dynamicAsset(path: 'public/assets/front-end/vendor/jquery/dist/jquery-2.2.4.min.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/front-end/js/theme.js')}}"></script>
</body>

</html>
