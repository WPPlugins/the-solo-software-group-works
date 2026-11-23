<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/invoice/invoice-document.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Rendered invoice document, as a fragment: the .invoice-doc block
    with no document shell of its own. Used for:
      - Admin preview (via AJAX, wrapped in an iframe document)
      - Client-facing public page (inlined into the page)
      - Future PDF generation

    Its stylesheet is assets/css/public/document.css. The public page
    enqueues it beside the inlined fragment; the admin preview and its
    print tab wrap the fragment in a document that links it together
    with the bundled fonts. Nothing here carries inline styles.

    Variables from InvoiceService::renderDocument():
      $invoice                    (Invoice)
      $client                     (AbstractClient|null)
      $contact                    (Contact|null)
      $lineItemRows               (array)   pre-formatted per row; taxNote
                                            is the line's word on tax when
                                            lines differ ("Tax 9%", "Not
                                            taxed"), a percentage and never
                                            a rate's name
      $companyName                (string)
      $companyLogo                (string)
      $companyPhone               (string)
      $companyAddress             (string)
      $terms                      (string)
      $thankYou                   (string)
      $preparedByName             (string)
      $issueDateLong              (string)
      $dueDateLong                (string)
      $subtotalFormatted          (string)
      $discountAmountFormatted    (string)
      $discountPercentDisplay     (string)  '' when not percent
      $taxRatePercent             (string)
      $taxAmountFormatted         (string)
      $totalFormatted             (string)
      $depositAppliedFormatted    (string)
      $depositRowLabel            (string)
      $carriedForwardFormatted    (string)
      $carriedIntoRef             (string)
      $creditsAppliedFormatted    (string)
      $amountPaidFormatted        (string)
      $amountRefundedFormatted    (string)
      $balanceDueFormatted        (string)
      $hasBalanceLine             (bool)
      $showRevisedTotal           (bool)
      $revisedTotalFormatted      (string)
      $creditedFormatted          (string)
      $creditDisposition          (string)
      $showCreditOnAccount        (bool)
      $creditOnAccountFormatted   (string)
      $drawnDisposition           (string)  where credit on account from
                                            this invoice went, '' for none
--}}

<div class="invoice-doc">

    {{-- Header --}}
    <div class="invoice-header">
        <div class="invoice-company">
            @if($companyLogo)
                <img src="{!! esc_url($companyLogo) !!}" alt="{{ $companyName }}" class="invoice-company-logo">
            @endif
            <div class="invoice-company-name">{{ $companyName ?: 'Your Company' }}</div>
            @if($companyAddress)
                <div class="invoice-company-detail">{{ $companyAddress }}</div>
            @endif
            @if($companyPhone)
                <div class="invoice-company-detail">{{ $companyPhone }}</div>
            @endif
        </div>

        <div class="invoice-meta">
            <div class="invoice-type-label">Invoice</div>
            @if($invoice->reference_number)
                <div class="invoice-ref">{{ $invoice->reference_number }}</div>
            @endif
            @if($issueDateLong !== '')
                <div class="invoice-date">Issued {{ $issueDateLong }}</div>
            @endif
            @if($dueDateLong !== '')
                <div class="invoice-due-date {{ $invoice->isOverdue() ? 'invoice-overdue' : '' }}">
                    Due {{ $dueDateLong }}
                    @if($invoice->isOverdue())
                        (Overdue)
                    @endif
                </div>
            @endif
        </div>
    </div>

    {{-- Parties --}}
    <div class="invoice-parties">
        <div class="invoice-party">
            <div class="invoice-party-label">From</div>
            <div class="invoice-party-name">{{ $companyName ?: 'Your Company' }}</div>
            @if($preparedByName !== '')
                <div class="invoice-party-detail">Prepared by {{ $preparedByName }}</div>
            @endif
        </div>
        <div class="invoice-party">
            <div class="invoice-party-label">Billed To</div>
            @if($client)
                <div class="invoice-party-name">{{ $client->partyName() ?: 'Client' }}</div>
                @if($contact)
                    <div class="invoice-party-detail">Attn: {{ $contact->fullName() }}</div>
                @endif
                @if($client->email)
                    <div class="invoice-party-detail">{{ $client->email }}</div>
                @endif
                @if($client->phone)
                    <div class="invoice-party-detail">{{ $client->phone }}</div>
                @endif
            @else
                <div class="invoice-party-name">No client linked</div>
            @endif
        </div>
    </div>

    {{-- Personal note --}}
    @if(!empty($invoice->personal_note))
        <div class="invoice-note">
            {{ $invoice->personal_note }}
        </div>
    @endif

    {{-- PAID / REFUNDED stamp. An invoice whose balance a later one
         carries takes no stamp even when money reached it as well: the
         totals say where the balance went. --}}
    @if($invoice->status === 'refunded')
        <div class="invoice-paid-stamp is-refunded">
            <span>Refunded</span>
        </div>
    @elseif($invoice->status === 'paid' && !$invoice->isCarried())
        <div class="invoice-paid-stamp">
            <span>Paid</span>
        </div>
    @endif

    {{-- Line items --}}
    @if(!empty($lineItemRows))
        <table class="invoice-items">
            <thead>
                <tr>
                    <th>Item</th>
                    <th>Qty</th>
                    <th>Rate</th>
                    <th>Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach($lineItemRows as $row)
                    <tr>
                        <td>
                            <div class="invoice-item-title">{{ $row['title'] }}</div>
                            @if($row['description'] !== '')
                                <div class="invoice-item-desc">{{ $row['description'] }}</div>
                            @endif
                            @if($row['taxNote'] !== '')
                                <div class="invoice-item-tax">{{ $row['taxNote'] }}</div>
                            @endif
                        </td>
                        <td>{{ $row['qtyDisplay'] }}</td>
                        <td>{{ $row['rateFormatted'] }}</td>
                        <td>{{ $row['amountFormatted'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{-- Totals --}}
        <div class="invoice-totals">
            <div class="invoice-totals-row">
                <span class="invoice-totals-label">Subtotal</span>
                <span class="invoice-totals-value">{{ $subtotalFormatted }}</span>
            </div>

            @if($invoice->discount_amount > 0)
                <div class="invoice-totals-row">
                    <span class="invoice-totals-label">
                        Discount{{ $discountPercentDisplay }}
                    </span>
                    <span class="invoice-totals-value">({{ $discountAmountFormatted }})</span>
                </div>
            @endif

            @if($invoice->tax_amount > 0)
                <div class="invoice-totals-row">
                    <span class="invoice-totals-label">Tax ({{ $taxRatePercent }}%)</span>
                    <span class="invoice-totals-value">{{ $taxAmountFormatted }}</span>
                </div>
            @endif

            <div class="invoice-totals-row is-total">
                <span>Total</span>
                <span>{{ $totalFormatted }}</span>
            </div>

            {{-- Scope reduction credited after this invoice was issued --}}
            @if(!empty($showRevisedTotal))
                <div class="invoice-totals-row">
                    <span class="invoice-totals-label">Credited</span>
                    <span class="invoice-totals-value">({{ $creditedFormatted }})</span>
                </div>
                <div class="invoice-totals-row is-total">
                    <span>Revised Total</span>
                    <span>{{ $revisedTotalFormatted }}</span>
                </div>
            @endif

            {{-- Deposit applied --}}
            @if(($invoice->deposit_applied ?? 0) > 0)
                <div class="invoice-totals-row">
                    <span class="invoice-totals-label">{{ $depositRowLabel }}</span>
                    <span class="invoice-totals-value">({{ $depositAppliedFormatted }})</span>
                </div>
            @endif

            {{-- Balance carried to a later invoice, where it is paid --}}
            @if(($invoice->carried_forward ?? 0) > 0)
                <div class="invoice-totals-row">
                    <span class="invoice-totals-label">Carried to {{ $carriedIntoRef }}</span>
                    <span class="invoice-totals-value">({{ $carriedForwardFormatted }})</span>
                </div>
            @endif

            {{-- Credits applied --}}
            @if(($invoice->credits_applied ?? 0) > 0)
                <div class="invoice-totals-row">
                    <span class="invoice-totals-label">Credits Applied</span>
                    <span class="invoice-totals-value">({{ $creditsAppliedFormatted }})</span>
                </div>
            @endif

            {{-- Amount paid --}}
            @if(($invoice->amount_paid ?? 0) > 0)
                <div class="invoice-totals-row">
                    <span class="invoice-totals-label">Amount Paid</span>
                    <span class="invoice-totals-value">({{ $amountPaidFormatted }})</span>
                </div>
            @endif

            {{-- Amount refunded --}}
            @if(($amountRefunded ?? 0) > 0)
                <div class="invoice-totals-row">
                    <span class="invoice-totals-label">Refunded</span>
                    <span class="invoice-totals-value invoice-totals-refunded">{{ $amountRefundedFormatted }}</span>
                </div>
            @endif

            {{-- Funded past the obligation: what the client is holding.
                 Closes the block, since the balance line is suppressed
                 once the invoice is settled. --}}
            @if(!empty($showCreditOnAccount))
                <div class="invoice-totals-row is-balance">
                    <span>Credit on Account</span>
                    <span>{{ $creditOnAccountFormatted }}</span>
                </div>
            @endif

            {{-- Balance due --}}
            @if($hasBalanceLine)
                <div class="invoice-totals-row is-balance">
                    <span>Balance Due</span>
                    <span>{{ $balanceDueFormatted }}</span>
                </div>
            @endif
        </div>

        {{-- Where the credited amount went --}}
        @if(!empty($showRevisedTotal))
            <div class="invoice-credit-annotation">
                The agreed scope changed after this invoice was issued, so
                <strong>{{ $creditedFormatted }}</strong> was credited back and your
                revised total is <strong>{{ $revisedTotalFormatted }}</strong>.
                {{ $creditDisposition }}
            </div>
        @endif

        {{-- Where credit on account from this invoice went --}}
        @if(!empty($drawnDisposition))
            <div class="invoice-credit-annotation">
                Credit on account from this invoice: {{ $drawnDisposition }}
            </div>
        @endif
    @endif

    {{-- Terms --}}
    @if(!empty(trim($terms)))
        <div class="invoice-terms">
            <h3>Payment Terms</h3>
            <div class="invoice-terms-text">{{ $terms }}</div>
        </div>
    @endif

    {{-- Thank you --}}
    @if(!empty(trim($thankYou)))
        <div class="invoice-footer">{{ $thankYou }}</div>
    @endif

</div>
