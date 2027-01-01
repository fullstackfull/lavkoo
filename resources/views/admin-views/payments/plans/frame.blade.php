{{-- One screen of the preview: the look of the website and the part under the price, and nothing else of a page. --}}
@php($experience = \App\Services\Theme\Experience\ExperienceContract::defaults())
<!DOCTYPE html>
<html lang="{{ $language }}" dir="{{ $direction }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ translate('pay_plan_preview') }}</title>
    @include('partials.experience.head', ['experience' => $experience])
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/lavkoo/css/areas/pay-plans.css') }}">
</head>
<body class="lk" style="padding: 16px">
    @if ($hasAPrice) @include('web-views.partials.pay-plans._space') @else<p>{{ translate('pay_plan_this_choice_has_no_price') }}</p>@endif
    <script src="{{ dynamicAsset(path: 'public/assets/lavkoo/js/areas/pay-plans.js') }}"></script>
</body>
</html>
