@php $__reasons = $state->reasons(); @endphp
<li id="feature-{{ $feature->key }}" class="k-feature" data-k-settings-item data-is="{{ $state->is }}" data-keywords="{{ implode(' ', [$feature->name(), $feature->what(), str_replace('_', ' ', $feature->key)]) }}">
    <div class="k-feature__what">
        <h3>{{ $feature->name() }}</h3>
        <p>{{ $feature->what() }}</p>
        <ul class="k-feature__reach" aria-label="{{ translate('where_it_reaches') }}">
            @foreach ($feature->reach as $place)<li>{{ translate('reaches_' . $place) }}</li>@endforeach
        </ul>
    </div>
    <div class="k-feature__stands">
        <x-k.badge :tone="$look['tone']">{{ $look['says'] }}</x-k.badge>
        <ul>@foreach ($__reasons as $reason)<li>{{ $reason }}</li>@endforeach</ul>
        @if ($state->technical !== [])
            <small>{{ translate('for_the_technician') }}: <bdi dir="ltr">{{ implode(', ', $state->technical) }}</bdi></small>
        @endif
    </div>
    <div class="k-feature__do">
        @if ($feature->here && $maySwitch && ($state->is !== \App\Services\Features\FeatureState::NOT_YET || $feature->switch->stands()[0]))
            @php $__goesOff = $feature->switch->stands()[0]; @endphp
            <form method="post" action="{{ route('admin.settings.features.turn', $feature->key) }}">
                @csrf
                <input type="hidden" name="to" value="{{ $__goesOff ? 'off' : 'on' }}">
                <x-k.step-up :id="'feature-' . $feature->key" />
                <button class="k-btn {{ $__goesOff ? 'k-btn--ghost' : 'k-btn--primary' }}" data-k-sure="{{ $__goesOff ? translate('press_again_to_switch_it_off') : translate('press_again_to_switch_it_on') }}"><span>{{ $__goesOff ? translate('switch_it_off') : translate('switch_it_on') }}</span></button>
            </form>
        @endif
        @if ($door)<a class="k-feature__door" href="{{ $door }}">{{ translate('go_to_its_page') }} <x-k.icon name="arrow-out" :size="15" :directional="true" /></a>
        @elseif ($feature->page === null && !$feature->here)<span class="k-feature__none">{{ translate('your_technician_changes_it_on_the_server') }}</span>@endif
        @if ($feature->first && !$state->isOn())<p class="k-feature__beware">{{ translate('before_it_is_switched_on') }}: {{ translate($feature->first) }}</p>@endif
        @if ($feature->beware && $feature->switch->stands()[0])<p class="k-feature__beware">{{ translate('if_you_switch_it_off') }}: {{ translate($feature->beware) }}</p>@endif
    </div>
</li>
