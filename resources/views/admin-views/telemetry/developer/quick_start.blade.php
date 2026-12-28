{{-- The smallest step that can be checked before the next one: whoever fails at the third knows that the first two were right. --}}
@php
    $base = $data['base_url'];
    $steps = [
        [translate('this_is_where_everything_begins'), translate('every_address_in_this_manual_goes_on_from_here'), $base, 'http'],
        [translate('get_a_key'), translate('the_customer_and_the_vendor_have_different_keys_and_none_opens_the_door_of_the_other'), "curl -X POST '{$base}/api/v1/auth/login' \\\n  -H 'Content-Type: application/json' \\\n  -d '{\"email_or_phone\":\"customer@example.com\",\"password\":\"your-password\",\"type\":\"email\"}'", 'bash'],
        [translate('show_the_key'), translate('send_the_version_of_your_app_along_from_the_start_only_so_can_an_old_endpoint_be_taken_away_one_day'), "curl '{$base}/api/v1/customer/info' \\\n  -H \"Authorization: Bearer \$TOKEN\" \\\n  -H 'X-App-Version: 1.0.0'", 'bash'],
        [translate('expect_the_errors_this_shop_really_sends'), translate('a_wrong_field_answers_with_403_and_not_with_422_and_always_in_this_form'), "{\n  \"errors\": [\n    { \"code\": \"password\", \"message\": \"The password must be at least 6 characters.\" }\n  ]\n}", 'json'],
        [translate('keep_the_number_of_the_request'), translate('every_answer_carries_it_with_it_the_very_request_can_be_found_again'), 'X-Request-Id: a1b2c3d4e5f60718', 'http'],
    ];
@endphp
<ol class="k-pane k-first-hour">
    @foreach ($steps as [$title, $says, $code, $language])
        <li>
            <div><h2>{{ $title }}</h2><p>{{ $says }}</p></div>
            @include('admin-views.telemetry.developer._code', ['code' => $code, 'language' => $language])
        </li>
    @endforeach
</ol>
<p class="k-manual__next"><a href="{{ route('admin.developer.section', ['section' => 'authentication']) }}">{{ translate('all_the_keys') }}</a> <a href="{{ route('admin.developer.section', ['section' => 'errors']) }}">{{ translate('all_the_errors') }}</a> <a href="{{ route('admin.developer.section', ['section' => 'explorer']) }}">{{ translate('all_the_endpoints') }}</a></p>
