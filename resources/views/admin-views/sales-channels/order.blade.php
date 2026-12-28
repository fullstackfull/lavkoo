@extends('layouts.admin.app')

@section('title', translate('order') . ' ' . $mapping->external_order_id)

@section('content')
    @use('App\Enums\Fulfillment\ProviderCode')
    @use('App\Enums\SalesChannels\ChannelOrderStatus')
    @use('App\Services\Storefront\StorefrontChoice')
    @php
        $mode = $mapping->fulfillmentMode();
        $currency = $mapping->currency;
        $trackingHref = $mapping->tracking_url && preg_match('#^https?://#i', $mapping->tracking_url) === 1 ? $mapping->tracking_url : null;
        $canLink = $mapping->shipment_link_state !== 'linked' && $mapping->order_id === null && !$mode->isFulfilledByChannel() && $mode->value !== 'unknown';
        $canNotify = $mapping->shipment_link_state === 'linked' && filled($mapping->tracking_number);
        $linkBag = $errors->getBag('link_shipment');
        $unlinkBag = $errors->getBag('unlink_shipment');
        $said = static fn ($date): ?string => $date ? dateForItsReaders(date: $date, format: 'j F Y, H:i') : null;
        $isLinked = $mapping->shipment_link_state === 'linked';
        $isDelivered = $mapping->delivered_at || $mapping->status === ChannelOrderStatus::Delivered->value;
        $current = $decisions->firstWhere('is_current', true);
        $country = $destination['country'] ?? null;
        $place = collect([$destination['city'] ?? null, $country && strlen($country) === 2 ? StorefrontChoice::nameOf(country: $country) : $country])->filter()->implode(', ');
    @endphp
    <x-k.area name="channels" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('order') . ' ' . $mapping->external_order_id" :back="route('admin.sales-channels.orders.index')" :back-label="translate('Unified_Orders')">
            <x-slot:actions>
                @if ($account)<x-k.button icon="plug" :href="route('admin.sales-channels.accounts.show', $account)">{{ $account->name }}</x-k.button>@endif
            </x-slot:actions>
        </x-k.page-header>

        <ol class="k-strand k-strand--whole">
            <li class="is-done"><i aria-hidden="true"></i><b>{{ translate('purchased') }}</b><small>{{ $said($mapping->purchased_at) ?? translate('unknown_value') }}</small></li>
            <li @class(['is-asking' => $mapping->review_reason, 'is-done' => ! $mapping->review_reason && $current])><i aria-hidden="true"></i><b>{{ $current ? $labels->routingAction($current->action) : translate('not_decided_yet') }}</b>
                <small>@if ($mapping->review_reason)@include('admin-views.sales-channels.partials._reason', ['reason' => $mapping->review_reason]) @else{{ $mapping->execution_policy ? $labels->executionPolicy($mapping->execution_policy) : translate('not_handled_yet') }}@endif</small></li>
            <li @class(['is-done' => $isLinked, 'is-asking' => in_array($mapping->shipment_link_state, ['needs_review', 'conflict'], true)])><i aria-hidden="true"></i><b>{{ translate('shipment') }}</b>
                <small>{{ $mapping->shipment_link_state === null ? translate('not_decided_yet') : $labels->shipmentLinkState($mapping->shipment_link_state) }}</small></li>
            <li @class(['is-done' => $mapping->shipped_at || $isDelivered])><i aria-hidden="true"></i><b>{{ translate('shipped') }}</b>@if ($mapping->shipped_at)<small>{{ $said($mapping->shipped_at) }}</small>@endif</li>
            @if ($mapping->cancelled_at)
                <li class="is-cut"><i aria-hidden="true"></i><b>{{ translate('cancelled') }}</b><small>{{ $said($mapping->cancelled_at) }}</small></li>
            @else
                <li @class(['is-done' => $isDelivered])><i aria-hidden="true"></i><b>{{ translate('delivered') }}</b>@if ($mapping->delivered_at)<small>{{ $said($mapping->delivered_at) }}</small>@endif</li>
            @endif
        </ol>

        <div class="k-thisorder">
            <div>
                <section class="k-billet" aria-labelledby="order-lines">
                    <h2 id="order-lines">{{ translate('order_lines') }}</h2>
                    <ul>
                        @forelse ($mapping->lines as $line)
                            @php($product = $line->product_id === null ? null : $products->get($line->product_id))
                            <li>
                                <b class="k-billet__many k-num">{{ $line->quantity }}</b>
                                <div>
                                    <h3><bdi>{{ $line->title ?: $line->external_line_id }}</bdi></h3>
                                    <p>@if ($line->sku){{ translate('SKU') }}: <bdi>{{ $line->sku }}</bdi> @endif @if ($line->barcode)<span>{{ translate('barcode') }}: <bdi>{{ $line->barcode }}</bdi></span>@endif <span>{{ translate('line') }}: <bdi>{{ $line->external_line_id }}</bdi></span></p>
                                    <p class="k-billet__ours">
                                        @if ($product)
                                            {{ translate('our_product') }}: <bdi>{{ $product->name }}</bdi> <span class="k-num">#{{ $product->id }}</span>@if ($product->code) <span><bdi>{{ $product->code }}</bdi></span>@endif
                                        @elseif ($line->product_id !== null){{ translate('our_product') }}: <span class="k-num">#{{ $line->product_id }}</span>
                                        @else
                                            <span class="is-loose">{{ translate('not_linked') }}</span>
                                            <a href="{{ route('admin.sales-channels.products.index', ['account' => $mapping->account_id, 'q' => $line->sku ?: $line->barcode]) }}">{{ translate('find_the_listing') }}</a>
                                        @endif
                                    </p>
                                    @if ($line->provider || $line->inventory_location_id)
                                        <p>@if ($line->provider)<span>{{ translate('provider') }}: {{ ProviderCode::tryFrom($line->provider)?->label() ?? $line->provider }}</span>@endif @if ($line->inventory_location_id)<span>{{ translate('stock_location') }}: <bdi>{{ $locations->get($line->inventory_location_id) ?? '#' . $line->inventory_location_id }}</bdi></span>@endif</p>
                                    @endif
                                    @if ($line->quantity_cancelled > 0)<p class="is-back">{{ translate('cancelled') }}: {{ $line->quantity_cancelled }}</p>@endif
                                    @if ($line->quantity_returned > 0)<p class="is-back">{{ translate('returned') }}: {{ $line->quantity_returned }}</p>@endif
                                    @if ($line->refunded_total !== null && (float) $line->refunded_total > 0)<p class="is-back">{{ translate('refunded') }}: @include('admin-views.sales-channels.partials._money', ['amount' => $line->refunded_total, 'currency' => $currency])</p>@endif
                                </div>
                                <div class="k-billet__sum">
                                    @include('admin-views.sales-channels.partials._money', ['amount' => $line->line_total, 'currency' => $currency])
                                    <small>{{ translate('unit_price') }}: @include('admin-views.sales-channels.partials._money', ['amount' => $line->unit_price, 'currency' => $currency])</small>
                                </div>
                            </li>
                        @empty
                            <li class="is-none">{{ translate('no_lines_recorded') }}</li>
                        @endforelse
                    </ul>
                    <dl>
                        <div><dt>{{ translate('items_total') }}</dt><dd>@include('admin-views.sales-channels.partials._money', ['amount' => $mapping->items_total, 'currency' => $currency])</dd></div>
                        <div><dt>{{ translate('discount') }}</dt><dd>@include('admin-views.sales-channels.partials._money', ['amount' => $mapping->discount_total, 'currency' => $currency])</dd></div>
                        <div><dt>{{ translate('shipping') }}</dt><dd>@include('admin-views.sales-channels.partials._money', ['amount' => $mapping->shipping_total, 'currency' => $currency])</dd></div>
                        <div><dt>{{ translate('tax') }}</dt><dd>@include('admin-views.sales-channels.partials._money', ['amount' => $mapping->tax_total, 'currency' => $currency])</dd></div>
                        <div class="is-whole"><dt>{{ translate('total') }}</dt><dd>@include('admin-views.sales-channels.partials._money', ['amount' => $mapping->order_total, 'currency' => $currency])</dd></div>
                        <div><dt>{{ translate('prices_include_tax') }}</dt>
                            <dd>@if ($mapping->prices_include_tax === null)@include('admin-views.sales-channels.partials._missing', ['label' => translate('unknown_value')])@else{{ $mapping->prices_include_tax ? translate('yes') : translate('no') }}@endif</dd></div>
                    </dl>
                </section>

                @if ($returns['items'] !== [])
                    <x-k.area name="costs" script />
                    <section class="k-costs k-orderpart" id="returned-units">
                        <h2>{{ translate('returned_units') }}</h2>
                        <p>{{ translate('return_decisions_help') }}</p>
                        @foreach ($returns['items'] as $item)
                            @include('admin-views.operational-costs.partials._return-decision', ['line' => $item['line'], 'standing' => $item['standing'], 'locations' => $returns['locations'], 'canDecide' => $returns['canDecide']])
                        @endforeach
                    </section>
                @endif

                <section class="k-orderpart">
                    <h2>{{ translate('routing_decisions') }}</h2>
                    @if ($decisions->isNotEmpty())
                        <x-k.story>
                            @foreach ($decisions as $decision)
                                @include('admin-views.sales-channels.partials._decision')
                            @endforeach
                        </x-k.story>
                    @else
                        <p>{{ translate('nothing_has_been_decided_for_this_order') }}</p>
                    @endif
                    <form method="POST" action="{{ route('admin.sales-channels.orders.route', $mapping) }}" class="k-orderpart__again">@csrf
                        <x-k.button type="submit" icon="refresh">{{ translate('decide_again_now') }}</x-k.button>
                        <p>{{ translate('decide_again_help') }}</p>
                    </form>
                </section>
            </div>

            <div>
                <section class="k-orderpart k-parceltag">
                    <h2>{{ translate('shipment') }}</h2>
                    @if ($isLinked || $mapping->shipment_reference || $mapping->tracking_number)
                        <x-k.facts lines>
                            @if ($isLinked && $mapping->provider)<div><dt>{{ translate('provider') }}</dt><dd>{{ ProviderCode::tryFrom($mapping->provider)?->label() ?? $mapping->provider }}</dd></div>@endif
                            @if ($mapping->shipment_reference)<div><dt>{{ translate('shipment_reference') }}</dt><dd><bdi>{{ $mapping->shipment_reference }}</bdi></dd></div>@endif
                            @if ($trackingHref || $mapping->tracking_number)<div><dt>{{ translate('tracking_number') }}</dt>
                                <dd>@if ($trackingHref)<a href="{{ $trackingHref }}" target="_blank" rel="noopener noreferrer"><bdi>{{ $mapping->tracking_number ?? $trackingHref }}</bdi></a>@else<bdi>{{ $mapping->tracking_number }}</bdi>@endif</dd></div>@endif
                            @if ($mapping->carrier)<div><dt>{{ translate('carrier') }}</dt><dd><bdi>{{ $mapping->carrier }}</bdi></dd></div>@endif
                            @if ($mapping->shipment_status)<div><dt>{{ translate('shipment_status') }}</dt><dd><bdi>{{ $mapping->shipment_status }}</bdi></dd></div>@endif
                            @if ($mapping->shipment_checked_at)<div><dt>{{ translate('checked') }}</dt><dd>{{ $said($mapping->shipment_checked_at) }}</dd></div>@endif
                            <div><dt>{{ translate('channel_told') }}</dt><dd>@if (! empty($notified['tracking'])){{ translate('yes') }}: <bdi>{{ $notified['tracking'] }}</bdi>@else{{ translate('not_yet') }}@endif</dd></div>
                        </x-k.facts>
                    @endif
                    @if (! empty($notifyError['error']))<x-k.word tone="danger">{{ $labels->channelReason('channel_notify_error') }}: <bdi>{{ $notifyError['error'] }}</bdi></x-k.word>@endif

                    @if ($canNotify)
                        <form method="POST" action="{{ route('admin.sales-channels.orders.notify', $mapping) }}">@csrf
                            @if ($writeState->sendsForReal())
                                <label class="k-tickline"><input class="form-check-input" type="checkbox" name="confirm_live" value="1"><span>{{ translate('confirm_that_this_is_sent_for_real') }}</span></label>
                                @if ($errors->getBag('notify')->has('confirm_live'))<p class="k-field__error" role="alert">{{ $errors->getBag('notify')->first('confirm_live') }}</p>@endif
                            @elseif ($writeState->isRehearsal())
                                <p>{{ translate('rehearsal_only_nothing_is_sent') }}</p>
                            @endif
                            <x-k.button type="submit" variant="primary" icon="send">{{ translate('tell_the_channel_about_this_shipment') }}</x-k.button>
                        </form>
                    @endif

                    @if ($canUnlink)
                        <details @if ($unlinkBag->any()) open @endif>
                            <summary>{{ translate('unlink_shipment') }}</summary>
                            <form method="POST" action="{{ route('admin.sales-channels.orders.unlink-shipment', $mapping) }}" data-k-asks="{{ translate('unlink_shipment_confirm') }}">@csrf
                                <x-k.field :label="translate('reason')" for="unlink-reason" required :error="$unlinkBag->first('reason') ?: null">
                                    <textarea class="form-control" id="unlink-reason" name="reason" rows="2" minlength="5" maxlength="255" required>{{ $unlinkBag->any() ? old('reason') : '' }}</textarea>
                                </x-k.field>
                                <x-k.button type="submit" icon="unlink">{{ translate('unlink_shipment') }}</x-k.button>
                            </form>
                        </details>
                    @endif

                    @if ($canLink)
                        <form method="POST" action="{{ route('admin.sales-channels.orders.link-shipment', $mapping) }}">@csrf
                            <p>{{ translate('link_shipment_help') }}</p>
                            <x-k.field :label="translate('provider')" for="link-provider" required :error="$linkBag->first('provider') ?: null">
                                <select class="form-select" id="link-provider" name="provider" required>
                                    @foreach ($providers as $provider)
                                        <option value="{{ $provider->value }}" @selected(old('provider') === $provider->value)>{{ $provider->label() }}</option>
                                    @endforeach
                                </select>
                            </x-k.field>
                            <x-k.field :label="translate('shipment_reference')" for="link-reference" required :error="$linkBag->first('reference') ?: null">
                                <input class="form-control" id="link-reference" name="reference" maxlength="120" required value="{{ $linkBag->any() ? old('reference') : '' }}">
                            </x-k.field>
                            <x-k.field :label="translate('tracking_number_optional')" for="link-tracking" :error="$linkBag->first('tracking_number') ?: null">
                                <input class="form-control" id="link-tracking" name="tracking_number" maxlength="120" value="{{ $linkBag->any() ? old('tracking_number') : '' }}">
                            </x-k.field>
                            <x-k.field :label="translate('carrier_optional')" for="link-carrier" :error="$linkBag->first('carrier') ?: null">
                                <input class="form-control" id="link-carrier" name="carrier" maxlength="120" value="{{ $linkBag->any() ? old('carrier') : '' }}">
                            </x-k.field>
                            <x-k.button type="submit" variant="primary" icon="link">{{ translate('link_shipment') }}</x-k.button>
                        </form>
                    @endif

                    @unless ($canLink || $canUnlink)
                        <x-k.word>
                            @if ($mapping->order_id !== null){{ translate('shipment_link_refused_application_fulfils') }}
                            @elseif ($mode->isFulfilledByChannel()){{ translate('shipment_link_refused_channel_ships') }}
                            @else{{ translate('shipment_link_refused_mode_unknown') }}@endif
                        </x-k.word>
                    @endunless
                </section>

                @if ($showDispatch)
                    <section class="k-orderpart">
                        <h2>{{ translate('dispatch_card_title') }}</h2>
                        @if ($dispatch)
                            <p><x-k.badge :tone="$dispatch->state === 'accepted' ? 'success' : (in_array($dispatch->state, ['blocked', 'failed'], true) ? 'warning' : 'neutral')">{{ $labels->dispatchState($dispatch->state) }}</x-k.badge> @if ($dispatch->reason_code){{ $labels->dispatchReason($dispatch->reason_code) }}@endif</p>
                            <x-k.facts lines>
                                <div><dt>{{ translate('dispatch_attempts') }}</dt><dd class="k-num">{{ $dispatch->attempts }}</dd></div>
                                @if ($dispatch->next_attempt_at)<div><dt>{{ translate('dispatch_next_attempt') }}</dt><dd>{{ $said($dispatch->next_attempt_at) }}</dd></div>@endif
                                @if ($dispatch->buyer_data_purged_at)<div><dt>{{ translate('dispatch_buyer_data_removed') }}</dt><dd>{{ $said($dispatch->buyer_data_purged_at) }}</dd></div>@endif
                            </x-k.facts>
                        @else
                            <p>{{ translate('dispatch_not_started') }}</p>
                        @endif
                        @if ($mapping->order_id === null)
                            @if ($dispatchBlockers !== [])
                                <h3>{{ translate('dispatch_blocked_by') }}</h3>
                                <ul class="k-stops">@foreach ($dispatchBlockers as $blocker)<li>{{ $labels->dispatchReason($blocker) }}</li>@endforeach</ul>
                            @else
                                <form method="POST" action="{{ route('admin.sales-channels.orders.dispatch', $mapping) }}" data-k-asks="{{ translate('dispatch_now_confirm') }}">@csrf
                                    <x-k.button type="submit" variant="primary" icon="truck">{{ translate('dispatch_now') }}</x-k.button>
                                </form>
                            @endif
                        @endif
                        <p class="k-underword">{{ translate('dispatch_card_help') }}</p>
                    </section>
                @endif

                <section class="k-orderpart">
                    <h2>{{ translate('order_facts') }}</h2>
                    <x-k.facts lines>
                        <div><dt>{{ translate('status') }}</dt><dd>{{ translate($mapping->orderStatus()->labelKey()) }}@if ($mapping->external_status) <button type="button" class="k-help" data-k-tip="{{ translate('at_the_channel') }}: {{ $mapping->external_status }}" aria-label="{{ translate('at_the_channel') }}: {{ $mapping->external_status }}">?</button>@endif</dd></div>
                        @if ($mapping->external_package_id !== '')<div><dt>{{ translate('package') }}</dt><dd><bdi>{{ $mapping->external_package_id }}</bdi></dd></div>@endif
                        <div><dt>{{ translate('fulfillment_mode') }}</dt><dd>{{ translate($mode->labelKey()) }}@if ($mapping->fulfillment_channel_raw) <small dir="ltr">{{ $mapping->fulfillment_channel_raw }}</small>@endif
                            @if ($mode->value === 'unknown')<small>{{ $labels->orderReason('unknown_fulfillment_mode') }}</small>@endif</dd></div>
                        <div><dt>{{ translate('handling') }}</dt><dd>{{ $mapping->execution_policy ? $labels->executionPolicy($mapping->execution_policy) : translate('not_handled_yet') }}
                            @if ($mapping->review_reason)<small>@include('admin-views.sales-channels.partials._reason', ['reason' => $mapping->review_reason])</small>@endif</dd></div>
                        <div><dt>{{ translate('cash_on_delivery') }}</dt><dd>@if ($cod === null)@include('admin-views.sales-channels.partials._missing', ['label' => translate('unknown_value')])@else{{ $cod ? translate('yes') : translate('no') }}@endif</dd></div>
                        @if ($place !== '')<div><dt>{{ translate('destination') }}</dt><dd><bdi>{{ $place }}</bdi></dd></div>@endif
                        @if ($mapping->external_updated_at)<div><dt>{{ translate('last_changed_at_the_channel') }}</dt><dd>{{ $said($mapping->external_updated_at) }}</dd></div>@endif
                        @if ($mapping->last_synced_at)<div><dt>{{ translate('last_synced') }}</dt><dd>{{ $said($mapping->last_synced_at) }}</dd></div>@endif
                        @if ($mapping->order_id !== null)
                            <div><dt>{{ translate('internal_order') }}</dt><dd class="k-num">#{{ $mapping->order_id }}</dd></div>
                        @endif
                    </x-k.facts>
                    <p class="k-underword">{{ translate('no_buyer_personal_data_is_stored') }}</p>
                </section>
            </div>
        </div>
    </div>
@endsection
