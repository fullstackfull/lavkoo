@extends('layouts.admin.app')

{{-- I2-06: the screen is named for what it holds -- the numbers and switches the platform applies to ITSELF -- and not "policies", which an
     operator reads as the terms, the privacy notice and the refund policy a customer accepts. Those are legal documents, live in another
     store, and are reached from Business Pages and from a storefront's legal texts. Neither screen may be named like the other. --}}
@section('title', translate('operating_rules'))

@section('content')
    <x-k.area name="delivery" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('operating_rules')" :subtitle="translate('the_rules_the_platform_applies_to_itself_every_one_of_them_settable_bounded_and_audited')" />

        <div class="k-rules">
            <nav class="k-rules__of" data-k-rules-of aria-label="{{ translate('operating_rules') }}">
                @foreach ($groups as $key => $definition)
                    <a href="{{ route('admin.settings.policies.group', ['group' => $key]) }}" @if ($key === $group) aria-current="page" @endif>
                        <span>{{ translate($definition['title']) }}</span>
                        <i class="k-num">{{ count($definition['policies']) }}</i>
                    </a>
                @endforeach
            </nav>

            <form action="{{ route('admin.settings.policies.update', ['group' => $group]) }}" method="post" class="k-pane k-sheet k-rules__book">
                @csrf
                <header>
                    <h2>{{ translate($meta['title']) }}</h2>
                    <p>{{ translate($meta['help']) }}.</p>
                </header>
                @foreach ($meta['policies'] as $key => $field)
                    @php
                        $isNumber = !in_array($field['type'], ['toggle', 'choice', 'multi_choice', 'time', 'days_by_country', 'choice_by_country'], true);
                        $usual = match (true) {
                            $field['type'] === 'days_by_country' => translate('without_end'),
                            $field['type'] === 'choice_by_country' => \App\Services\Privacy\ConsentRules::inWords($field['options'][0]),
                            $field['type'] === 'toggle' => translate($field['default'] ? 'it_is_on' : 'it_is_off'),
                            $field['type'] === 'choice' => translate((string) $field['default']),
                            is_array($field['default']) => implode(trim(translate('list_comma')) . ' ', array_map(fn ($one) => translate((string) $one), $field['default'])),
                            default => $field['default'],
                        };
                    @endphp
                    <div @class(['k-rule', 'k-rule--number' => $isNumber, 'has-error' => $errors->has($key) || $errors->has($key . '.*')])
                         @if ($isNumber) data-k-rule data-k-from="{{ $field['min'] }}" data-k-to="{{ $field['max'] }}" data-k-usual="{{ $field['default'] }}" @endif>
                        <div class="k-rule__ask">
                            <label id="{{ $key }}_label" for="{{ $key }}">{{ translate($field['label']) }}</label>
                            @if (!empty($field['help']))
                                <p>{{ translate($field['help']) }}.</p>
                            @endif
                        </div>
                        <div class="k-rule__answer">
                            @include('admin-views.settings.partials._policy-field', ['key' => $key, 'field' => $field, 'value' => $values[$key]])
                        </div>
                        <div class="k-rule__line">
                            @if ($isNumber)
                                <div class="k-rule__scale" aria-hidden="true"><i class="k-rule__usual"></i><i class="k-rule__at"></i></div>
                            @endif
                            @if (isset($field['min']))
                                @if ($isNumber)
                                    <span class="k-rule__ends"><span class="k-num">{{ $field['min'] }}</span><span class="k-num">{{ $field['max'] }}</span></span>
                                @else
                                    <span class="k-rule__allowed">{{ translate('allowed') }}: <span class="k-num" dir="ltr">{{ $field['min'] }} – {{ $field['max'] }}</span></span>
                                @endif
                            @endif
                            <button type="button" class="k-rule__back" @if ($isNumber) data-k-usual-again @else disabled @endif>{{ translate('default') }}: <b @class(['k-num' => $isNumber])>{{ $usual }}</b></button>
                        </div>
                        @error($key)<p class="k-field__error" role="alert">{{ $message }}</p>@enderror
                        @error($key . '.*')<p class="k-field__error" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <x-k.step-up id="policies" :asks="$asksASecondPerson" class="k-rules__proof" />
                <x-k.save><x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button></x-k.save>
            </form>
        </div>
        <p class="k-rules__not">{{ translate(\App\Services\Storefront\StorefrontResolver::fromConfig()->isEnabled() ? 'these_are_not_the_legal_documents_a_customer_accepts_those_are_in_business_pages_and_in_each_storefronts_legal_texts' : 'these_are_not_the_legal_documents_a_customer_accepts_those_are_in_business_pages') }}.</p>
    </div>
@endsection
