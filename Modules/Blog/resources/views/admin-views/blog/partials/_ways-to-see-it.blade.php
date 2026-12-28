{{-- The same article on paper, on a phone and across the page of the shop. The paper is where it is written; the other two follow every key. --}}
<div class="k-segments k-manu__ways" role="group" data-k-segments aria-label="{{ translate('how_you_look_at_the_article') }}">
    <button type="button" data-k-proof="paper" aria-pressed="true"><x-k.icon name="edit" :size="16" /><span>{{ translate('on_paper') }}</span></button>
    <button type="button" data-k-proof="phone" aria-pressed="false"><x-k.icon name="smartphone" :size="16" /><span>{{ translate('on_a_phone') }}</span></button>
    <button type="button" data-k-proof="wide" aria-pressed="false"><x-k.icon name="desktop" :size="16" /><span>{{ translate('on_a_computer') }}</span></button>
</div>
@if(getActiveAIProviderConfigCache())
    <button type="button" class="k-btn k-btn--quiet" data-bs-toggle="modal" data-bs-target="#aiAssistantModalBlog" data-action="main"><x-k.icon name="sparkles" :size="17" /><span>{{ translate('AI_Assistant') }}</span></button>
@endif
