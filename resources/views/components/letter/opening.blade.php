{{-- The head of a letter: the one thing it is about stands in the light, and under it what happened. $image is a picture the shop chose instead of ours; $under stands beneath the heading. --}}
@use('App\Services\Notification\LetterBrand')
@use('App\Services\Notification\LetterLook')
@props(['scene', 'ground' => 'niche', 'image' => null, 'number' => null, 'under' => null])
<table {{ LetterLook::table() }}>
    <tr>
        <td align="center" valign="bottom" height="212" bgcolor="#052a1c" class="lk-mail-stage" style="{{ LetterLook::style(part: 'stage') }}background-image:url('{{ LetterBrand::ground(name: $ground) }}');">
            <img id="view-mail-icon" src="{{ $image ?: LetterBrand::scene(name: $scene) }}" height="146" alt="" style="display:block;width:auto;height:146px;max-width:260px;margin:0 auto;object-fit:contain;border:0;">
        </td>
    </tr>
    <tr>
        <td align="center" bgcolor="#052a1c" {{ LetterLook::of(part: 'said') }}>
            <h1 dir="auto" {{ LetterLook::of(part: 'title', also: 'view-mail-title') }}>{{ $slot }}</h1>
            @if ($number)
                <p {{ LetterLook::of(part: 'number') }}>{{ $number }}</p>
            @endif
            {{ $under }}
        </td>
    </tr>
</table>
