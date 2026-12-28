@if(getActiveAIProviderConfigCache())
    <span class="k-own__writes-left" id="ai-remaining-count">{{ translate('generates_left') }}: <b id="count">{{ $aiRemainingCount ?? 0 }}</b></span>
    <x-k.button variant="ghost" icon="sparkles" data-toggle="modal" data-target="#aiAssistantModal" data-action="main">{{ translate('begin_from_a_picture_or_a_word') }}</x-k.button>
@endif
