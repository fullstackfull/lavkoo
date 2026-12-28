@extends('layouts.seller.app')

@section('title', $rule ? translate('edit_automation') : translate('create_automation'))

@php
    use App\Services\SellerCenter\Automation\RulePresenter;
    use App\Services\SellerCenter\Shell;

    $triggers = collect($catalogue['triggers']);
    $actions = collect($catalogue['actions'])->keyBy('key');

    /* Which trigger and which action stand here was decided from the server's own list of what goes with what. */
    $triggerSpec = $triggers->firstWhere('key', $chosenTrigger);
    $actionSpec = $actions->get($chosenAction);
    $classification = $actionSpec['classification'] ?? ['class' => 'safe', 'reason' => null];

    $triggerValues = old('trigger_settings', $rule->trigger_settings ?? []);
    $actionValues = old('action_settings', $rule->action_settings ?? []);
    $scopeValues = old('scope', $rule->scope ?? []);
    $cap = old('max_actions_per_run', $rule->max_actions_per_run ?? 5);
    $cooldown = old('cooldown_minutes', $rule->cooldown_minutes ?? 15);

    $sentence = app(RulePresenter::class)->sentenceFrom(
        trigger: $chosenTrigger,
        action: $chosenAction,
        triggerSettings: is_array($triggerValues) ? $triggerValues : [],
        actionSettings: is_array($actionValues) ? $actionValues : [],
        cap: (int) $cap,
        cooldownMinutes: (int) $cooldown,
    );

    $formUrl = $rule
        ? Shell::route('seller.automation.update', $rule->id)
        : Shell::route('seller.automation.store');
    $previewUrl = $rule ? Shell::route('seller.automation.preview', $rule->id) : null;

    $whenScenes = ['low_stock' => 'bottle_low', 'out_of_stock' => 'bottle_empty', 'restocked_after_automation_hid_it' => 'bottle_full', 'stale_stock' => 'hourglass'];
    $thenScenes = ['set_discount' => 'ticket', 'hide_listing' => 'door', 'publish_listing' => 'door_open'];
@endphp

@section('content')
    <div class="k-writes">
        <x-k.page-header :title="$rule ? translate('edit_automation') : translate('create_automation')" :back="Shell::route('seller.automation.index')" :backLabel="translate('nav_automation_rules')">
            @if ($rule)
                <x-slot:actions>
                    @if ($previewUrl)<a class="k-btn k-btn--secondary" href="{{ $previewUrl }}"><x-k.icon name="eye" :size="16" /> {{ translate('run_preview') }}</a>@endif
                    <button type="button" class="k-btn k-btn--ghost" data-k-drawer-open="k-rule-goes"><x-k.icon name="trash" :size="16" /> {{ translate('delete_rule') }}</button>
                </x-slot:actions>
            @endif
        </x-k.page-header>

        <form method="POST" action="{{ $formUrl }}" id="sc-rule-form">
            @csrf
            @if ($rule)@method('PUT')@endif

            @if ($errors->any())
                <div class="k-writes__wrong" role="alert">
                    <x-k.icon name="alert" :size="20" />
                    <div><b>{{ translate('this_rule_was_not_saved') }}</b>@foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>
                </div>
            @endif

            <div class="k-writes__part" data-k-rule-part>
                <section class="k-writes__step">
                    <h2 id="rule_trigger-name">{{ translate('what_should_the_shop_watch_for') }}</h2>
                    <select id="rule_trigger" name="trigger" class="form-control">
                        @foreach ($triggers as $trigger)<option value="{{ $trigger['key'] }}" @selected($trigger['key'] === $chosenTrigger)>{{ translate('automation_trigger_' . $trigger['key']) }}</option>@endforeach
                    </select>
                    <x-k.choose for="rule_trigger">
                        @foreach ($triggers as $trigger)<x-k.choice :value="$trigger['key']" :scene="$whenScenes[$trigger['key']] ?? 'bell'">{{ translate('automation_trigger_' . $trigger['key']) }}</x-k.choice>@endforeach
                    </x-k.choose>
                </section>

                <section class="k-writes__step">
                    <h2 id="rule_action-name">{{ translate('and_what_should_it_do_then') }}</h2>
                    <select id="rule_action" name="action" class="form-control">
                        @foreach ($triggerSpec['actions'] ?? [] as $key)<option value="{{ $key }}" @selected($key === $chosenAction)>{{ translate('automation_action_' . $key) }}</option>@endforeach
                    </select>
                    <x-k.choose for="rule_action">
                        @foreach ($triggerSpec['actions'] ?? [] as $key)<x-k.choice :value="$key" :scene="$thenScenes[$key] ?? 'gift'">{{ translate('automation_action_' . $key) }}</x-k.choice>@endforeach
                    </x-k.choose>
                    @if ($classification['reason'])<p class="k-writes__not"><x-k.icon name="lock" :size="17" /> {{ translate($classification['reason']) }}</p>@endif
                </section>

                <section class="k-pane k-night k-stage k-writes__sentence" aria-label="{{ translate('the_rule') }}">
                    <p>
                        @include('seller-views.automation._setting-fields', ['fields' => $triggerSpec['fields'] ?? [], 'name' => 'trigger_settings', 'values' => $triggerValues, 'errors' => $errors, 'said' => $sentenceTemplates['when']])
                        <span class="k-writes__joint">{{ translate('list_comma') }}</span>
                        @include('seller-views.automation._setting-fields', ['fields' => $actionSpec['fields'] ?? [], 'name' => 'action_settings', 'values' => $actionValues, 'errors' => $errors, 'said' => $sentenceTemplates['then']])
                    </p>
                </section>
                <template data-k-rule-says>{{ json_encode($sentenceTemplates, JSON_UNESCAPED_UNICODE) }}</template>
            </div>

            <section class="k-writes__limits">
                <h2>{{ translate('how_far_it_may_go') }}</h2>
                <div class="k-writes__pair">
                    <x-k.field :label="translate('max_actions_per_run')" for="max_actions_per_run" required :error="$errors->first('max_actions_per_run')" :hint="translate('a_run_that_would_touch_more_than_the_cap_does_nothing_at_all_and_asks_for_a_person')">
                        <input class="form-control" id="max_actions_per_run" name="max_actions_per_run" type="number" min="1" max="{{ $maxActionsPerRun }}" value="{{ $cap }}" data-sc-sentence="cap" dir="ltr" required>
                    </x-k.field>
                    <x-k.field :label="translate('minutes_between_two_runs')" for="cooldown_minutes" required :error="$errors->first('cooldown_minutes')" :hint="translate('an_hour_is_60_a_day_is_1440')">
                        <input class="form-control" id="cooldown_minutes" name="cooldown_minutes" type="number" min="5" max="10080" value="{{ $cooldown }}" data-sc-sentence="cooldown" dir="ltr" required>
                    </x-k.field>
                </div>
            </section>

            <section class="k-writes__limits">
                <h2>{{ translate('for_which_products') }}</h2>
                <p>{{ translate('leave_empty_and_the_rule_applies_to_the_whole_catalogue') }}</p>
                @include('seller-views.automation._setting-fields', ['fields' => $catalogue['scope'] ?? [], 'name' => 'scope', 'values' => $scopeValues, 'errors' => $errors, 'offered' => $offered])
            </section>

            <section class="k-writes__limits">
                <x-k.field :label="translate('rule_name')" for="rule_name" required :error="$errors->first('name')">
                    <input class="form-control" id="rule_name" name="name" value="{{ old('name', $rule->name ?? '') }}" maxlength="160" placeholder="{{ translate('what_this_rule_is_for') }}" required>
                </x-k.field>
            </section>

            <footer class="k-writes__end">
                <p id="sc-rule-sentence" aria-live="polite">{{ $sentence }}</p>
                <div>
                    <button type="submit" class="k-btn k-btn--secondary" name="status" value="paused">{{ translate('save_paused') }}</button>
                    <button type="submit" class="k-btn k-btn--primary" name="status" value="active">{{ $rule ? translate('save') : translate('save_and_activate') }}</button>
                </div>
            </footer>
        </form>

        @if ($rule)
            <p class="k-writes__done">
                <span>{{ translate('runs') }}: <b class="k-num">{{ number_format($presented['run_count']) }}</b></span>
                <span>{{ translate('products_it_changed') }}: <b class="k-num">{{ number_format($presented['applied_count']) }}</b></span>
                @if ($presented['last_run_at'])<span>{{ translate('last_run') }} {{ $presented['last_run_at']->diffForHumans() }}</span>@endif
            </p>
        @endif
    </div>

    @if ($rule && ($deleteUrl = Shell::route('seller.automation.destroy', $rule->id)))
        <x-k.drawer id="k-rule-goes" :title="translate('delete_rule')">
            <div class="k-writes__goes">
                <x-k.scene name="candle_out" :height="120" />
                <p><b dir="auto">{{ $rule->name }}</b></p>
                <p>{{ translate('delete_this_rule_the_record_of_what_it_did_stays') }}</p>
            </div>
            <x-slot:footer>
                <form method="POST" action="{{ $deleteUrl }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="k-btn k-btn--danger">{{ translate('delete_rule') }}</button>
                </form>
                <button type="button" class="k-btn k-btn--ghost" data-k-drawer-close>{{ translate('keep_it') }}</button>
            </x-slot:footer>
        </x-k.drawer>
    @endif
@endsection
