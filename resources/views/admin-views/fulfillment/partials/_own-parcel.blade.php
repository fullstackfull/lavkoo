{{-- What was decided for a parcel of the shop's own goods, and what comes after its booking. Expects $fulfillment. --}}
@php
    use App\Enums\Fulfillment\ConditionOfReturnedGoods;
    use App\Enums\Fulfillment\FulfillmentStatus;
    use App\Enums\Fulfillment\ParcelJob;
    use App\Enums\Fulfillment\StateOfAnAsk;
    use App\Enums\Fulfillment\StepOfAParcel;
    use App\Models\CarrierParcel;
    use App\Models\CarrierParcelStep;
    use App\Models\EntrustedParcel;
    use App\Services\Fulfillment\Centre\LogisticsRight;
    use App\Services\Fulfillment\Centre\LogisticsRights;
    use App\Services\Fulfillment\Centre\NeedsOfAnAccount;
    use App\Services\Fulfillment\Centre\PageOfTheRules;
    use App\Services\Fulfillment\Centre\WishesOfAParcel;
    use App\Services\Fulfillment\Depots\CarrierDesks;
    use App\Services\Fulfillment\OwnGoods\StepsOfAParcel;
    use App\Services\Fulfillment\OwnGoods\WhoGoesForIt;
    use App\Services\Fulfillment\Providers\Aramex\AramexAccount;
    use App\Services\Fulfillment\Providers\Flextock\FlextockConnector;

    $decided = \App\Services\Fulfillment\OwnGoods\CarrierParcelSchema::ready() ? CarrierParcel::where('provider_fulfillment_id', $fulfillment->id)->first() : null;
@endphp
@if ($decided)
    @php
        $mayReadCosts = app(LogisticsRights::class)->mayReadCosts(country: $fulfillment->order?->storefront_country);
        $wishes = app(LogisticsRights::class)->may(right: LogisticsRight::Book, country: $fulfillment->order?->storefront_country) ? app(WishesOfAParcel::class)->of($decided) : [];
        $asksSteps = app(CarrierDesks::class)->of($fulfillment->provider, CarrierDesks::accountKeyOf($fulfillment))->asks_steps;
        $steps = CarrierParcelStep::with('returnedUnits')->where('provider_fulfillment_id', $fulfillment->id)->latest('id')->get();
        $withCustomer = in_array($fulfillment->status, [FulfillmentStatus::Delivered, FulfillmentStatus::PartiallyDelivered], true) ? app(StepsOfAParcel::class)->stillOut($fulfillment) : collect();
        $waitsForPickup = in_array($fulfillment->status, [FulfillmentStatus::Submitted, FulfillmentStatus::Processing, FulfillmentStatus::NeedsAttention], true);
        $hasPickup = $steps->contains(static fn (CarrierParcelStep $step): bool => $step->kind === StepOfAParcel::Pickup && $step->state === StateOfAnAsk::Done);
        $kinds = match (true) {
            !$asksSteps => [],
            $withCustomer->isNotEmpty() => [StepOfAParcel::BringBack, StepOfAParcel::Exchange],
            $waitsForPickup => [$hasPickup ? StepOfAParcel::PickupChange : StepOfAParcel::Pickup],
            default => [],
        };
        $hoursMissing = $fulfillment->provider === AramexAccount::CODE && in_array(StepOfAParcel::Pickup, $kinds, true)
            ? NeedsOfAnAccount::hoursMissingAt(app(CarrierDesks::class)->account($fulfillment->provider, CarrierDesks::accountKeyOf($fulfillment)), (string) $decided->leaves_from) : [];
        if ($asksSteps && in_array($fulfillment->status, [FulfillmentStatus::Delivered, FulfillmentStatus::PartiallyDelivered], true) && app(StepsOfAParcel::class)->isTakenHere($fulfillment, StepOfAParcel::CollectCash)) {
            $kinds[] = StepOfAParcel::CollectCash;
        }
        $reasons = [];
        foreach ($kinds as $kind) {
            $reasons[$kind->value] = rescue(static fn (): array => app(StepsOfAParcel::class)->reasonsFor($fulfillment, $kind), [], report: false);
        }
        $theirs = $fulfillment->provider === FlextockConnector::CODE ? EntrustedParcel::ofShipment($fulfillment->id) : null;
        $codeIsMissing = $theirs?->state === EntrustedParcel::MADE && $theirs->remote_code === null;
        $mayChooseWhoGoes = $asksSteps && $withCustomer->isNotEmpty() && app(WhoGoesForIt::class)->mayBeChosen();
        $chosenByHand = $mayChooseWhoGoes ? collect([StepOfAParcel::BringBack, StepOfAParcel::Exchange])->map(static fn (StepOfAParcel $kind) => app(StepsOfAParcel::class)->whoWasChosen($fulfillment, $kind))->filter() : collect();
        $mayChooseWhoGoes = $mayChooseWhoGoes && app(LogisticsRights::class)->may(right: LogisticsRight::Return, country: $fulfillment->order?->storefront_country);
        $companies = $mayChooseWhoGoes || $chosenByHand->isNotEmpty() ? app(PageOfTheRules::class)->accounts() : [];
        $batches = $waitsForPickup || $fulfillment->status === FulfillmentStatus::Pending ? app(\App\Services\Fulfillment\Stock\NearestExpiryFirst::class)->of($fulfillment) : collect();
        $titles = \App\Models\CarrierParcelUnit::where('provider_fulfillment_id', $fulfillment->id)->pluck('title', 'order_detail_id');
    @endphp
    <section>
        <h2 class="k-title">{{ translate('what_was_decided_for_it') }}</h2>
        <x-k.facts lines :items="[
            [translate('service'), $decided->service !== '' ? $decided->service : null],
            [translate('company_that_drives'), $decided->carrier_name !== '' ? $decided->carrier_name : null],
            [translate('decided_by'), $decided->reason],
            [translate($decided->price_is_estimate ? 'price_expected' : 'price'), $decided->price === null || !$mayReadCosts ? null : amountWithCode((float) $decided->price, (string) $decided->price_currency)],
            [translate('promised_for'), $decided->promised_on ? dateForItsReaders($decided->promised_on, 'j M Y') : null],
            [translate('number_it_is_booked_under'), $decided->booking_reference],
        ]" />
        @if ($decided->replaces_fulfillment_id)<p><a href="{{ route('admin.fulfillment-providers.fulfillments.show', $decided->replaces_fulfillment_id) }}">{{ translate('it_goes_out_instead_of_this_parcel') }}</a></p>@endif

        @if ($wishes !== [])
            <details class="k-dock__anyway" @if ($errors->hasAny(array_keys($wishes))) open @endif><summary>{{ translate('tell_the_company_about_this_parcel') }}</summary>
                <form method="POST" action="{{ route('admin.fulfillment-providers.fulfillments.wishes', $fulfillment->id) }}" class="k-sheet">@csrf
                    <p class="k-note">{{ translate('it_goes_with_the_booking_and_no_company_is_asked_now') }}</p>
                    <div class="k-fields">@include('admin-views.fulfillment.partials._wishes', ['said' => $wishes, 'id' => 'k-wish'])</div>
                    <button class="k-btn k-btn--secondary" type="submit">{{ translate('save') }}</button>
                </form></details>
        @endif

        @if ($batches->isNotEmpty())
            <h3 class="k-title">{{ translate('take_these_batches_first') }}</h3>
            @foreach ($batches as $row)
                <p><bdi>{{ $titles[$row['line']->orderLineId] ?? '#' . $row['line']->orderLineId }}</bdi> — @foreach ($row['take'] as $batch)<bdi class="k-num" dir="ltr">{{ $batch['batch'] }} ×{{ $batch['units'] }}</bdi> <span class="k-note">{{ translate('expires') }} {{ dateForItsReaders(\Illuminate\Support\Carbon::parse($batch['expires']), 'j M Y') }}</span>@if (!$loop->last), @endif @endforeach
                    @if ($row['without_a_batch'] > 0)<x-k.badge>{{ translate('without_a_batch') }} <span class="k-num" dir="ltr">×{{ $row['without_a_batch'] }}</span></x-k.badge>@endif</p>
            @endforeach
        @endif

        @if ($codeIsMissing)<p class="k-note">{{ translate('flextock_code_is_needed') }} <a href="{{ route('admin.fulfillment-providers.who-ships.booked', [$fulfillment->provider, CarrierDesks::accountKeyOf($fulfillment)]) }}">{{ translate('orders_whose_code_is_missing') }}</a></p>@endif
        @if ($hoursMissing !== [])
            <p class="k-note">{{ translate('write_the_hours_of_the_place_to_ask_for_the_courier') }} @if ($hoursMissing){{ translate('what_is_not_written_there') }}: {{ collect($hoursMissing)->map(static fn (string $hour): string => translate('place_' . $hour))->implode('، ') }}.@endif
                <a href="{{ route('admin.fulfillment-providers.who-ships.needs', [$fulfillment->provider, CarrierDesks::accountKeyOf($fulfillment)]) }}">{{ translate('what_it_needs_from_us') }}</a></p>
        @endif
        @foreach ($chosenByHand as $way)
            @php $named = $way->choice['account'] . '|' . $way->choice['service']; @endphp
            <p><b>{{ translate($way->job->labelKey()) }}</b>: <bdi>{{ $companies[$named] ?? $way->choice['account'] }}</bdi>. <span class="k-note">{{ strtr(translate('chosen_by_hand_by'), [':name' => \App\Models\Admin::query()->whereKey($way->chosen_by)->value('name') ?? translate('nobody_by_name')]) }}@if ($way->choice_why) — <bdi>{{ $way->choice_why }}</bdi>@endif</span></p>
        @endforeach
        @if ($mayChooseWhoGoes)
            <details class="k-dock__anyway" @if ($errors->hasAny(['company', 'why'])) open @endif><summary>{{ translate('choose_by_hand_who_brings_it_back') }}</summary>
                <form method="POST" action="{{ route('admin.fulfillment-providers.fulfillments.back-with', $fulfillment->id) }}" class="k-sheet">@csrf
                    <p class="k-note">{{ translate('your_choice_comes_before_the_rules_and_nobody_is_asked_now') }}</p>
                    <div class="k-fields">
                        <x-k.field :label="translate('return_or_exchange')" for="k-back-kind"><select class="form-select" id="k-back-kind" name="kind">@foreach ([StepOfAParcel::BringBack, StepOfAParcel::Exchange] as $kind)<option value="{{ $kind->value }}" @selected(old('kind') === $kind->value)>{{ translate(ParcelJob::from($kind->value)->labelKey()) }}</option>@endforeach</select></x-k.field>
                        <x-k.field :label="translate('who_brings_it_back')" for="k-back-with" :error="$errors->first('company')"><select class="form-select" id="k-back-with" name="company"><option value="">{{ translate('nobody_the_rules_choose') }}</option>@foreach ($companies as $value => $label)<option value="{{ $value }}" @selected(old('company') === $value)>{{ $label }}</option>@endforeach</select></x-k.field>
                        <x-k.field :label="translate('reason')" for="k-back-why" :error="$errors->first('why')" :hint="translate('needed_when_you_name_a_company')"><input class="form-control" id="k-back-why" name="why" maxlength="500" value="{{ old('why') }}"></x-k.field>
                    </div>
                    <x-k.step-up id="k-back-step-up" action="stock_release" :words="false" />
                    <button class="k-btn k-btn--secondary" type="submit">{{ translate('save') }}</button>
                </form></details>
        @endif
        @foreach ($kinds as $kind)
            <details class="k-dock__anyway"><summary>{{ translate($kind->labelKey()) }}</summary>
                <form method="POST" action="{{ route('admin.fulfillment-providers.steps.ask', $fulfillment->id) }}" class="k-sheet">@csrf
                    <input type="hidden" name="kind" value="{{ $kind->value }}"><input type="hidden" name="form" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <div class="k-fields">@if ($kind->bringsGoodsBack())
                        @foreach ($withCustomer as $line => $unit)<x-k.field :label="$unit->title" :for="$kind->value . '-' . $line"><input class="form-control" type="number" min="0" max="{{ $unit->left }}" id="{{ $kind->value }}-{{ $line }}" name="units[{{ $line }}]" value="{{ $unit->left }}"></x-k.field>@endforeach
                    @endif
                    @if ($kind === StepOfAParcel::CollectCash)<x-k.field :label="translate('cash_to_collect') . ' (' . $fulfillment->currency . ')'" :for="$kind->value . '-cash'" required><input class="form-control" type="number" min="0" step="any" id="{{ $kind->value }}-cash" name="cash" required></x-k.field>@endif
                    @if ($reasons[$kind->value] !== [])<x-k.field :label="translate('reason')" :for="$kind->value . '-reason'"><select class="form-select" id="{{ $kind->value }}-reason" name="reason">@foreach ($reasons[$kind->value] as $reason)<option value="{{ $reason }}">{{ translate('why_it_comes_back_' . strtolower($reason)) }}</option>@endforeach</select></x-k.field>@endif
                    <x-k.field :label="translate('wanted_for_the_day')" :for="$kind->value . '-day'"><input class="form-control" type="date" id="{{ $kind->value }}-day" name="wanted_on" min="{{ today()->format('Y-m-d') }}"></x-k.field>
                    <x-k.field :label="translate('note')" :for="$kind->value . '-note'"><input class="form-control" id="{{ $kind->value }}-note" name="note" maxlength="500"></x-k.field>
                    <x-k.field :label="translate('its_number_if_arranged_there_already')" :for="$kind->value . '-number'" :hint="translate('with_a_number_the_company_is_not_asked')"><input class="form-control" id="{{ $kind->value }}-number" name="number_there" maxlength="120" dir="ltr"></x-k.field></div>
                    <x-k.step-up :id="'step-' . $kind->value" action="stock_release" :words="false" />
                    <button class="k-btn k-btn--secondary" type="submit">{{ translate($kind->labelKey()) }}</button>
                </form></details>
        @endforeach

        @foreach ($steps as $step)
            <article>
                <p><b>{{ translate($step->kind->labelKey()) }}</b> <x-k.badge :tone="match ($step->state) { StateOfAnAsk::Done => 'success', StateOfAnAsk::Unknown => 'warning', default => 'neutral' }">{{ translate($step->state->labelKey()) }}</x-k.badge>
                    @if ($step->external_key) <bdi class="k-num" dir="ltr">{{ $step->external_key }}</bdi>@endif <span class="k-note">{{ dateForItsReaders($step->happened_at ?? $step->created_at, 'j M, h:i A') }}</span></p>
                @if ($step->cash > 0)<p class="k-note">{{ amountWithCode($step->cash, (string) $fulfillment->currency) }}</p>@endif
                @if ($step->note)<p class="k-note"><bdi>{{ $step->note }}</bdi></p>@endif
                @if ($step->settled_at === null)
                    <details class="k-dock__anyway"><summary>{{ translate('say_what_became_of_it') }}</summary>
                        <form method="POST" action="{{ route('admin.fulfillment-providers.steps.settle', [$fulfillment->id, $step->id]) }}" class="k-sheet">@csrf
                            <div class="k-fields"><x-k.field :label="translate('what_does_its_page_show')" :for="'done-' . $step->id"><select class="form-select" id="done-{{ $step->id }}" name="was_done"><option value="1">{{ translate('it_was_made_there') }}</option><option value="0">{{ translate('it_was_not_made_there') }}</option></select></x-k.field>
                            <x-k.field :label="translate('its_number_there')" :for="'there-' . $step->id"><input class="form-control" id="there-{{ $step->id }}" name="number_there" maxlength="120" dir="ltr"></x-k.field>
                            <x-k.field :label="translate('what_did_you_look_at')" :for="'checked-' . $step->id" required><input class="form-control" id="checked-{{ $step->id }}" name="checked" maxlength="500" required></x-k.field></div>
                            <x-k.step-up :id="'settle-' . $step->id" action="stock_release" :words="false" />
                            <button class="k-btn k-btn--secondary" type="submit">{{ translate('save') }}</button>
                        </form></details>
                @elseif ($step->kind->bringsGoodsBack() && $step->state === StateOfAnAsk::Done)
                    @foreach ($step->units ?? [] as $line => $quantity)
                        @php $seen = $step->returnedUnits->where('order_detail_id', $line); @endphp
                        <p><bdi>{{ $titles[$line] ?? '#' . $line }}</bdi> <span class="k-num" dir="ltr">×{{ $quantity }}</span> — @forelse ($seen as $unit){{ translate($unit->condition->labelKey()) }} <span class="k-num" dir="ltr">×{{ $unit->quantity }}</span>@if (!$loop->last), @endif @empty{{ translate('waits_until_somebody_looked_at_it') }}@endforelse</p>
                        @if ($seen->isEmpty())
                            <details class="k-dock__anyway"><summary>{{ translate('it_came_back_look_at_it') }}</summary>
                                <form method="POST" action="{{ route('admin.fulfillment-providers.steps.look', [$fulfillment->id, $step->id]) }}" class="k-sheet">@csrf
                                    <input type="hidden" name="line" value="{{ $line }}">
                                    <div class="k-fields">@foreach (ConditionOfReturnedGoods::cases() as $condition)<x-k.field :label="translate($condition->labelKey())" :for="'seen-' . $step->id . '-' . $line . '-' . $condition->value"><input class="form-control" type="number" min="0" max="{{ $quantity }}" value="0" id="seen-{{ $step->id }}-{{ $line }}-{{ $condition->value }}" name="seen[{{ $condition->value }}]"></x-k.field>@endforeach</div>
                                    <p class="k-note">{{ translate('only_sealed_units_go_on_sale_again') }}</p>
                                    <button class="k-btn k-btn--secondary" type="submit">{{ translate('save') }}</button>
                                </form></details>
                        @endif
                    @endforeach
                @endif
            </article>
        @endforeach
    </section>
@endif
