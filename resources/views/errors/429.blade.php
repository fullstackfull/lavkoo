@use('App\Services\Storefront\LonePage')
{{-- Too many in a short time: it says how long is left, when the refusal knows it. --}}
@php
    LonePage::speak();
    $seconds = LonePage::secondsToWait($exception);
    $again = request()->isMethod('GET') ? request()->fullUrl() : (LonePage::before() ?? LonePage::home());
@endphp
<x-lk.lone :title="translate('Too_Many_Requests')" :heading="translate('that_was_very_fast')" scene="hourglass" shape="arch" code="429">
    <p>{{ translate('many_requests_came_from_you_in_a_short_time_wait_a_moment') }}</p>
    @if ($seconds)<p class="lk-lone__count"><b data-lk-wait dir="ltr">{{ $seconds }}</b> {{ translate('seconds_left') }}</p>@endif
    <x-slot:do>
        <x-lk.button kind="main" :href="$again" data-lk-again>{{ translate('try_once_more') }}</x-lk.button>
        <x-lk.button kind="line" :href="LonePage::home()">{{ translate('home') }}</x-lk.button>
    </x-slot:do>
    @if ($seconds)
        <x-slot:more>
            <script>
                (function () {
                    var left = document.querySelector('[data-lk-wait]'), end = Date.now() + left.textContent * 1000, again = document.querySelector('[data-lk-again]');
                    again.setAttribute('aria-disabled', 'true');
                    var tick = setInterval(function () { var rest = Math.max(0, Math.ceil((end - Date.now()) / 1000)); left.textContent = rest; if (!rest) { clearInterval(tick); again.removeAttribute('aria-disabled'); left.parentNode.hidden = true; } }, 250);
                    again.addEventListener('click', function (event) { if (again.hasAttribute('aria-disabled')) event.preventDefault(); });
                })();
            </script>
        </x-slot:more>
    @endif
</x-lk.lone>
