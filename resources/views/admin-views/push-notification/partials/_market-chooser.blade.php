{{--
    Which market's wording is being written (I1-03). Shown only where a market may have wording of its own: storefronts on and the
    override column migrated. The list is the employee's own markets, so a restricted employee is offered theirs and nobody else's.
--}}
@if(!empty($marketChoices))
    <div class="col-auto">
        <form action="{{ route('admin.push-notification.index') }}" method="get"
              class="d-flex align-items-center gap-2 flex-wrap">
            <input type="hidden" name="type" value="{{ request('type') ?: 'customer' }}">
            <label for="market-wording" class="form-label mb-0 text-capitalize">
                {{ translate('wording_for') }}
            </label>
            <select name="market" id="market-wording" class="form-control w-auto"
                    onchange="this.form.submit()">
                <option value="">{{ translate('all_markets_platform_default') }}</option>
                @foreach($marketChoices as $choice)
                    <option value="{{ $choice }}" {{ ($market ?? null) === $choice ? 'selected' : '' }}>
                        {{ $choice }}
                    </option>
                @endforeach
            </select>
        </form>
    </div>
@endif
