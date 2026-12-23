@extends('finance.layout')

@section('title', $invoice->invoice_no)

@section('content')
<div class="row">
  <div>
    <h1>{{ $tenant->legal_name ?? $tenant->name }}</h1>
    <div>{{ $invoice->school->name_en }}</div>
    @if ($tenant->trn)<div>TRN: {{ $tenant->trn }}</div>@endif
  </div>
  <div class="ar">
    <h1>{{ $invoice->school->name_ar ?? $invoice->school->name_en }}</h1>
    @if ($tenant->trn)<div>الرقم الضريبي: {{ $tenant->trn }}</div>@endif
  </div>
</div>

<div class="row" style="margin-top:24px">
  <div>
    <h1>{{ $tenant->trn ? 'Tax Invoice' : 'Invoice' }}</h1>
    <div>No. <strong>{{ $invoice->invoice_no }}</strong></div>
    <div>Issued {{ $invoice->issue_date->format('d M Y') }} · Due {{ $invoice->due_date->format('d M Y') }}</div>
    @if ($invoice->installment_label)<div class="muted">{{ $invoice->installment_label }}</div>@endif
    @if ($invoice->status === 'VOID')<div><strong>VOID</strong>: {{ $invoice->void_reason }}</div>@endif
  </div>
  <div class="ar">
    <h1>{{ $tenant->trn ? 'فاتورة ضريبية' : 'فاتورة' }}</h1>
    <div>رقم <strong>{{ $invoice->invoice_no }}</strong></div>
    <div>تاريخ الإصدار {{ $invoice->issue_date->format('Y-m-d') }} · تاريخ الاستحقاق {{ $invoice->due_date->format('Y-m-d') }}</div>
  </div>
</div>

<div class="row" style="margin-top:16px">
  <div>
    <div class="muted">Bill to / فاتورة إلى</div>
    @if ($invoice->billToGuardian)<div>{{ $invoice->billToGuardian->first_name_en }} {{ $invoice->billToGuardian->last_name_en }}</div>@endif
    @if ($invoice->family)<div>{{ $invoice->family->name }} ({{ $invoice->family->family_no }})</div>@endif
  </div>
  <div>
    <div class="muted">Child / الطفل</div>
    @if ($invoice->student)
      <div>{{ $invoice->student->first_name_en }} {{ $invoice->student->last_name_en }} ({{ $invoice->student->student_no }})</div>
      @if ($invoice->student->first_name_ar)<div class="ar">{{ $invoice->student->first_name_ar }} {{ $invoice->student->last_name_ar }}</div>@endif
    @endif
  </div>
</div>

<table>
  <thead>
    <tr>
      <th>Description / البيان</th>
      <th class="num">Qty</th>
      <th class="num">Unit (AED)</th>
      <th class="num">Discount</th>
      <th class="num">VAT %</th>
      <th class="num">VAT (AED)</th>
      <th class="num">Total (AED)</th>
    </tr>
  </thead>
  <tbody>
    @foreach ($invoice->lines as $line)
      <tr>
        <td>{{ $line->description }}</td>
        <td class="num">{{ $line->quantity + 0 }}</td>
        <td class="num">{{ number_format((float) $line->unit_amount, 2) }}</td>
        <td class="num">{{ number_format((float) $line->discount_amount, 2) }}</td>
        <td class="num">{{ $line->tax_rate_percent + 0 }}</td>
        <td class="num">{{ number_format((float) $line->tax_amount, 2) }}</td>
        <td class="num">{{ number_format((float) $line->line_total, 2) }}</td>
      </tr>
    @endforeach
  </tbody>
</table>

<table class="totals" style="width:45%; margin-left:auto">
  <tr><td>Subtotal / المجموع الفرعي</td><td class="num">{{ number_format((float) $invoice->subtotal, 2) }}</td></tr>
  <tr><td>Discount / الخصم</td><td class="num">-{{ number_format((float) $invoice->discount_total, 2) }}</td></tr>
  <tr><td>VAT / ضريبة القيمة المضافة</td><td class="num">{{ number_format((float) $invoice->tax_total, 2) }}</td></tr>
  <tr><td><strong>Total / الإجمالي (AED)</strong></td><td class="num"><strong>{{ number_format((float) $invoice->total, 2) }}</strong></td></tr>
  <tr><td>Paid / المدفوع</td><td class="num">{{ number_format((float) $invoice->amount_paid, 2) }}</td></tr>
  <tr><td><strong>Balance due / المبلغ المستحق</strong></td><td class="num"><strong>{{ number_format((float) $invoice->balance_due, 2) }}</strong></td></tr>
</table>

@if ($invoice->notes)<p class="muted">{{ $invoice->notes }}</p>@endif
@endsection
