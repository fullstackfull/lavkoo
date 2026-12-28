{{-- The two limits of the server beside what is needed, so that one sees why a file cannot be sent. --}}
<h2>{{ translate('what_the_server_must_allow') }}</h2>
@foreach (['upload_max_filesize' => [$conditionOne, 'size_of_one_file'], 'post_max_size' => [$conditionTwo, 'size_of_one_sending']] as $setting => [$isEnough, $itsName])
    <p @class(['is-short' => !$isEnough])>
        <x-k.icon :name="$isEnough ? 'check-circle' : 'close-circle'" :size="22" />
        <span><b>{{ translate($itsName) }}</b><small>{{ translate('at_least') }}: <bdi dir="ltr">{{ $needed }} MB</bdi>. {{ translate('now') }}: <bdi dir="ltr">{{ ini_get($setting) }}B</bdi></small></span>
        <code dir="ltr">{{ $setting }}</code>
    </p>
@endforeach
@unless ($conditionOne && $conditionTwo)
    <p class="k-update__why">{{ translate('no_file_can_be_sent_until_the_server_allows_both_whoever_runs_the_server_sets_them') }}</p>
@endunless
