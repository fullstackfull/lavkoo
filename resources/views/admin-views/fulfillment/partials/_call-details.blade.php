{{-- What was sent and what came back, for whoever has to look into it. Expects $log. --}}
<dl dir="ltr">
    <div><dt>{{ $log->operation }}</dt><dd>{{ $log->method }} {{ $log->url }}</dd></div>
    <div><dt>HTTP</dt><dd>{{ $log->response_status ?? '—' }}@if ($log->error_class), {{ class_basename($log->error_class) }}@endif</dd></div>
    @if ($log->response_summary)<div><dt>{{ translate('response') }}</dt><dd>{{ \Illuminate\Support\Str::limit($log->response_summary, 400) }}</dd></div>@endif
    <div><dt>ID</dt><dd>{{ $log->correlation_id }}</dd></div>
</dl>
