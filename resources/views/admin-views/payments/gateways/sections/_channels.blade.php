@if ($assignments === [])
    @include('admin-views.payments.gateways.sections._no-markets')
@else
    <form action="{{ route('admin.payments.gateways.save', ['gateway' => $gateway->key, 'section' => 'channels']) }}" method="post" class="k-pane k-sheet" data-k-save-bar>
        @csrf
        <x-k.part :title="translate('gateway_section_channels')" :lead="translate('only_the_ways_this_gateway_really_carries_out_are_here')">
            <div class="k-pay-rows">
                @foreach ($assignments as $key => $tie)
                    <fieldset class="k-pay-row k-pay-row--chips">
                        @include('admin-views.payments.gateways.sections._tie')
                        <div class="k-pay-chips" role="group" aria-label="{{ translate('where_it_is_shown') }}">
                            <span>{{ translate('where_it_is_shown') }}</span>
                            <input type="hidden" name="rows[{{ $key }}][channels][]" value="">
                            @foreach (\App\Enums\Payments\PaymentChannel::cases() as $channel)
                                <label class="k-chipchoice"><input class="visually-hidden" type="checkbox" name="rows[{{ $key }}][channels][]" value="{{ $channel->value }}" @checked(in_array($channel->value, $tie['channels'], true))><span>{{ \App\Services\Payments\Panel\WordsOfPaying::channel($channel->value) }}</span></label>
                            @endforeach
                        </div>
                        <div class="k-pay-chips" role="group" aria-label="{{ translate('ways_it_takes') }}">
                            <span>{{ translate('ways_it_takes') }}</span>
                            <input type="hidden" name="rows[{{ $key }}][methods][]" value="">
                            @foreach ($gateway->methods as $method)
                                <label class="k-chipchoice"><input class="visually-hidden" type="checkbox" name="rows[{{ $key }}][methods][]" value="{{ $method->value }}" @checked(in_array($method->value, $tie['methods'], true)) @disabled(isset($whyNotOpen[$key][$method->value]) && !in_array($method->value, $tie['methods'], true))><span>{{ \App\Services\Payments\Panel\WordsOfPaying::way($method->value) }}</span></label>
                            @endforeach
                        </div>
                        @foreach ($whyNotOpen[$key] as $method => $why)<p class="k-pay-quiet"><b>{{ \App\Services\Payments\Panel\WordsOfPaying::way($method) }}</b>: {{ $why }}</p>@endforeach
                    </fieldset>
                @endforeach
            </div>
            @if (in_array(\App\Enums\Payments\PaymentMethodKind::HOSTED_PAGE, $gateway->methods, true))<p class="k-pay-quiet">{{ count($gateway->methods) > 1 ? translate('the_page_of_the_provider_may_still_show_a_way_you_leave_out_here') : translate('the_provider_chooses_the_ways_to_pay_inside_its_own_page') }}</p>@endif
        </x-k.part>
        @include('admin-views.payments.gateways._keep')
    </form>
@endif
