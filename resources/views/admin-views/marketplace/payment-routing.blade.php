@extends('layouts.admin.app')

@section('title', translate('payment_orchestration'))

@php
    use App\Services\Payments\NameOfAGateway;
    use App\Services\Storefront\StorefrontChoice;
    use App\Services\Storefront\StorefrontResolver;

    $companyOf = static fn (string $code): string => NameOfAGateway::shown(key: $code);
@endphp

@section('content')
    <x-k.area name="trade" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('payment_orchestration')" :subtitle="translate('without_a_rule_every_company_stays_where_it_is')">
            <x-slot:actions>
                <button type="button" class="k-btn k-btn--primary" data-bs-toggle="offcanvas" data-bs-target="#new-rule" aria-controls="new-rule"><x-k.icon name="plus" :size="16" />{{ translate('add_rule') }}</button>
            </x-slot:actions>
        </x-k.page-header>

        @if ($markets && $gateways)
            @include('admin-views.marketplace.partials._payment-threads')
        @endif

        <div class="k-rulebook">
            <section>
                <h2 class="k-title">{{ translate('rules') }}</h2>
                @forelse ($rules as $r)
                    <article class="k-cord {{ $r->action === 'hide' ? 'is-cut' : 'is-first' }} {{ $r->status === 'active' ? '' : 'is-resting' }}">
                        <span class="k-cord__mark" aria-hidden="true"></span>
                        <div>
                            <p>
                                <strong><bdi>{{ $companyOf($r->gateway_code) }}</bdi></strong>
                                <span>{{ $r->action === 'hide' ? translate('is_not_shown') : translate('is_shown_first') }}</span>
                                @if ($r->min_amount !== null || $r->max_amount !== null)
                                    <span>{{ translate('on_orders_from') }}</span> <b class="k-num">{{ amountWithCode(amount: $r->min_amount, currencyCode: $limitCurrencies[$r->id]) }}</b>
                                    @if ($r->max_amount !== null)
                                        <span>{{ translate('up_to_the_sum_of') }}</span> <b class="k-num">{{ amountWithCode(amount: $r->max_amount, currencyCode: $limitCurrencies[$r->id]) }}</b>
                                    @endif
                                @else
                                    <span>{{ translate('on_every_order') }}</span>
                                @endif
                                @if ($r->country)
                                    <span>{{ translate('sent_to_the_country') }}</span> <b><bdi>{{ $r->country }}</bdi></b>
                                @endif
                                @if (StorefrontChoice::isTold(country: $r->storefront))
                                    <span>{{ translate('in_the_shop_of') }}</span> <b>{{ StorefrontChoice::nameOf(country: $r->storefront) }}</b>
                                @endif
                            </p>
                            <small class="k-cord__of"><bdi>{{ $r->name }}</bdi><span>{{ translate('priority') }}: <span class="k-num">{{ $r->priority }}</span></span><span>{{ translate($r->status) }}</span></small>
                            @if (!in_array($r->gateway_code, $gateways, true))
                                <small class="k-cord__idle"><x-k.icon name="info" :size="15" />{{ translate('this_rule_names_no_company_the_shop_knows') }}</small>
                            @endif
                        </div>
                        <form action="{{ route('admin.marketplace.payment-routing.destroy', $r->id) }}" method="post">
                            @csrf @method('DELETE')
                            <button class="k-btn k-btn--ghost k-btn--sm" data-k-sure="{{ translate('press_again_to_delete') }}" aria-label="{{ translate('delete') }}"><x-k.icon name="trash" :size="16" /></button>
                        </form>
                    </article>
                @empty
                    <x-k.empty scene="rings_link" :title="translate('no_rules_yet_gateways_are_offered_as_today')" />
                @endforelse
            </section>

            <aside class="k-tried">
                <h2 class="k-title">{{ translate('try_an_order') }}</h2>
                <form method="get">
                    <x-k.field :label="translate('order_amount')" for="tried-amount">
                        <input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" min="0" name="amount" id="tried-amount" value="{{ $preview['input']['amount'] ?? '' }}" class="form-control">
                    </x-k.field>
                    <x-k.field :label="translate('country')" for="tried-country"><input type="text" name="country" id="tried-country" value="{{ $preview['input']['country'] ?? '' }}" class="form-control" placeholder="{{ translate('any') }}"></x-k.field>
                    <button class="k-btn k-btn--secondary">{{ translate('preview') }}</button>
                </form>
                @if ($preview)
                    <div class="k-tried__slip" aria-live="polite">
                        @if ($preview['result'] === [])
                            <p>{{ translate('nothing_is_left_to_pay_with') }}</p>
                        @else
                            <p><span>{{ translate('gateways_offered_in_order') }}</span></p>
                            @foreach ($preview['result'] as $g)
                                <p><span><bdi>{{ $companyOf($g) }}</bdi></span><b class="k-num">{{ $loop->iteration }}</b></p>
                            @endforeach
                        @endif
                    </div>
                @endif
            </aside>
        </div>
    </div>

    <div class="offcanvas offcanvas-end" tabindex="-1" id="new-rule" aria-labelledby="new-rule-title" @if (session()->hasOldInput('action')) data-k-sent-back @endif>
        <div class="offcanvas-header">
            <h2 class="offcanvas-title" id="new-rule-title">{{ translate('add_rule') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('close') }}"></button>
        </div>
        <form class="offcanvas-body k-newrule" action="{{ route('admin.marketplace.payment-routing.store') }}" method="post">
            @csrf
            <x-k.field :label="translate('name')" for="rule-name" required><input type="text" name="name" id="rule-name" class="form-control" required maxlength="191" value="{{ old('name') }}"></x-k.field>
            <fieldset class="k-newrule__part">
                <legend id="rule-does">{{ translate('what_the_rule_does') }}</legend>
                <x-k.field :label="translate('gateway')" for="rule-gateway" required>
                    <input list="gateway-codes" name="gateway_code" id="rule-gateway" class="form-control" required maxlength="60" dir="ltr" value="{{ old('gateway_code') }}">
                    <datalist id="gateway-codes">
                        @foreach ($gateways as $g)
                            <option value="{{ $g }}">
                        @endforeach
                    </datalist>
                </x-k.field>
                <x-k.choose for="rule-action" look="words">
                    <x-k.choice value="hide">{{ translate('is_not_shown') }}</x-k.choice>
                    <x-k.choice value="prefer">{{ translate('is_shown_first') }}</x-k.choice>
                </x-k.choose>
                <select name="action" id="rule-action" class="form-control" aria-labelledby="rule-does">
                    <option value="hide" @selected(old('action') === 'hide')>{{ translate('hide') }}</option>
                    <option value="prefer" @selected(old('action') === 'prefer')>{{ translate('prefer') }}</option>
                </select>
            </fieldset>
            <fieldset class="k-newrule__part">
                <legend>{{ translate('for_which_orders') }}</legend>
                <div class="k-newrule__two">
                    <x-k.field :label="translate('min_amount')" for="rule-min"><input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" name="min_amount" id="rule-min" class="form-control" min="0" placeholder="—" value="{{ old('min_amount') }}"></x-k.field>
                    <x-k.field :label="translate('max_amount')" for="rule-max"><input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" name="max_amount" id="rule-max" class="form-control" min="0" placeholder="—" value="{{ old('max_amount') }}"></x-k.field>
                </div>
                <x-k.field :label="translate('destination_country')" for="rule-country"><input type="text" name="country" id="rule-country" class="form-control" maxlength="120" placeholder="{{ translate('any') }}" value="{{ old('country') }}"></x-k.field>
                @if(count($storefronts ?? []) > 0 && StorefrontResolver::fromConfig()->isEnabled())
                    <x-k.field :label="translate('storefront')" for="rule-storefront">
                        <select name="storefront" id="rule-storefront" class="form-control">
                            <option value="">{{ translate('every_storefront') }}</option>
                            @foreach($storefronts as $storefront)
                                <option value="{{ $storefront }}" @selected(old('storefront') === $storefront)>{{ StorefrontChoice::nameOf(country: $storefront) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                @endif
            </fieldset>
            <x-k.field :label="translate('priority')" for="rule-priority" :hint="translate('the_lower_number_stands_first')"><input type="number" name="priority" id="rule-priority" class="form-control" min="0" value="{{ old('priority', '10') }}"></x-k.field>
            <button class="k-btn k-btn--primary">{{ translate('save') }}</button>
        </form>
    </div>
@endsection
