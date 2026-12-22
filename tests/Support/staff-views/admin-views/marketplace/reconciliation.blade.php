{{-- Test-only stand-in: the checks the reconciliation ran. --}}
@foreach ($results as $result)[check:{{ $result['key'] }}]@endforeach
