{{-- What the channel documents and what is built, so that nobody is told something works that does not. The notes are the connector's own words.
     Expects $matrix (ChannelConnector::capabilityMatrix()), $labels. --}}
<x-k.part :title="translate('what_is_built_and_what_is_not')" :lead="translate('what_is_built_and_what_is_not_help')">
    <div class="k-builts">
        @foreach ($matrix as $feature => $entry)
            <details @class(['is-built' => $entry['built'], 'is-unwritten' => ! $entry['documented']])>
                <summary>
                    <i aria-hidden="true"></i><b>{{ $labels->connectorFeature($feature) }}</b>
                    <small>{{ translate('documented_by_the_channel') }}: {{ $entry['documented'] ? translate('yes') : translate('no_not_documented') }}</small>
                    <small>{{ translate('built_here') }}: {{ $entry['built'] ? translate('yes') : translate('not_built') }}</small>
                </summary>
                <p dir="auto">{{ $entry['note'] }}</p>
            </details>
        @endforeach
    </div>
</x-k.part>
