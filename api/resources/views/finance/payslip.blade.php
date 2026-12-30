@extends('finance.layout')

@section('title', 'Payslip '.$run->month)

@php
  $name = trim(($line->staff->first_name_en ?? '').' '.($line->staff->last_name_en ?? ''));
  $nameAr = trim(($line->staff->first_name_ar ?? '').' '.($line->staff->last_name_ar ?? ''));
  $money = fn ($v) => number_format((float) $v, 2);
  $month = \Illuminate\Support\Carbon::parse($run->month.'-01');
@endphp

@section('content')
<div class="row">
  <div>
    <h1>{{ $tenant->legal_name ?? $tenant->name }}</h1>
    <div>{{ $school->name_en ?? '' }}</div>
  </div>
  <div class="ar"><h1>{{ $school->name_ar ?? $school->name_en ?? '' }}</h1></div>
</div>

<div class="row" style="margin-top:24px">
  <div>
    <h1>Payslip</h1>
    <div>{{ $month->format('F Y') }}</div>
  </div>
  <div class="ar">
    <h1>قسيمة راتب</h1>
  </div>
</div>

<table>
  <tr><th>Name / الاسم</th><td>{{ $name }} @if ($nameAr) <span class="ar">· {{ $nameAr }}</span> @endif</td></tr>
  <tr><th>Employee no. / الرقم الوظيفي</th><td>{{ $line->staff->employee_no ?? '' }}</td></tr>
  <tr><th>Role / الوظيفة</th><td>{{ $line->staff->designation ?? '' }}</td></tr>
  <tr><th>Days paid / أيام العمل</th><td>{{ rtrim(rtrim(number_format((float) $line->days_worked - (float) $line->unpaid_days, 1), '0'), '.') }} of {{ $month->daysInMonth }}</td></tr>
  <tr><th>Paid by / طريقة الدفع</th><td>{{ $line->pay_method === 'BANK' ? 'Bank transfer'.($salary?->iban ? ' to IBAN ending '.substr($salary->iban, -4) : '') : 'Cash' }}</td></tr>
</table>

<table>
  <thead><tr><th>Earnings / الاستحقاقات</th><th class="num">AED</th></tr></thead>
  <tbody>
    <tr><td>Basic salary / الراتب الأساسي</td><td class="num">{{ $money($line->basic) }}</td></tr>
    @if ((float) $line->housing)<tr><td>Housing allowance / بدل السكن</td><td class="num">{{ $money($line->housing) }}</td></tr>@endif
    @if ((float) $line->transport)<tr><td>Transport allowance / بدل المواصلات</td><td class="num">{{ $money($line->transport) }}</td></tr>@endif
    @if ((float) $line->other_allowance)<tr><td>Other allowance / بدلات أخرى</td><td class="num">{{ $money($line->other_allowance) }}</td></tr>@endif
    @if ((float) $line->addition)<tr><td>Bonus or other addition / إضافات</td><td class="num">{{ $money($line->addition) }}</td></tr>@endif
  </tbody>
</table>

<table>
  <thead><tr><th>Deductions / الاستقطاعات</th><th class="num">AED</th></tr></thead>
  <tbody>
    @if ((float) $line->gross < (float) $line->basic + (float) $line->housing + (float) $line->transport + (float) $line->other_allowance)
      <tr><td>Days not employed this month / أيام خارج فترة العمل</td><td class="num">{{ $money((float) $line->basic + (float) $line->housing + (float) $line->transport + (float) $line->other_allowance - (float) $line->gross) }}</td></tr>
    @endif
    <tr><td>Unpaid leave, {{ rtrim(rtrim(number_format((float) $line->unpaid_days, 1), '0'), '.') }} days / إجازة غير مدفوعة</td><td class="num">{{ $money($line->unpaid_deduction) }}</td></tr>
    @if ((float) $line->advance_deduction)<tr><td>Advance repaid / استرداد سلفة</td><td class="num">{{ $money($line->advance_deduction) }}</td></tr>@endif
    @if ((float) $line->other_deduction)<tr><td>Other deduction / استقطاعات أخرى</td><td class="num">{{ $money($line->other_deduction) }}</td></tr>@endif
  </tbody>
</table>

<table>
  <tr><th>Net pay / صافي الراتب</th><td class="num"><strong>AED {{ $money($line->net) }}</strong></td></tr>
</table>
@if ($line->note)<p>{{ $line->note }}</p>@endif
@if ($run->status === 'PAID' && $run->paid_on)<p>Paid on {{ $run->paid_on->format('d M Y') }}.</p>@endif
@endsection
