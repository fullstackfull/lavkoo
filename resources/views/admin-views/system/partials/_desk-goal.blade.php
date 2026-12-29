@php use App\Services\Storefront\ProductCountry; @endphp
{{-- What a market is meant to sell in this month, and how far it has come. Money of one market is never held against the goal of another. --}}
<section class="k-pane k-span-5 k-desk__goal" id="k-desk-goal" data-k-from="sales" aria-labelledby="k-goal-title">
    <header class="k-pane__head">
        <h2 class="k-title" id="k-goal-title">{{ translate('goal_of_the_month') }}</h2>
        @if ($maySetGoals)
            <button type="button" class="k-round k-pane__more" id="k-desk-goal-edit" aria-expanded="false" aria-controls="k-desk-goal-form" aria-label="{{ translate('set_a_goal') }}" data-k-tip="{{ translate('set_a_goal') }}"><x-k.icon name="edit" :size="17" /></button>
        @endif
    </header>
    <div class="k-segments k-desk__currencies" data-k-segments data-k-goals role="group" aria-label="{{ translate('market') }}" hidden></div>
    <div class="k-goal" id="k-desk-goal-shown" hidden>
        <div class="k-goal__picture">
            <div id="k-desk-goal-sky"></div>
            <p class="k-goal__middle"><b data-k-goal="percent"></b><span data-k-goal="of">{{ translate('of_the_goal') }}</span></p>
        </div>
        <p class="k-goal__pace"><span class="k-badge" data-k-goal="pace"></span><span class="k-note" data-k-goal="passed"></span></p>
        <dl class="k-goal__facts">
            <div><dt>{{ translate('reached_so_far') }}</dt><dd data-k-goal="reached"></dd></div>
            <div><dt>{{ translate('needed_each_day') }}</dt><dd data-k-goal="needed"></dd></div>
            <div><dt>{{ translate('days_left') }}</dt><dd data-k-goal="days"></dd></div>
        </dl>
    </div>
    <div class="k-goal__none" id="k-desk-goal-none" hidden>
        <x-k.scene name="rings" :height="116" />
        <p><b>{{ translate('no_goal_is_set_for_this_month') }}</b>{{ translate('a_goal_shows_every_day_how_far_the_month_has_come') }}</p>
        @if ($maySetGoals)<x-k.button variant="secondary" id="k-desk-goal-first">{{ translate('set_a_goal') }}</x-k.button>@endif
    </div>
    @if ($maySetGoals)
        <form class="k-goal__form" id="k-desk-goal-form" action="{{ route('admin.dashboard.goal') }}" method="post" hidden>
            @csrf
            @if (count($data['markets']) > 1)
                <label><span>{{ translate('market') }}</span>
                    <select class="k-pick" name="storefront">
                        @foreach ($data['markets'] as $market)
                            <option value="{{ $market }}">{{ ProductCountry::label(country: $market) }}</option>
                        @endforeach
                    </select>
                </label>
            @else
                <input type="hidden" name="storefront" value="{{ $data['markets'][0] ?? '' }}">
            @endif
            <label><span>{{ translate('amount_of_the_goal') }}</span><input class="k-pick" type="number" name="goal" min="0" step="any" inputmode="decimal" dir="ltr"></label>
            <p class="k-goal__refused" role="alert" hidden></p>
            <div class="k-goal__keys">
                <x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button>
                <x-k.button variant="ghost" id="k-desk-goal-close">{{ translate('cancel') }}</x-k.button>
            </div>
        </form>
    @endif
</section>
