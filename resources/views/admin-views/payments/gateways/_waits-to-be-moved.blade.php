{{-- What was tied and reaches no customer yet, because its gateway still runs there the way it did before. $waiting lists them. --}}
@if ($waiting !== [])
    <div class="k-pay-warn">
        <x-k.icon name="alert" :size="20" />
        <div>
            <p>{{ translate('these_still_run_on_their_old_settings_so_nothing_of_this_counts_until_they_are_moved') }}</p>
            <ul class="k-pay-moves">
                @foreach ($waiting as $one)
                    <li><x-k.flag :market="$one['market']" :size="24" /><span>{{ sideBySide([\App\Services\Payments\NameOfAGateway::shown(key: $one['gateway']), $markets[$one['market']]->name]) }}</span><a href="{{ route('admin.payments.gateways.move', $one) }}">{{ translate('look_at_moving_it') }}</a></li>
                @endforeach
            </ul>
        </div>
    </div>
@endif
