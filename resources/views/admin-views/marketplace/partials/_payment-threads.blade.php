{{-- The markets on one side, the companies on the other, and a thread for every company that takes the money of a market. Read by the eye; the list of every market says the same in words. --}}
@php
    use App\Services\Storefront\StorefrontChoice;

    $flagOf = static fn (string $market): string => dynamicAsset(path: 'public/assets/front-end/img/flags/' . strtolower(substr($market, 0, 2)) . '.png');
    $step = 58;
    $height = max(count($markets), count($gateways)) * $step;
    $at = static fn (int $place, int $of): float => round($height / $of * ($place + .5), 1);
    $words = ['runs' => translate('takes_the_money'), 'first' => translate('stands_first'), 'depends' => translate('it_depends_on_the_sum'), 'cut' => translate('cut_by_a_rule')];
@endphp
<section class="k-pane k-night k-stage k-threads" aria-labelledby="threads-title" style="--k-high: {{ $height }}px">
    <h2 id="threads-title">{{ translate('which_company_takes_which_market_s_money') }}</h2>
    <div class="k-threads__loom">
        <ul>
            @foreach ($markets as $market)
                <li class="{{ array_diff($market['threads'], ['cut']) === [] ? 'is-bare' : '' }}">
                    <b><img src="{{ $flagOf($market['market']) }}" alt="" width="26" height="26" loading="lazy">{{ StorefrontChoice::nameOf(country: $market['market']) }}</b>
                    @if (array_diff($market['threads'], ['cut']) === [])<small>{{ translate('no_company_takes_its_money') }}</small>@endif
                    <span class="visually-hidden">
                        @foreach ($market['threads'] as $gateway => $state)
                            {{ $companyOf($gateway) }}: {{ $words[$state] }}.
                        @endforeach
                    </span>
                </li>
            @endforeach
        </ul>
        <svg viewBox="0 0 400 {{ $height }}" preserveAspectRatio="none" aria-hidden="true">
            @foreach ($markets as $row => $market)
                @foreach ($market['threads'] as $gateway => $state)
                    @php
                        [$from, $to] = [$at($row, count($markets)), $at(array_search($gateway, $gateways, true), count($gateways))];
                    @endphp
                    @if ($state === 'cut')
                        <path class="is-cut" d="M0 {{ $from }}h70" /><path class="is-cut" d="M400 {{ $to }}h-46" />
                    @else
                        <path class="is-{{ $state }}" d="M0 {{ $from }}C190 {{ $from }} 210 {{ $to }} 400 {{ $to }}" pathLength="100" />
                    @endif
                @endforeach
            @endforeach
        </svg>
        <ul>
            @foreach ($gateways as $gateway)
                @php $taking = count(array_filter($markets, static fn (array $market): bool => !in_array($market['threads'][$gateway] ?? 'cut', ['cut'], true))); @endphp
                <li class="{{ $taking === 0 ? 'is-bare' : '' }}"><b><bdi>{{ $companyOf($gateway) }}</bdi></b><small>{{ translate('markets') }}: <span class="k-num">{{ $taking }}</span></small></li>
            @endforeach
        </ul>
    </div>
    <ul class="k-threads__legend">
        @foreach ($words as $state => $word)
            <li><svg viewBox="0 0 34 8" width="34" height="8" aria-hidden="true"><path class="is-{{ $state }}" d="{{ $state === 'cut' ? 'M0 4h12M22 4h12' : 'M0 4h34' }}" /></svg>{{ $word }}</li>
        @endforeach
    </ul>
</section>
