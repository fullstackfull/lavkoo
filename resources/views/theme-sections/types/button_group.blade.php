<div class="lk-buttons lk-items is-{{ $s['arrangement'] }} is-{{ $s['size'] }}">
    @foreach ($rawBlocks as $button)
        <a class="ml-btn is-{{ $button['settings']['style'] ?? 'primary' }}" href="{{ ($button['settings']['link'] ?? '') ?: '#' }}">{{ $button['settings']['title'] }}</a>
    @endforeach
</div>
