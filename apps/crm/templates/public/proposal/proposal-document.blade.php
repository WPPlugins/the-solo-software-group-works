<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/proposal/proposal-document.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Rendered proposal document, as a fragment: the .proposal-doc block
    with no document shell of its own. Used for:
      - Admin preview (via AJAX, wrapped in an iframe document)
      - Client-facing public page (written into an iframe document)
      - Future PDF generation

    Its stylesheet is assets/css/public/document.css. proposal-view.js
    on the public page, and doc-preview.js for the admin preview and
    its print tab, wrap the fragment in a document that links it
    together with the bundled fonts. Nothing here carries inline styles.

    Variables from ProposalService::renderDocument():
      $proposal                   (AbstractProposal)
      $client                     (AbstractClient|null)
      $contact                    (Contact|null)
      $lineItemRows               (array)   pre-formatted per row
      $companyName                (string)
      $companyLogo                (string)
      $companyPhone               (string)
      $companyAddress             (string)
      $terms                      (string)
      $thankYou                   (string)
      $printFooterLine            (string)  per-page print stamp or ''
      $signMode                   (string)  'preview' | 'public'
      $preparedByName             (string)
      $authorizedSignatureImg     (string)  data URI or ''
      $authorizedSignatureName    (string)  preparer display name or ''
      $authorizedIdentityLine     (string)  "Name - Company" or company
      $authorizedHasMark          (bool)    signature image or italic name present
      $authorizedDateLong         (string)
      $clientSignatureImg         (string)  data URI or ''
      $clientSignatureText        (string)  typed name or ''
      $clientIdentityLine         (string)  printed/typed/expected client name
      $typeLabel                  (string)
      $typeLabelLower             (string)
      $createdLong                (string)
      $expiryLong                 (string)
      $startShort                 (string)
      $endShort                   (string)
      $clientSignedLong           (string)
      $subtotalFormatted          (string)
      $discountAmountFormatted    (string)
      $discountPercentDisplay     (string)  '' when not percent
      $taxRatePercent             (string)
      $taxAmountFormatted         (string)
      $totalFormatted             (string)
      $hasDeposit                 (bool)
      $depositIsPercent           (bool)
      $depositPercentDisplay      (string)  '' when not percent
      $depositComputedFormatted   (string)
      $depositAmountFormatted     (string)
      $depositDue                 (string)  humanized due phrase
      $isServicePlan              (bool)
      $agreementSentence          (string)  '' for other types
      $planRateRows               (array)   title, rateDisplay, estDisplay, periodDisplay
      $planPeriodTotalFormatted   (string)  '' without a stream
      $planTermTotalFormatted     (string)  '' when not computable
      $planTermLabel              (string)  e.g. "7 mo"
      $planPeriodShort            (string)  e.g. "mo"
      $setupFeeFormatted          (string)  '' when no fee
--}}

<div class="proposal-doc">

    {{-- Header --}}
    <div class="proposal-header">
        <div class="proposal-company">
            @if($companyLogo)
                <img src="{!! esc_url($companyLogo) !!}" alt="{{ $companyName }}" class="proposal-company-logo">
            @endif
            <div class="proposal-company-name">{{ $companyName ?: 'Your Company' }}</div>
            @if($companyAddress)
                <div class="proposal-company-detail">{{ $companyAddress }}</div>
            @endif
            @if($companyPhone)
                <div class="proposal-company-detail">{{ $companyPhone }}</div>
            @endif
        </div>

        <div class="proposal-meta">
            <div class="proposal-type-label">{{ $typeLabel }}</div>
            @if($proposal->isAddendum())
                <div class="proposal-addendum-label">
                    Change Order (Addendum {{ $proposal->version }})
                </div>
            @endif
            @if($proposal->reference_number)
                <div class="proposal-ref">{{ $proposal->reference_number }}</div>
            @endif
            <div class="proposal-date">{{ $createdLong }}</div>
            @if($expiryLong !== '')
                <div class="proposal-date">Valid until {{ $expiryLong }}</div>
            @endif
        </div>
    </div>

    {{-- Parties --}}
    <div class="proposal-parties">
        <div class="proposal-party">
            <div class="proposal-party-label">From</div>
            <div class="proposal-party-name">{{ $companyName ?: 'Your Company' }}</div>
            @if($preparedByName !== '')
                <div class="proposal-party-detail">Prepared by {{ $preparedByName }}</div>
            @endif
        </div>
        <div class="proposal-party">
            <div class="proposal-party-label">
                {{ $proposal->type === 'estimate' ? 'Estimated For' : 'Prepared For' }}
            </div>
            @if($client)
                <div class="proposal-party-name">{{ $client->partyName() ?: 'Client' }}</div>
                @if($contact)
                    <div class="proposal-party-detail">Attn: {{ $contact->fullName() }}</div>
                @endif
                @if($client->email)
                    <div class="proposal-party-detail">{{ $client->email }}</div>
                @endif
                @if($client->phone)
                    <div class="proposal-party-detail">{{ $client->phone }}</div>
                @endif
            @else
                <div class="proposal-party-name">No client linked</div>
            @endif
        </div>
    </div>

    {{-- Personal note --}}
    @if(!empty($proposal->personal_note))
        <div class="proposal-note">{{ $proposal->personal_note }}</div>
    @endif

    {{-- Dates --}}
    @if($startShort !== '' || $endShort !== '')
        <div class="proposal-dates">
            @if($startShort !== '')
                <div><span>Start:</span> <strong>{{ $startShort }}</strong></div>
            @endif
            @if($endShort !== '')
                <div><span>End:</span> <strong>{{ $endShort }}</strong></div>
            @endif
        </div>
    @endif

    {{-- Scope --}}
    @if(!empty($proposal->description))
        <div class="proposal-scope">
            <h3>Scope of Work</h3>
            <p>{{ $proposal->description }}</p>
        </div>
    @endif

    {{-- Agreement sentence (service plans) --}}
    @if(($isServicePlan ?? false) && $agreementSentence !== '')
        <p class="proposal-agreement-sentence">{{ $agreementSentence }}</p>
    @endif

    {{-- Line items. A service plan renders the rate table alone:
         its lines state rates and estimates, not settled amounts,
         so the flat items table would duplicate them. --}}
    @if($proposal->requiresLineItems() && !empty($lineItemRows))
        @if($isRedline ?? false)
            @include('public.proposal.partials.proposal-document-redline')
        @elseif($isServicePlan ?? false)
            @include('public.proposal.partials.proposal-rate-table')
        @else
        <table class="proposal-items">
            <thead>
                <tr>
                    <th>Item</th>
                    @if($showQtyRate)
                        <th>Qty</th>
                        <th>Rate</th>
                    @endif
                    <th>Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach($lineItemRows as $row)
                    <tr>
                        <td>
                            <div class="proposal-item-title">{{ $row['title'] }}</div>
                            @if($row['description'] !== '')
                                <div class="proposal-item-desc">{{ $row['description'] }}</div>
                            @endif
                            @if($row['taxNote'] !== '')
                                <div class="proposal-item-tax">{{ $row['taxNote'] }}</div>
                            @endif
                        </td>
                        @if($showQtyRate)
                            <td>{{ $row['qtyDisplay'] }}</td>
                            <td>{{ $row['rateFormatted'] }}</td>
                        @endif
                        <td>{{ $row['amountFormatted'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{-- Totals --}}
        <div class="proposal-totals">
            <div class="proposal-totals-row">
                <span class="proposal-totals-label">Subtotal</span>
                <span class="proposal-totals-value">{{ $subtotalFormatted }}</span>
            </div>

            @if($proposal->discount_amount > 0)
                <div class="proposal-totals-row">
                    <span class="proposal-totals-label">
                        Discount{{ $discountPercentDisplay }}
                    </span>
                    <span class="proposal-totals-value">({{ $discountAmountFormatted }})</span>
                </div>
            @endif

            @if($proposal->tax_amount > 0)
                <div class="proposal-totals-row">
                    <span class="proposal-totals-label">Tax ({{ $taxRatePercent }}%)</span>
                    <span class="proposal-totals-value">{{ $taxAmountFormatted }}</span>
                </div>
            @endif

            <div class="proposal-totals-row is-total">
                <span>Total</span>
                <span>{{ $totalFormatted }}</span>
            </div>
        </div>
        @endif
    @endif

    {{-- Setup fee (service plans) --}}
    @if(($isServicePlan ?? false) && $setupFeeFormatted !== '')
        <div class="proposal-deposit">
            <span class="proposal-deposit-label">Setup Fee:</span>
            {{ $setupFeeFormatted }} - due on acceptance, billed once
        </div>
    @endif

    {{-- Deposit --}}
    @if($hasDeposit)
        <div class="proposal-deposit">
            <span class="proposal-deposit-label">Deposit Required:</span>
            @if($depositIsPercent)
                {{ $depositPercentDisplay }} of total
                ({{ $depositComputedFormatted }})
            @else
                {{ $depositAmountFormatted }}
            @endif
            @if($depositDue !== '')
                - {{ $depositDue }}
            @endif
        </div>
    @endif

    {{-- Thank you --}}
    @if(!empty(trim($thankYou)))
        <div class="proposal-footer">{{ $thankYou }}</div>
    @endif

    {{-- Expiry notice --}}
    @if($expiryLong !== '')
        <div class="proposal-expiry">
            This {{ $typeLabelLower }} is valid until {{ $expiryLong }}.
        </div>
    @endif

    {{-- Terms (kept directly above the signature) --}}
    @if(!empty(trim($terms)))
        <div class="proposal-terms">
            <h3>Terms &amp; Conditions</h3>
            <div class="proposal-terms-text">{{ $terms }}</div>
        </div>
    @endif

    {{-- Signature --}}
    @if($proposal->requiresSignature())
        <p class="proposal-integrity">
            This {{ $typeLabelLower }} comprises the contents and terms set out herein.
        </p>
        <div class="proposal-signature">
            {{-- Authorized By --}}
            <div class="proposal-sig-block">
                <div class="proposal-sig-label">Authorized By</div>
                <div class="proposal-sig-mark">
                    @if($authorizedSignatureImg !== '')
                        <img src="{!! esc_url($authorizedSignatureImg, ['data']) !!}" alt="Authorized signature" class="proposal-sig-img">
                    @elseif($authorizedSignatureName !== '')
                        <span class="proposal-sig-value">{{ $authorizedSignatureName }}</span>
                    @endif
                </div>
                <div class="proposal-sig-rule"></div>
                <div class="proposal-sig-name">{{ $authorizedIdentityLine }}</div>
                <div class="proposal-sig-datevalue">{{ $authorizedDateLong }}</div>
                <div class="proposal-sig-rule proposal-sig-rule-date"></div>
                <div class="proposal-sig-meta">Date</div>
            </div>

            {{-- Client Acceptance --}}
            <div class="proposal-sig-block">
                <div class="proposal-sig-label">Client Acceptance</div>
                <div class="proposal-sig-mark">
                    @if($clientSignatureImg !== '')
                        <img src="{!! esc_url($clientSignatureImg, ['data']) !!}" alt="Client signature" class="proposal-sig-img">
                    @elseif($clientSignatureText !== '')
                        <span class="proposal-sig-value">{{ $clientSignatureText }}</span>
                    @endif
                </div>
                <div class="proposal-sig-rule"></div>
                <div class="proposal-sig-name">{{ $clientIdentityLine }}</div>
                <div class="proposal-sig-datevalue">{{ $clientSignedLong }}</div>
                <div class="proposal-sig-rule proposal-sig-rule-date"></div>
                <div class="proposal-sig-meta">Date</div>
            </div>
        </div>
    @endif

    {{-- Repeating identifier stamped on every printed page --}}
    @if($printFooterLine !== '')
        <div class="proposal-print-footer">{{ $printFooterLine }}</div>
    @endif

</div>
