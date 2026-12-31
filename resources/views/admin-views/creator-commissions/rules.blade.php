@php use App\Services\Profiles\Commission\CommissionWords; use App\Models\Profile\ProfileCommissionRule; @endphp
@extends('layouts.admin.app')

@section('title', translate('agreements'))

@section('content')
    <x-k.area name="people" script />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="translate('agreements')" :subtitle="translate('who_earns_what_and_without_an_agreement_nobody_earns_anything')" />
        @include('admin-views.creator-commissions._head', ['at' => 'rules'])
        @unless ($somebodyElse)
            <div class="k-word k-word--warning"><x-k.icon name="alert" :size="17" /><p>{{ translate('nobody_else_here_may_approve_so_give_another_administrator_this_permission_first') }}</p></div>
        @endunless

        @if ($isTrial)@include('admin-views.creator-commissions._trial')@endif
        @include('admin-views.creator-commissions._rule-form')

        @if ($versions->isEmpty())
            <x-k.empty icon="coins" :title="translate('no_agreement_yet')" :text="translate('begin_with_one_for_everybody_or_for_one_person_and_a_second_person_approves_it')" />
        @else
            <ol class="k-agreed">
                @foreach ($versions as $root => $of)
                    @php $rule = $of->first(); $holds = $inForce->get($root); $waits = $rule->isWaiting(); $request = $asked->get($rule->id); @endphp
                    <li @class(['k-pane', 'is-waiting' => $waits, 'is-over' => !$waits && !$holds])>
                        <div class="k-agreed__what">
                            <b class="k-agreed__part"><bdi>{{ CommissionWords::sentence($rule) }}</bdi></b>
                            <span>{{ in_array($rule->kind, [ProfileCommissionRule::NONE, ProfileCommissionRule::EACH, ProfileCommissionRule::ORDER], true) ? '' : translate('taken_of') . ' ' . CommissionWords::base($rule->base) }}</span>
                        </div>
                        <dl>
                            <div><dt>{{ translate('person') }}</dt><dd><bdi>{{ $rule->profile_id ? ($people[$rule->profile_id] ?? $rule->profile_id) : ($rule->scope === 'type' ? $whatFor[$rule->id] : translate('everybody')) }}</bdi></dd></div>
                            <div><dt>{{ translate('for_what') }}</dt><dd><bdi>{{ $rule->scope === 'type' ? translate('all_products') : $whatFor[$rule->id] }}</bdi></dd></div>
                            @if ($rule->min_amount > 0 || $rule->max_amount > 0)<div><dt>{{ translate('for_each_line_of_an_order') }}</dt><dd>@if ($rule->min_amount > 0){{ translate('at_least') }} <bdi class="k-num">{{ amountWithCode(amount: $rule->min_amount, currencyCode: $rule->currency) }}</bdi>@endif @if ($rule->max_amount > 0){{ translate('at_most') }} <bdi class="k-num">{{ amountWithCode(amount: $rule->max_amount, currencyCode: $rule->currency) }}</bdi>@endif</dd></div>@endif
                            @if ($rule->storefront_country !== '')<div><dt>{{ translate('country') }}</dt><dd>{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $rule->storefront_country) }}</dd></div>@endif
                            @if ($rule->starts_at || $rule->ends_at)<div><dt>{{ translate('days_it_is_in_force') }}</dt><dd>@if ($rule->starts_at){{ translate('from') }} <bdi>{{ dateForItsReaders($rule->starts_at, 'j F Y') }}</bdi>@endif @if ($rule->ends_at){{ translate('until') }} <bdi>{{ dateForItsReaders($rule->ends_at, 'j F Y') }}</bdi>@endif</dd></div>@endif
                        </dl>
                        <div class="k-agreed__stands">
                            <span @class(['k-people__state', 'is-shown' => $holds !== null && !$waits])>{{ $waits ? translate('waits_for_a_second_person') : ($holds !== null ? translate('agreement_is_in_force') : ($rule->refused_at ? translate('line_was_refused') : translate('not_in_force'))) }}</span>
                            @if ($waits && $holds)<small>{{ translate('until_then_holds') }}: <bdi>{{ CommissionWords::sentence($holds) }}</bdi></small>@endif
                            @if ($rule->note)<small dir="auto">{{ $rule->note }}</small>@endif
                            @if ($request)@include('admin-views.creator-commissions._answer', ['asked' => $request])
                            @elseif (!$waits)<a class="k-btn k-btn--secondary" href="{{ route('admin.creator-commissions.rules.index', ['change' => $rule->id]) }}#agreement">{{ translate('change_it') }}</a>@endif
                        </div>
                        @if ($of->count() > 1)
                            <details class="k-agreed__before">
                                <summary>{{ translate('earlier_versions') }} <bdi>({{ $of->count() - 1 }})</bdi></summary>
                                <ul>@foreach ($of->skip(1) as $before)<li><bdi class="k-num">{{ $before->version }}</bdi> <bdi>{{ CommissionWords::sentence($before) }}</bdi> <small>{{ $before->approved_at ? translate('line_is_approved') . ' ' . dateForItsReaders($before->approved_at, 'j F Y') : translate('line_was_refused') }}</small></li>@endforeach</ul>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
        <p class="k-people__how">{{ translate('what_is_agreed_with_one_person_wins_over_what_holds_for_everybody_and_one_product_over_a_list_a_brand_a_category_and_everything') }}</p>
    </div>
@endsection
