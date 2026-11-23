<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/invoice/invoice-receipt-view.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('public.layouts.public')

@section('title', $title)

@section('content')

<div class="iv-wrapper">

    <div class="iv-status-bar">
        <span>Receipt from {{ $companyName }}</span>
        <span class="iv-status-badge is-paid">{{ $receipt->reference_number }}</span>
    </div>

    <div class="iv-document" id="iv-document">
        {{ $documentHtml }}
    </div>

    <div class="tssg-btn-row iv-receipt-actions">
        <button type="button" class="iv-print-btn tssg-print-btn">
            Print Receipt
        </button>
        @if($invoice && $invoice->publicUrl())
            <a href="{!! esc_url($invoice->publicUrl()) !!}" class="iv-invoice-link-btn">
                View Invoice
            </a>
        @endif
    </div>

</div>

@endsection
