@use('App\Services\Notification\LetterLook')
<table {{ LetterLook::table() }}>
    <tr>
        <td {{ LetterLook::of(part: 'body') }}>{{ $slot }}</td>
    </tr>
</table>
