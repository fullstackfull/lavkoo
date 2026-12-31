{{-- The platform and a shop as two rings: linked where the shop pays its part, apart where the platform pays alone. Pass $shop (the percent it is asked for) and $linked. --}}
<div class="k-bond {{ $linked ? 'is-linked' : '' }}">
    <span class="k-bond__one"><b class="k-num">{{ percentInFigures(figure: $linked ? 100 - $shop : 100) }}</b><small>{{ translate('platform') }}</small></span>
    <span class="k-bond__two"><b class="k-num">{{ percentInFigures(figure: $linked ? $shop + 0 : 0) }}</b><small>{{ translate('shop') }}</small></span>
</div>
