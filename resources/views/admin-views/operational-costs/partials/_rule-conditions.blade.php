{{-- When a contract rule applies, or that it applies to every service of its kind. Expects $rule (App\Models\OperationalCostRule). --}}
@use('App\Http\Controllers\Admin\OperationalCosts\RuleInWords')
@php $conditions = RuleInWords::conditions($rule); @endphp
@if ($conditions)
    <ul class="k-rule-when">
        @foreach ($conditions as $condition)
            <li><span>{{ $condition['name'] }}:</span> @foreach ($condition['asks'] as $asked)<b title="{{ $asked['stored'] }}">@if ($asked['market'])<x-k.flag :market="$asked['market']" :size="17" />@endif<bdi>{{ $asked['said'] }}</bdi></b> @endforeach</li>
        @endforeach
    </ul>
@else
    <p class="k-rule-when is-always">{{ translate('applies_to_every_service_of_this_kind') }}</p>
@endif
