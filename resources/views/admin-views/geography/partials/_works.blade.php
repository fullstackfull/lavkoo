{{-- What was asked for: how far it is, and what it would change where a person decides. Expects $works and $mayImport. --}}
@php
    $tones = ['waiting' => 'info', 'building' => 'info', 'installing' => 'info', 'looked' => 'warning', 'finished' => 'success', 'failed' => 'danger', 'stopped' => 'neutral'];
@endphp
<ul class="k-world__works">
    @foreach ($works as $work)
        @php($isOpen = in_array($work->state, ['waiting', 'building', 'installing'], true))
        <li>
            <div class="k-world__said">
                <h3>{{ translate('directory_work_' . $work->kind) }}@if (count($work->countries) === 1) <bdi>{{ $work->countries[0] }}</bdi>@endif @if (isset($work->about['called'])) <bdi>{{ $work->about['called'] }}</bdi>@endif</h3>
                <p><x-k.badge :tone="$tones[$work->state]">{{ translate('directory_state_' . $work->state) }}</x-k.badge>
                    @if ($work->state === 'building')<span>{{ translate('countries_written') }}: <b class="k-num">{{ $work->done }}</b></span>@endif
                    @if ($work->state !== 'building' && $work->out_of > 1)<span>{{ translate('countries_done') }}: <b class="k-num">{{ $work->done }}</b> {{ translate('of') }} <b class="k-num">{{ $work->out_of }}</b></span>@endif
                    <span>{{ $work->asked_by_name ?? translate('places_by_itself') }}</span><time>{{ dateForItsReaders(date: $work->finished_at ?? $work->heard_at ?? $work->created_at, format: 'j F Y, H:i') }}</time></p>
                @if ($work->state === 'installing' && $work->out_of > 1)<i class="k-world__bar" style="--k-part: {{ round($work->done / $work->out_of * 100, 1) }}" aria-hidden="true"></i>@endif
                @if (str_starts_with((string) $work->problem, 'some_countries_wait'))<p class="k-world__trouble">{{ translate('some_countries_wait') }} <bdi>{{ \Illuminate\Support\Str::after($work->problem, ': ') }}</bdi></p>@elseif ($work->problem)<p class="k-world__trouble">{{ translate('the_work_did_not_finish') }}</p>@endif
                @foreach ($work->waiting->take(12) as $country)
                    <x-k.facts :items="[[translate('country'), $country->country_code], [translate('places_new'), number_format($country->counts['new'] ?? 0)], [translate('places_changed'), number_format($country->counts['changed'] ?? 0)], [translate('places_same'), number_format($country->counts['same'] ?? 0)], [translate('places_no_longer_named'), number_format($country->counts['missing'] ?? 0)], [translate('places_set_apart'), number_format(array_sum((array) ($country->counts['set_apart'] ?? [])))]]" />
                    @if ($country->problem)<p class="k-world__trouble">{{ translate('country_waits_' . (preg_match('/^[a-z_]+$/', $country->problem) ? $country->problem : 'fault')) }}</p>@endif
                    @if ((array) ($country->counts['set_apart'] ?? []) !== [])<p class="k-note">@foreach ((array) $country->counts['set_apart'] as $problem => $many)<span>{{ translate('place_problem_' . $problem) }}: <b class="k-num">{{ number_format($many) }}</b></span>@unless ($loop->last), @endunless @endforeach</p>@endif
                @endforeach
            </div>
            @if ($mayImport)
                <div class="k-world__say">
                    @if ($work->state === 'looked')<form method="POST" action="{{ route('admin.geography.import.decide', $work->id) }}" data-k-asks="{{ translate('publish_the_country_sure') }}">@csrf<input type="hidden" name="decision" value="approve"><x-k.button type="submit" variant="primary" icon="check">{{ translate('publish_it') }}</x-k.button></form>@endif
                    @if ($isOpen || $work->state === 'looked')<form method="POST" action="{{ route('admin.geography.import.decide', $work->id) }}" data-k-asks="{{ translate('stop_the_work_sure') }}">@csrf<input type="hidden" name="decision" value="stop"><x-k.button type="submit" variant="ghost">{{ translate('stop_it') }}</x-k.button></form>@endif
                    @if (in_array($work->state, ['failed', 'stopped'], true))<form method="POST" action="{{ route('admin.geography.import.decide', $work->id) }}">@csrf<input type="hidden" name="decision" value="resume"><x-k.button type="submit" icon="refresh">{{ translate('go_on_with_it') }}</x-k.button></form>@endif
                </div>
            @endif
        </li>
    @endforeach
</ul>
