<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/invoice/invoice-receipt.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Receipt document. View vars pre-built by
    InvoiceService::renderReceiptDocument.

    Type-aware: a payment receipt leads with the amount paid in
    green, a refund receipt with the amount refunded in purple.
    Both read $amountFormatted, this receipt's own transaction.
    The Invoice Summary block below is the invoice-wide standing
    after the transaction, so it uses the running refund total
    instead, with accounting-style parens on money moving against
    the total.
--}}

<div class="receipt-doc" style="font-family: 'Helvetica Neue', Arial, sans-serif; color: #1A2740; max-width: 680px; margin: 0 auto; font-size: 14px; line-height: 1.5;">

    <div class="receipt-header" style="display: flex; justify-content: space-between; align-items: flex-start; padding-bottom: 20px; border-bottom: 2px solid #1B2D4F; margin-bottom: 24px;">
        <div>
            @if($companyLogo)
                <img src="{!! esc_url($companyLogo) !!}" alt="{{ $companyName }}" style="max-height: 48px; margin-bottom: 8px;">
            @endif
            <div style="font-size: 13px; color: #5E6F87;">
                @if($companyName)<div style="font-weight: 600; color: #1A2740;">{{ $companyName }}</div>@endif
                @if($companyAddress)<div>{{ $companyAddress }}</div>@endif
                @if($companyPhone)<div>{{ $companyPhone }}</div>@endif
            </div>
        </div>
        <div style="text-align: right;">
            <div style="font-size: 22px; font-weight: 700; color: #1B2D4F; margin-bottom: 4px;">{{ $docTitle }}</div>
            <div style="font-size: 13px; color: #5E6F87;">
                <div>{{ $receipt->reference_number }}</div>
                <div>{{ $receiptCreatedFormatted }}</div>
            </div>
        </div>
    </div>

    <div style="margin-bottom: 24px;">

        @if($invoice)
            <div style="margin-bottom: 16px; padding: 14px 16px; background: #F5F7FA; border-radius: 6px;">
                <div style="font-size: 12px; color: #5E6F87; text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 4px;">Invoice</div>
                <div style="font-weight: 600;">{{ $invoice->reference_number }}</div>
                @if($invoice->title)
                    <div style="font-size: 13px; color: #5E6F87;">{{ $invoice->title }}</div>
                @endif
            </div>
        @endif

        @if($client)
            <div style="margin-bottom: 16px; padding: 14px 16px; background: #F5F7FA; border-radius: 6px;">
                <div style="font-size: 12px; color: #5E6F87; text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 4px;">Billed To</div>
                <div style="font-weight: 600;">{{ $client->partyName() }}</div>
                @if($client->email ?? null)
                    <div style="font-size: 13px; color: #5E6F87;">{{ $client->email }}</div>
                @endif
            </div>
        @endif

        {{-- This transaction --}}
        <table style="width: 100%; border-collapse: collapse; margin-top: 20px;">
            <tr style="border-bottom: 1px solid #EEF1F6;">
                <td style="padding: 12px 0; font-size: 13px; color: #5E6F87;">{{ $amountLabel }}</td>
                <td style="padding: 12px 0; text-align: right; font-size: 18px; font-weight: 700; color: {{ $isRefundReceipt ? '#6E4F94' : '#3A8E6E' }};">
                    {{ $amountFormatted }}
                </td>
            </tr>
            <tr>
                <td style="padding: 12px 0; font-size: 13px; color: #5E6F87;">Payment Method</td>
                <td style="padding: 12px 0; text-align: right; font-size: 14px;">
                    {{ $receipt->methodLabel() }}
                </td>
            </tr>
        </table>

        {{-- Where the invoice stands after this transaction --}}
        @if($invoice)
            <div style="margin-top: 24px; font-size: 12px; color: #5E6F87; text-transform: uppercase; letter-spacing: 0.04em; padding-bottom: 6px; border-bottom: 2px solid #1B2D4F;">Invoice Summary</div>
            <table style="width: 100%; border-collapse: collapse;">
                <tr style="border-bottom: 1px solid #EEF1F6;">
                    <td style="padding: 12px 0; font-size: 13px; color: #5E6F87;">Invoice Total</td>
                    <td style="padding: 12px 0; text-align: right; font-size: 14px; font-weight: 600;">
                        {{ $invoiceTotalFormatted }}
                    </td>
                </tr>
                @if(!empty($showRevisedTotal))
                    <tr style="border-bottom: 1px solid #EEF1F6;">
                        <td style="padding: 12px 0; font-size: 13px; color: #5E6F87;">Revised Total</td>
                        <td style="padding: 12px 0; text-align: right; font-size: 14px; font-weight: 600;">
                            {{ $revisedTotalFormatted }}
                        </td>
                    </tr>
                @endif
                @if($depositApplied > 0)
                    <tr style="border-bottom: 1px solid #EEF1F6;">
                        <td style="padding: 12px 0; font-size: 13px; color: #5E6F87;">Deposit Applied</td>
                        <td style="padding: 12px 0; text-align: right; font-size: 14px; font-weight: 600;">
                            ({{ $depositAppliedFormatted }})
                        </td>
                    </tr>
                @endif
                @if($creditsApplied > 0)
                    <tr style="border-bottom: 1px solid #EEF1F6;">
                        <td style="padding: 12px 0; font-size: 13px; color: #5E6F87;">Credits Applied</td>
                        <td style="padding: 12px 0; text-align: right; font-size: 14px; font-weight: 600;">
                            ({{ $creditsAppliedFormatted }})
                        </td>
                    </tr>
                @endif
                <tr style="border-bottom: 1px solid #EEF1F6;">
                    <td style="padding: 12px 0; font-size: 13px; color: #5E6F87;">Total Paid</td>
                    <td style="padding: 12px 0; text-align: right; font-size: 14px; font-weight: 600;">
                        ({{ $totalPaidFormatted }})
                    </td>
                </tr>
                @if(($amountRefunded ?? 0) > 0)
                    <tr style="border-bottom: 1px solid #EEF1F6;">
                        <td style="padding: 12px 0; font-size: 13px; color: #6E4F94;">Refunded</td>
                        <td style="padding: 12px 0; text-align: right; font-size: 14px; font-weight: 600; color: #6E4F94;">
                            ({{ $amountRefundedFormatted }})
                        </td>
                    </tr>
                @endif
                @if(!empty($showCreditOnAccount))
                    <tr style="border-bottom: 1px solid #EEF1F6;">
                        <td style="padding: 12px 0; font-size: 13px; color: #3A8E6E;">Credit on Account</td>
                        <td style="padding: 12px 0; text-align: right; font-size: 14px; font-weight: 600; color: #3A8E6E;">
                            {{ $creditOnAccountFormatted }}
                        </td>
                    </tr>
                @endif
                <tr>
                    <td style="padding: 12px 0; font-size: 13px; color: #5E6F87;">Remaining Balance</td>
                    <td style="padding: 12px 0; text-align: right; font-size: 14px; font-weight: 700; {{ $balanceIsZero ? 'color: #3A8E6E;' : '' }}">
                        {{ $balanceFormatted }}
                    </td>
                </tr>
            </table>
        @endif
    </div>

    @if($invoice && $invoice->status === 'refunded')
        <div style="text-align: center; margin: 24px 0;">
            <span style="display: inline-block; padding: 8px 28px; border: 3px solid #6E4F94; color: #6E4F94; font-size: 20px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; border-radius: 6px; opacity: 0.7; transform: rotate(-3deg);">
                Refunded
            </span>
        </div>
    @endif

    @if($thankYou)
        <div style="margin-top: 32px; padding-top: 16px; border-top: 1px solid #EEF1F6; font-size: 13px; color: #5E6F87; text-align: center;">
            {{ $thankYou }}
        </div>
    @endif

</div>
