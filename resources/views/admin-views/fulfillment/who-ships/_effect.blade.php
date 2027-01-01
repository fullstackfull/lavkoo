{{-- Made-up parcels with who ships them now and who would. Expects $effect; what is different stands first. --}}
<ul class="k-effect">
    @foreach ($effect as $one)
        <li @class(['is-another' => $one['isAnother']])>
            <p>{{ $one['sample'] }}</p>
            <dl>
                <div><dt>{{ translate('now') }}</dt><dd>{{ $one['before'] }}</dd></div>
                <div><dt>{{ translate('afterwards') }}</dt><dd>{{ $one['after'] }}</dd></div>
            </dl>
            <small>{{ translate($one['isAnother'] ? 'it_would_change' : 'nothing_changes_for_it') }}</small>
        </li>
    @endforeach
</ul>
