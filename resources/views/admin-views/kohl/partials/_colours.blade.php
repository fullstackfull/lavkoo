@php
    $pans = [
        translate('ink_and_ground') => ['--p-primary' => translate('what_is_pressed'), '--p-canvas' => translate('ground_of_the_page'), '--p-surface' => translate('pane_of_glass'), '--p-text' => translate('writing'), '--p-muted' => translate('quiet_writing')],
        translate('light_and_powder') => ['--p-accent' => translate('gold'), '--p-sand' => translate('sand'), '--p-rose' => translate('rose'), '--p-sage' => translate('sage'), '--p-em' => translate('emerald')],
        translate('how_it_stands') => ['--p-ok' => translate('good'), '--p-warn' => translate('look_here'), '--p-bad' => translate('something_is_wrong'), '--p-info' => translate('good_to_know'), '--p-fall' => translate('it_fell')],
        translate('drawings') => ['--p-chart-1' => '1', '--p-chart-2' => '2', '--p-chart-3' => '3', '--p-chart-4' => '4', '--p-chart-5' => '5', '--p-chart-6' => '6'],
    ];
@endphp
<div class="k-pans">
    @foreach ($pans as $family => $tones)
        <section>
            <h3>{{ $family }}</h3>
            <ul>
                @foreach ($tones as $token => $name)
                    <li>
                        <button type="button" class="k-pan" style="--k-tone: var({{ $token }})" data-k-copies="var({{ $token }})">
                            <i aria-hidden="true"></i><b>{{ $name }}</b><code dir="ltr">{{ $token }}</code>
                        </button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
</div>
<div class="k-writing">
    <p class="k-writing__large" lang="ar" dir="rtl">الجمال يبدأ بلمسة</p>
    <p class="k-writing__figure k-num" dir="ltr">24,540</p>
    <p class="k-writing__small">Tajawal, Montserrat</p>
</div>
