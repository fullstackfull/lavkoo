{{--
    Which market's template is being written (I1-03). Shown only where a market may have a template of its own: storefronts on and the
    override column migrated. The list is the employee's own markets, so a restricted employee is offered theirs and nobody else's.
--}}
@if(!empty($marketChoices))
    <form action="{{ route('admin.system-setup.email-templates.view', [$template['user_type'], $template['template_name']]) }}"
          method="get" class="d-flex align-items-center gap-2 flex-wrap">
        <label for="market-template" class="form-label mb-0 text-capitalize">{{ translate('wording_for') }}</label>
        <select name="market" id="market-template" class="form-control w-auto" onchange="this.form.submit()">
            <option value="">{{ translate('all_markets_platform_default') }}</option>
            @foreach($marketChoices as $choice)
                <option value="{{ $choice }}" {{ ($market ?? null) === $choice ? 'selected' : '' }}>{{ $choice }}</option>
            @endforeach
        </select>
    </form>
@endif
