@extends('layout.a4_landscape')
@section('section-title', ' Production area development fund 30%')
@section('content')

@foreach($grouped as $yahaiId => $salterns)
@php
$firstRefund = $salterns->first()->first();
$yahaiName = optional($firstRefund->memberships->saltern->yahai)->name ?? 'Unknown Yahai';
$batchName = optional($firstRefund->refundBatch)->name ?? '';
@endphp
<h4>{{ $batch->name }}</h4>
<small>
   {{ \Carbon\Carbon::parse($batch->date_from)->format('Y-m-d') }} - {{ \Carbon\Carbon::parse($batch->date_to)->format('Y-m-d') }} | {{ $batch->refund_percentage }}%
</small>
<h3>Yahai: {{ $yahaiName }}</h3>

<table style="width: 100%; table-layout: fixed;">
    <thead>
        <tr>
           <th style="width: 5%;">Saltern</th>
            <th style="width: 20%;">Owner</th>
            <th style="width: 6%;">Voucher ID</th>
            <th style="width: 10%;">Bank</th>
            <th style="width: 8%;">Chq No</th>
            <th style="width: 13%;" class="text-right">30% Amount</th>
            <th style="width: 38%;" class="text-right">Signature</th>
        </tr>
    </thead>
    <tbody>

        @foreach($salterns as $salternId => $refunds)
        @php
        $salternName = optional($refunds->first()->memberships->saltern)->name ?? 'Unknown Saltern';
        @endphp

        @foreach($refunds as $refund)
        <tr>
            <td>{{ $salternName }}</td>
            <td>{{ optional($refund->memberships->owner)->name_with_initial ?? '-' }}</td>
            <td>{{ $refund->voucher_id ?? '-' }}</td>
            <td>{{ $refund->voucher->bank->name ?? '-' }}</td>
            <td>{{ $refund->voucher->cheque_no ?? '-' }}</td>
            <td class="text-right">{{ number_format($refund->refund_amount,2) }}</td>
            <td></td>
        </tr>
        @endforeach
        @endforeach

        {{-- ONLY Yahai Total (no saltern subtotal) --}}
        <tr class="yahai-total">
            <td colspan="5"><strong>Total for {{ $yahaiName }}</strong></td>
            <td class="text-right">
                <strong>{{ number_format($salterns->flatten()->sum('refund_amount'),2) }}</strong>
            </td>
            <td></td>
        </tr>

    </tbody>
</table>

<div class="page-break"></div>
@endforeach

@endsection('content')