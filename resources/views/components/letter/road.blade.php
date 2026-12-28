{{-- The way of what a letter is about. $stations are its names in order, $reached how many of them it has passed: the way behind is solid, the one ahead is dots. --}}
@use('App\Services\Notification\LetterLook')
@props(['stations', 'reached' => 1])
@php($share = intdiv(100, count($stations)) . '%')
<table {{ LetterLook::table(part: 'road') }}>
    <tr>
        @foreach ($stations as $station)
            @php($isReached = $loop->iteration <= $reached)
            <td width="{{ $share }}" align="center" {{ LetterLook::of(part: 'road-line') }}>
                <table {{ LetterLook::table() }}>
                    <tr>
                        <td width="50%" valign="middle" {{ LetterLook::of(part: 'road-line') }}><div {{ LetterLook::of(part: $loop->first ? 'road-none' : ($isReached ? 'road-behind' : 'road-ahead')) }}>&nbsp;</div></td>
                        <td width="22" align="center" {{ LetterLook::of(part: 'road-line') }}><div {{ LetterLook::of(part: $isReached ? 'road-reached' : 'road-next') }}>&nbsp;</div></td>
                        <td width="50%" valign="middle" {{ LetterLook::of(part: 'road-line') }}><div {{ LetterLook::of(part: $loop->last ? 'road-none' : ($loop->iteration < $reached ? 'road-behind' : 'road-ahead')) }}>&nbsp;</div></td>
                    </tr>
                </table>
            </td>
        @endforeach
    </tr>
    <tr>
        @foreach ($stations as $station)
            <td width="{{ $share }}" align="center" {{ LetterLook::of(part: $loop->iteration <= $reached ? 'road-here' : 'road-there') }}>{{ $station }}</td>
        @endforeach
    </tr>
</table>
