{{-- What the admin, vendor and customer invoices are dressed in. Needs $direction. --}}
@php
    $start = $direction === 'rtl' ? 'right' : 'left';
    $end = $direction === 'rtl' ? 'left' : 'right';
@endphp
<style>
    * { margin: 0; padding: 0; line-height: 1.45; font-family: tajawal, 'Tajawal', sans-serif; color: #4F6B60; }
    body { font-size: 10px; }
    .main-content { width: 595px; margin: 0 auto; padding: 0 20px 20px; }
    img { max-width: 100%; }
    .logo { height: 42px; width: auto; }

    .text-left { text-align: {{ $start }} !important; }
    .text-right, table th.text-right { text-align: {{ $end }} !important; }
    .text-center { text-align: center; }
    .text-nowrap { white-space: nowrap; }
    .ml-auto { margin-{{ $start }}: auto !important; }

    .text-dark, h1, h2, h3, h4, h5, h6 { color: #0B2E22 !important; }
    .text-success { color: #1E5B4C !important; }
    .text-danger { color: #A3392B !important; }
    strong, h1, h2, h3, h4, h5, h6, .fw-semibold { font-weight: bold !important; }
    .fw-normal, .fw-medium { font-weight: normal !important; }
    h1, .fs-20 { font-size: 22px !important; color: #053522 !important; }
    h5, .fs-11 { font-size: 11.5px !important; }
    h6, p, td, .fs-10 { font-size: 10px !important; }

    .invoice-head td { vertical-align: middle; }
    .invoice-amount { font-size: 17px !important; color: #053522 !important; }
    .border-dashed-top { border-top: 1px solid #C9A77E; }
    .border { border: 1px solid #E4E2D3; }
    .border-bottom { border-bottom: 1px solid #E4E2D3; }
    .border-left { border-left: 1px solid #E4E2D3; }
    .border-right { border-right: 1px solid #E4E2D3; }
    .table { width: 100%; border-collapse: collapse; }
    .table thead th { background-color: #053522; color: #F7F4EA !important; font-weight: bold !important; font-size: 10.5px !important; }
    .invoice-items tbody td { border-bottom: 1px solid #E4E2D3; }
    .invoice-total { background-color: #F7F4EA; }
    .invoice-total h5 { font-size: 13px !important; color: #053522 !important; }
    .vertical-align-top { vertical-align: top; }
    .note { background-color: #F7F4EA; color: #0B2E22; padding: 6px 8px; }

    .m-0 { margin: 0; }
    .mb-2 { margin-bottom: 8px; }
    .mb-3 { margin-bottom: 16px; }
    .mt-3 { margin-top: 10px; }
    .p-0 { padding: 0; }
    .p-1 { padding: 4px; }
    .p-2 { padding: 8px; }
    .pt-1 { padding-top: 3px; }
    .pt-2 { padding-top: 8px; }
    .pb-1 { padding-bottom: 3px; }
    .pb-2 { padding-bottom: 8px; }
    .px-2 { padding-left: 8px; padding-right: 8px; }
    .w-100 { width: 100% !important; }
    td, th { word-break: break-word; }
    tr, .invoice-end-note { page-break-inside: avoid; }
</style>
