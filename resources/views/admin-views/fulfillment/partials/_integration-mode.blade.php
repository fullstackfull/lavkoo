{{-- Whether this installation speaks to the carriers at all: said in one line over every page of theirs. --}}
@php use App\Enums\Fulfillment\IntegrationMode; @endphp
<p @class(['k-can', 'is-quiet' => $integrationMode === IntegrationMode::ReadOnly, 'is-on' => $integrationMode === IntegrationMode::Live]) role="note">
    <x-k.icon :name="match ($integrationMode) { IntegrationMode::Live => 'bolt', IntegrationMode::ReadOnly => 'eye', default => 'unlink' }" :size="19" />
    <span><b>{{ translate($integrationMode->labelKey()) }}</b><small>{{ translate('integration_mode_help_' . $integrationMode->value) }}</small></span>
</p>
