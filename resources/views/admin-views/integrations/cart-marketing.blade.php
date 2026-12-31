@extends('layouts.admin.app')

@section('title', translate('cart_marketing'))

@use('App\Services\Notification\TemplateWords')
@use('App\Services\Storefront\StorefrontChoice')

@section('content')
    <x-k.area name="campaigns" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('cart_marketing')" :subtitle="translate('send_a_whatsapp_template_to_selected_registered_customers_with_active_carts')" />

        @include('admin-views.integrations.partials._said')
        @include('admin-views.integrations.partials._senders')

        <form action="{{ route('admin.integrations.cart-marketing.send') }}" method="POST" data-k-left-baskets>
            @csrf
            <x-k.bench>
                <section class="k-pane k-leftbehind">
                    <header class="k-leftbehind__head">
                        <h2>{{ translate('who_left_a_basket') }}</h2>
                        <x-k.field :label="translate('whatsapp_template')" for="cart-marketing-template" required>
                            <select name="mapping_id" id="cart-marketing-template" class="form-control" required>
                                <option value="">{{ translate('select_template') }}</option>
                                @foreach ($templates as $template)
                                    <option value="{{ $template->id }}" data-k-says='@json(collect($template->variable_mapping)->map(fn ($field) => ['field' => $field, 'word' => TemplateWords::ofTheField(field: $field)])->values(), JSON_HEX_APOS)'>{{ $template->template_name }} ({{ TemplateWords::ofTheLanguage(language: $template->template_language) }})</option>
                                @endforeach
                            </select>
                        </x-k.field>
                        @if (count($marketChoices ?? []) > 0)
                            <x-k.field :label="translate('market')" for="cart-marketing-market">
                                <select name="market" id="cart-marketing-market" class="form-control"
                                        data-index="{{ route('admin.integrations.cart-marketing.index') }}">
                                    <option value="">{{ $mayChooseEveryMarket ? translate('every_market') : translate('every_market_you_work_with') }}</option>
                                    @foreach ($marketChoices as $marketChoice)
                                        <option value="{{ $marketChoice }}" @selected($market === $marketChoice)>{{ StorefrontChoice::nameOf(country: $marketChoice) }}</option>
                                    @endforeach
                                </select>
                            </x-k.field>
                        @endif
                    </header>
                    @if (empty($customers))
                        <x-k.empty scene="bag_empty" :title="translate('no_basket_is_waiting')" :text="translate('a_customer_with_an_account_and_a_phone_stands_here_as_soon_as_something_is_left_in_the_basket')" />
                    @else
                        <label class="k-leftbehind__all"><input type="checkbox" id="select-all" class="form-check-input"> {{ translate('select_all') }}</label>
                        @foreach ($groups as $since => $left)
                            <h3 class="k-leftbehind__since"><span>{{ match ($since) { 'day' => translate('in_the_last_24_hours'), 'week' => translate('in_the_last_7_days'), 'month' => translate('in_the_last_30_days'), default => translate('longer_ago') } }}</span></h3>
                            <ul class="k-leftbehind__list">
                                @foreach ($left as $customer)
                                    @include('admin-views.integrations.partials._left-basket')
                                @endforeach
                            </ul>
                        @endforeach
                        {{ $page->links() }}
                        @if ($market !== null)<p class="k-leftbehind__note">{{ translate('the_list_and_the_send_are_both_limited_to_this_market') }}</p>@endif
                    @endif
                </section>
                <x-k.save :making="true">
                    <button type="submit" class="k-btn k-btn--primary" @disabled(!($mayMarket ?? true))>
                        {{ translate('send_to_selected') }} <b class="k-num" data-k-chosen hidden></b>
                    </button>
                </x-k.save>

                <x-slot:side>
                    <x-k.look :title="translate('as_it_arrives')">
                        <x-k.texted :from="getWebConfig(name: 'company_name')">
                            <div class="k-bubble" data-k-bubble data-k-empty="{{ translate('choose_a_template_and_a_customer_to_see_it') }}"></div>
                        </x-k.texted>
                        @if ($templates->isEmpty())
                            <p class="k-look__note">{{ translate('no_template_is_switched_on_for_cart_marketing_so_nothing_can_be_sent') }}</p>
                        @else
                            <p class="k-look__note">{{ translate('the_words_of_the_template_are_kept_at_whatsapp_here_stands_what_it_is_filled_with') }}</p>
                        @endif
                    </x-k.look>
                </x-slot:side>
            </x-k.bench>
        </form>
    </div>
@endsection
