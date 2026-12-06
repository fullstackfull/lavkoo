{{-- The same probe screen StaffLayoutTest uses, in a directory that holds ONLY this file.

     That directory is the whole point. `tests/Support/staff-layout-views/` holds this screen AND a stand-in for
     `layouts/admin/app.blade.php`, prepended so the stand-in wins over the real layout -- which is right for
     measuring figures and is why the real layout had never been compiled. Prepending THIS directory instead gives
     the probe screen and nothing else, so the layout that renders around it is the panel's own. --}}
@extends('layouts.admin.app')
@section('content')
[screen orders={{ $ordersTheScreenRead }} products={{ $productsTheScreenRead }}]
@endsection
