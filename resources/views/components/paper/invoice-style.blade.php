{{-- mPDF reads a class of a line of text under one other class and no deeper, gives a block inside a cell no size of its own, and lays a span of its own around every Arabic word: hence spans, .deed before each, and no rule for the bare span.
    What the invoice and the credit note are dressed in: black on white paper with fine lines, so that it copies, stamps and prints on any machine. $sheet, such as A4, sets the size of the paper; without it the sheet of the document it lies in stays. --}}
@props(['sheet' => null])
@php
    $isRightToLeft = (session('direction') ?? 'ltr') === 'rtl';
    $start = $isRightToLeft ? 'right' : 'left';
    $end = $isRightToLeft ? 'left' : 'right';
@endphp
@once
<style>
    @if ($sheet)
    @page { sheet-size: {{ $sheet }}; margin: 17mm 17mm 24mm; margin-header: 9mm; margin-footer: 9mm; header: html_again; footer: html_deed; }
    @page :first { header: _blank; }
    @page note { sheet-size: {{ $sheet }}; margin: 17mm 17mm 24mm; margin-header: 9mm; margin-footer: 9mm; header: _blank; footer: html_deed; }
    @endif
    .deed, .deed td, .deed th, .deed div { font-family: tajawal, 'Tajawal', sans-serif; color: #16211C; line-height: 1.45; font-size: 9pt; }
    .deed table { width: 100%; border-collapse: collapse; }
    .deed td, .deed th { padding: 0; text-align: {{ $start }}; vertical-align: top; font-weight: normal; border: 0; }
    .deed td.is-end, .deed th.is-end { text-align: {{ $end }}; }
    .deed td.is-middle, .deed th.is-middle { text-align: center; }
    .deed .deed-quiet { color: #5C6A63; }
    .deed .deed-strong { font-weight: bold; }

    .deed .deed-mark { font-size: 17pt; font-weight: bold; line-height: 1.2; }
    .deed .deed-title { font-size: 25pt; line-height: 1.1; color: #053522; }
    .deed .deed-number { font-size: 11pt; font-weight: bold; }
    .deed .deed-value { font-size: 9.5pt; font-weight: bold; }
    .deed .deed-sum { font-size: 14pt; font-weight: bold; color: #053522; }

    .deed .deed-strip { margin-top: 9mm; }
    .deed .deed-strip td { border-top: 0.35mm solid #16211C; border-bottom: 0.15mm solid #9AA39E; padding: 3mm 0 2.6mm; }

    .deed .deed-parties { margin-top: 6.5mm; }
    .deed .deed-parties td { padding-{{ $end }}: 7mm; }
    .deed .deed-parties td.is-last { padding-{{ $end }}: 0; }

    .deed .deed-goods { margin-top: 8mm; }
    .deed .deed-goods th { border-bottom: 0.35mm solid #16211C; padding: 0 1.5mm 2mm; color: #5C6A63; }
    .deed .deed-goods td { border-bottom: 0.15mm solid #C9CFCB; padding: 2.7mm 1.5mm 2.5mm; }
    .deed .deed-goods tr { page-break-inside: avoid; }

    .deed .deed-close { margin-top: 5mm; page-break-inside: avoid; }
    .deed .deed-sums td { padding: 1.05mm 1.5mm; vertical-align: middle; }
    .deed .deed-sums .deed-total td { border-top: 0.35mm solid #16211C; border-bottom: 0.35mm solid #16211C; padding-top: 2.8mm; padding-bottom: 2.4mm; font-weight: bold; }
    .deed .deed-stamp { margin-top: 7mm; }
    .deed .deed-stamp td { border: 0.2mm dashed #9AA39E; height: 25mm; padding: 2mm 3mm; color: #5C6A63; }

    .deed .deed-thanks { margin-top: 5mm; border-top: 0.15mm solid #9AA39E; padding-top: 2.5mm; page-break-inside: avoid; }
    .deed-again { font-family: tajawal; font-size: 8pt; color: #5C6A63; border-bottom: 0.15mm solid #9AA39E; padding-bottom: 1.5mm; }
</style>
@endonce
