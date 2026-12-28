{{-- What something is called and what it says, a line each; what is not known is left out. --}}
@use('App\Services\Notification\LetterLook')
@props(['facts'])
<table {{ LetterLook::table() }}>
    @foreach (array_filter($facts, static fn (mixed $fact): bool => trim((string) $fact) !== '') as $name => $fact)
        <tr>
            <th scope="row" {{ LetterLook::of(part: 'line-name') }}>{{ $name }}</th>
            <td {{ LetterLook::of(part: 'line-says') }}><span dir="{{ preg_match('/^\+?[\d\s-]+$/', (string) $fact) ? 'ltr' : 'auto' }}">{{ $fact }}</span></td>
        </tr>
    @endforeach
</table>
