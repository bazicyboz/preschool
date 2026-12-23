@extends('finance.layout')

@section('title', $payment->receipt_no)

@section('content')
<div class="row">
  <div>
    <h1>{{ $tenant->legal_name ?? $tenant->name }}</h1>
    <div>{{ $payment->school->name_en }}</div>
  </div>
  <div class="ar"><h1>{{ $payment->school->name_ar ?? $payment->school->name_en }}</h1></div>
</div>

<div class="row" style="margin-top:24px">
  <div>
    <h1>Receipt</h1>
    <div>No. <strong>{{ $payment->receipt_no }}</strong></div>
    <div>{{ $payment->paid_at?->timezone('Asia/Dubai')->format('d M Y, H:i') }}</div>
  </div>
  <div class="ar">
    <h1>إيصال استلام</h1>
    <div>رقم <strong>{{ $payment->receipt_no }}</strong></div>
  </div>
</div>

<table>
  <tr><th>Received from / استلمنا من</th><td>
    {{ $payment->payerGuardian ? trim($payment->payerGuardian->first_name_en.' '.$payment->payerGuardian->last_name_en) : ($payment->family->name ?? '') }}
  </td></tr>
  <tr><th>Amount / المبلغ</th><td class="num" style="text-align:left"><strong>AED {{ number_format((float) $payment->amount, 2) }}</strong></td></tr>
  <tr><th>Method / طريقة الدفع</th><td>{{ str_replace('_', ' ', $payment->method) }} @if ($payment->reference) · {{ $payment->reference }} @endif</td></tr>
  @if ($payment->status !== 'SUCCEEDED')<tr><th>Status / الحالة</th><td>{{ str_replace('_', ' ', $payment->status) }}</td></tr>@endif
</table>

@if ($payment->allocations->isNotEmpty())
<table>
  <thead><tr><th>Invoice / الفاتورة</th><th>Period</th><th class="num">Applied (AED)</th></tr></thead>
  <tbody>
    @foreach ($payment->allocations as $allocation)
      <tr>
        <td>{{ $allocation->invoice->invoice_no }}</td>
        <td>{{ $allocation->invoice->installment_label }}</td>
        <td class="num">{{ number_format((float) $allocation->amount, 2) }}</td>
      </tr>
    @endforeach
  </tbody>
</table>
@endif
@endsection
