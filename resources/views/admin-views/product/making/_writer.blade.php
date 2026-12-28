@if(getActiveAIProviderConfigCache())
    <x-k.button variant="ghost" icon="sparkles" data-bs-toggle="modal" data-bs-target="#aiAssistantModal" data-action="main">{{ translate('begin_from_a_picture_or_a_word') }}</x-k.button>
@endif
