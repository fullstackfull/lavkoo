@use('App\Services\Storefront\StorefrontLifecycle')
@if ($canChangeTheLifecycle)
    @if ($state === StorefrontLifecycle::DRAFT)
        @if ($unmet === [])
            <details class="k-deed" open><summary><x-k.icon name="shield-check" :size="19" />{{ translate('mark_ready') }}</summary>
                <form method="POST" action="{{ route('admin.storefronts.ready', $country) }}">@csrf
                    <input type="hidden" name="_step" value="ready-{{ $country }}">
                    <x-k.field :label="translate('why_it_is_ready')" :for="'ready-' . $country . '-reason'" required>
                        <input class="form-control" id="ready-{{ $country }}-reason" name="reason" required maxlength="191" value="{{ $typed('ready', 'reason') }}">
                    </x-k.field>
                    <x-k.second-approver action="store_switch" :words="false" />
                    <x-k.button type="submit" variant="primary">{{ translate('mark_ready') }}</x-k.button>
                </form>
            </details>
        @else
            <p class="k-inside__plain">{{ translate('a_storefront_can_be_marked_ready_when_everything_above_is_met') }}</p>
        @endif
    @elseif ($state === StorefrontLifecycle::READY)
        <details class="k-deed" open><summary><x-k.icon name="unlock" :size="19" />{{ translate('activate_storefront') }}</summary>
            <form method="POST" action="{{ route('admin.storefronts.activate', $country) }}">@csrf
                <input type="hidden" name="_step" value="activate-{{ $country }}">
                <x-k.field :label="translate('where_the_approval_is_written_down')" :for="'activate-' . $country . '-reference'" required>
                    <input class="form-control" id="activate-{{ $country }}-reference" name="reference" required maxlength="191" value="{{ $typed('activate', 'reference') }}">
                </x-k.field>
                <x-k.field :label="translate('why_it_is_activated')" :for="'activate-' . $country . '-reason'" required>
                    <input class="form-control" id="activate-{{ $country }}-reason" name="reason" required maxlength="191" value="{{ $typed('activate', 'reason') }}">
                </x-k.field>
                <x-k.second-approver action="store_switch" :words="false" />
                <x-k.button type="submit" variant="primary">{{ translate('activate_storefront') }}</x-k.button>
            </form>
        </details>
    @elseif ($state === StorefrontLifecycle::PAUSED)
        <details class="k-deed" @if (!$wasSent('pause')) open @endif><summary><x-k.icon name="play" :size="19" />{{ translate('resume_selling') }}</summary>
            <form method="POST" action="{{ route('admin.storefronts.resume', $country) }}">@csrf
                <input type="hidden" name="_step" value="resume-{{ $country }}">
                <x-k.field :label="translate('why_it_sells_again')" :for="'resume-' . $country . '-reason'" required>
                    <input class="form-control" id="resume-{{ $country }}-reason" name="reason" required maxlength="191" value="{{ $typed('resume', 'reason') }}">
                </x-k.field>
                <x-k.second-approver action="store_switch" :words="false" />
                <x-k.button type="submit" variant="primary">{{ translate('resume_selling') }}</x-k.button>
            </form>
        </details>
    @endif

    @if (in_array($state, [StorefrontLifecycle::ACTIVE, StorefrontLifecycle::PAUSED], true))
        <details class="k-deed" @if ($wasSent('pause')) open @endif><summary><x-k.icon name="pause" :size="19" />{{ $state === StorefrontLifecycle::PAUSED ? translate('change_how_it_is_stopped') : translate('pause_storefront') }}</summary>
            <form method="POST" action="{{ route('admin.storefronts.pause', $country) }}">@csrf
                <input type="hidden" name="_step" value="pause-{{ $country }}">
                <x-k.field :label="translate('how_it_is_stopped')" :for="'pause-' . $country . '-mode'">
                    <select class="form-select" id="pause-{{ $country }}-mode" name="mode" required>
                        @foreach ($modesOfThisStorefront as $mode)
                            <option value="{{ $mode }}" @selected($typed('pause', 'mode') === $mode)>{{ translate('storefront_stop_mode_' . $mode) }}</option>
                        @endforeach
                    </select>
                </x-k.field>
                <x-k.field :label="translate('what_its_customers_are_told')" :for="'pause-' . $country . '-message'">
                    <textarea class="form-control" id="pause-{{ $country }}-message" name="message" rows="2" maxlength="500">{{ $typed('pause', 'message') }}</textarea>
                </x-k.field>
                <x-k.field :label="translate('the_stop_is_expected_to_end') . ' (UTC)'" :for="'pause-' . $country . '-until'">
                    <label class="k-day k-day--field"><b class="k-day__said">{{ translate('no_end_is_known_yet') }}</b><x-k.icon name="calendar" :size="16" /><input type="datetime-local" id="pause-{{ $country }}-until" name="until" value="{{ str_replace(' ', 'T', (string) $typed('pause', 'until')) }}" aria-label="{{ translate('the_stop_is_expected_to_end') }}"></label>
                </x-k.field>
                <x-k.field :label="translate('why_it_is_stopped')" :for="'pause-' . $country . '-reason'" required>
                    <input class="form-control" id="pause-{{ $country }}-reason" name="reason" required maxlength="191" value="{{ $typed('pause', 'reason') }}">
                </x-k.field>
                <x-k.second-approver action="store_switch" :words="false" />
                <x-k.button type="submit" variant="danger">{{ $state === StorefrontLifecycle::PAUSED ? translate('change_how_it_is_stopped') : translate('pause_storefront') }}</x-k.button>
            </form>
        </details>
    @endif
@endif
