@php
    use App\Services\Theme\Scenes;

    preg_match_all("/^\s+'([a-z-]+)'\s*=> '</m", (string) file_get_contents(resource_path('views/components/k/icon.blade.php')), $drawn);
@endphp
<ul class="k-scenes">
    @foreach (Scenes::names() as $scene)
        <li><button type="button" data-k-copies='&lt;x-k.scene name="{{ $scene }}" :height="96" />'><x-k.scene :name="$scene" :height="84" /><code dir="ltr">{{ $scene }}</code></button></li>
    @endforeach
</ul>
<ul class="k-icons">
    @foreach (array_unique($drawn[1]) as $icon)
        <li><button type="button" data-k-copies='&lt;x-k.icon name="{{ $icon }}" />'><x-k.icon :name="$icon" :size="22" /><code dir="ltr">{{ $icon }}</code></button></li>
    @endforeach
</ul>
