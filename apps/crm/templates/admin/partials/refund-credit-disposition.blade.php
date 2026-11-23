<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/refund-credit-disposition.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    What happens to a credit sitting on the invoice being refunded.

    Split out of refund-modal so it can be refreshed in place. The
    modal is rendered once with the page and keeps its bindings, while
    this depends on money state that changes over AJAX afterwards: an
    invoice is not refundable until a payment lands, and a credit can
    be created after load. Mounted at #tssg-region-refund-credit and
    refreshed by InvoiceViewRefreshHandler alongside the other money
    regions, the way the apply-credit select already is.

    The radio-driven segmented toggle, same as the bulk send channel
    picker: labels wrapping a visually hidden radio, :checked driving
    the active segment. No hidden save input and no data-toggle-name,
    so segmented-toggle.js finds no save target and leaves it alone.
    This is a transient form choice posted with the refund, never an
    autosaved field.

    Each option states its own effect underneath. Which one is right
    depends on facts the CRM does not hold, so none is marked
    recommended; the origin line reports where the credit came from
    and the owner decides.

    A goodwill credit comes off an invoice and is never paid out
    (CREDIT_NOTES.md, Two kinds of credit). Where every credit here
    is one, Refund is not offered; where some are, Refund pays out the
    others and the hint names the ones it keeps.

    Renders nothing when the invoice carries no credit.

    Variables:
      $refundAppliedCredit  ?array  total, refs, origin, refundable, goodwill
--}}

@if($refundAppliedCredit ?? null)
    <div class="tssg-refund-credit-note">
        <span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
        <span>
            {{ $refundAppliedCredit['total'] }} of credit
            ({{ $refundAppliedCredit['refs'] }}) sits on this invoice.
            {{ $refundAppliedCredit['origin'] }}
            Refunding the cash does not decide what happens to it.
        </span>
    </div>

    <div class="tssg-refund-field tssg-refund-disposition">
        <label id="tssg-refund-credit-label">The credit on this invoice</label>

        <div class="tssg-segmented-toggle"
             role="radiogroup"
             aria-labelledby="tssg-refund-credit-label">

            <label class="tssg-segmented-toggle__option">
                <input type="radio"
                       name="tssg-refund-credit-disposition"
                       value="keep"
                       checked>
                <span>Keep</span>
            </label>

            <label class="tssg-segmented-toggle__option">
                <input type="radio"
                       name="tssg-refund-credit-disposition"
                       value="void">
                <span>Void</span>
            </label>

            @if($refundAppliedCredit['refundable'] ?? true)
                <label class="tssg-segmented-toggle__option">
                    <input type="radio"
                           name="tssg-refund-credit-disposition"
                           value="refund">
                    <span>Refund</span>
                </label>
            @endif

        </div>

        <p class="tssg-refund-disposition-hint" data-for="keep">
            Stays on the client's account, ready to apply to another invoice.
        </p>
        <p class="tssg-refund-disposition-hint" data-for="void">
            Cancelled. The client no longer has it and it cannot be applied or
            refunded later.
        </p>
        @if($refundAppliedCredit['refundable'] ?? true)
            <p class="tssg-refund-disposition-hint" data-for="refund">
                Paid out as cash on top of this refund. Recorded only; move the
                money outside the CRM.
                @if(($refundAppliedCredit['goodwill'] ?? '') !== '')
                    {{ $refundAppliedCredit['goodwill'] }} is a goodwill credit and is kept:
                    it comes off an invoice and is never paid out.
                @endif
            </p>
        @else
            <p class="field-hint">
                A goodwill credit comes off an invoice and is never paid out, so
                there is no refund to choose.
            </p>
        @endif
    </div>
@endif
