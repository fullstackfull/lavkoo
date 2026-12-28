{{--
    Which market's template is being written (I1-03). Shown only where a market may have a template of its own: storefronts on and the
    override column migrated. The list is the employee's own markets, so a restricted employee is offered theirs and nobody else's.
--}}
@if(!empty($marketChoices))
    <form action="{{ route('admin.system-setup.email-templates.view', [$template['user_type'], $template['template_name']]) }}" method="get" class="k-post__market">
        <label for="market-template">{{ translate('wording_for') }}</label>
        <select name="market" id="market-template" class="form-control" onchange="this.form.submit()">
            <option value="">{{ translate('all_markets_platform_default') }}</option>
            @foreach($marketChoices as $choice)
                <option value="{{ $choice }}" {{ ($market ?? null) === $choice ? 'selected' : '' }}>{{ \App\Services\Storefront\StorefrontChoice::nameOf($choice) }}</option>
            @endforeach
        </select>
    </form>
@endif
