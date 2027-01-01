@use('App\Services\Odoo\Taxes\TaxWords')
@if ($suggestions)
    <ul class="k-tax-said">
        @foreach ($suggestions as $suggestion)
            <li>
                <b>@if ($suggestion['suggestion']){{ translate('tax_suggested') }}: {{ TaxWords::say('tax_seat_' . $suggestion['suggestion']) }}@else{{ translate('tax_found_in_the_law') }}@endif</b>
                @if ($suggestion['when'])<span>{{ TaxWords::say('tax_when_' . $suggestion['when']) }}</span>@endif
                @if ($suggestion['sale_kind'])<span>{{ TaxWords::say('tax_part_' . $suggestion['sale_kind']) }}</span>@endif
                <p lang="en"><bdi>{{ $suggestion['words'] }}</bdi></p>
                <small><a href="{{ $suggestion['url'] }}" target="_blank" rel="noopener noreferrer"><bdi lang="en">{{ $suggestion['title'] }}</bdi></a> <span dir="ltr">{{ $suggestion['seen_on'] }}</span> {{ TaxWords::say('tax_reading_' . $suggestion['reading']) }}</small>
            </li>
        @endforeach
    </ul>
@else
    <p class="k-tax__note">{{ translate('tax_nothing_was_found_about_this') }}</p>
@endif
