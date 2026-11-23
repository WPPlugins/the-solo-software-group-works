<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/crm-move-customers-panel.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    The Customers card's own part of what a pass found (IMPORT_EXPORT.md,
    The move), drawn by core's move-result partial under its counts,
    after Check and again after Import.

    Sub-customers are said before anything is written and named, each
    as it reads in Works: QuickBooks files one customer under
    another and Works has no such thing, so the person is told what
    becomes of them and that it cannot be undone by merging. The
    first five names show and the rest sit behind Show all.

    A customer taken for a business is named with the person the row
    gives it: the row has no company, and names a person who is not
    the name QuickBooks shows (IMPORT_EXPORT.md, A person or a
    company). A client's type is not changed afterwards, so Check says
    how the row is read and what to change in the file if it is read
    wrong.

    A customer with a name and nothing else, no Company and no person,
    says nothing of which it is, so where the pass met any the card
    asks once for the whole file, People or Businesses, and names the
    rows the answer is for (IMPORT_EXPORT.md, A person or a company).
    The two one-word answers are core's segmented toggle as the move's
    own questions draw it, starting on the answer the pass was read
    by, People unless the person chose otherwise. Its hidden input is
    marked data-move-key="_run", so the answer rides the next Check or
    Import as a run's option (MOVE.md, A card's own panel). After a
    run the block says which they came in as.

    A customer with no email and no phone is named as well, a company
    that has only a person's name among them. It comes in and is kept,
    where the client import would leave one with no contact a draft,
    since its unpaid invoices come in under it; the notice says
    nothing can be sent to it yet.

    After a run the card offers the one welcome the move sends, and
    only when it is pressed: crm-move.js posts the client import's own
    tssg_import_welcome with the run's token. The button stands alone,
    centered in core's button row with its line under it
    (COMPONENTS.md, A row of buttons).

    Variables from QuickBooksCustomers::panelData():
      $pass      (string) check or bring
      $token     (string) the run
      $subs      (array)  every sub-customer the pass is bringing in, by its name in Works
      $subsShown (array)  the first five of them
      $subsMore  (array)  the rest
      $businesses       (array) every customer taken for a business, "name, with person as its contact"
      $businessesShown  (array) the first five of them
      $businessesMore   (array) the rest
      $unreachable      (array) every customer coming in with no email or phone, by its name in Works
      $unreachableShown (array) the first five of them
      $unreachableMore  (array) the rest
      $alone            (array) every customer with a name and nothing else, by its name in Works
      $aloneShown       (array) the first five of them
      $aloneMore        (array) the rest
      $aloneAs          (string) people or businesses, the answer the pass read them by
      $made      (int)    clients the run made
      $welcomed  (bool)   whether their welcome was already queued
--}}

@if($subs !== [])
    <div class="tssg-notice tssg-notice-info tssg-move-note">
        <strong>
            {{ count($subs) }} of these {{ count($subs) === 1 ? 'is a sub-customer' : 'are sub-customers' }} in QuickBooks: a customer filed under another.
        </strong>
        <p>
            @if($pass === 'check')
                Works has no sub-customers, so each comes in as a client of its own, named with its parent, and its unpaid invoices come in under it and not under its parent.
            @else
                Works has no sub-customers, so each came in as a client of its own, named with its parent. Its unpaid invoices come in under it and not under its parent.
            @endif
        </p>

        <ul class="tssg-move-names">
            @foreach($subsShown as $name)
                <li>{{ $name }}</li>
            @endforeach
        </ul>

        @if($subsMore !== [])
            <details class="tssg-move-more">
                <summary>Show all {{ count($subs) }}</summary>
                <ul class="tssg-move-names">
                    @foreach($subsMore as $name)
                        <li>{{ $name }}</li>
                    @endforeach
                </ul>
            </details>
        @endif

        <p>If you used these as jobs for one customer they still arrive as clients. Works cannot merge two clients.</p>
    </div>
@endif

@if($businesses !== [])
    <div class="tssg-notice tssg-notice-info tssg-move-note" data-crm-move-businesses>
        <strong>
            @if($pass === 'check')
                {{ count($businesses) }} of these {{ count($businesses) === 1 ? 'comes in as a company' : 'come in as companies' }}: the file gives {{ count($businesses) === 1 ? 'it' : 'each' }} a person whose name is not the customer's.
            @else
                {{ count($businesses) }} of these came in as {{ count($businesses) === 1 ? 'a company' : 'companies' }}: the file gave {{ count($businesses) === 1 ? 'it' : 'each' }} a person whose name is not the customer's.
            @endif
        </strong>
        <p>
            @if($pass === 'check')
                Each is a company under the name QuickBooks shows, with that person as its contact. A client's type is not changed afterwards. If one of these is a person, take the person's name out of its row in the file and choose the file again: it then comes in as a person under the name QuickBooks shows.
            @else
                Each is a company under the name QuickBooks shows, with that person as its contact.
            @endif
        </p>

        <ul class="tssg-move-names">
            @foreach($businessesShown as $name)
                <li>{{ $name }}</li>
            @endforeach
        </ul>

        @if($businessesMore !== [])
            <details class="tssg-move-more">
                <summary>Show all {{ count($businesses) }}</summary>
                <ul class="tssg-move-names">
                    @foreach($businessesMore as $name)
                        <li>{{ $name }}</li>
                    @endforeach
                </ul>
            </details>
        @endif
    </div>
@endif

@if($alone !== [])
    <div class="tssg-move-block" data-crm-move-alone>
        @if($pass === 'check')
            <h4 class="tssg-move-heading" id="tssg-crm-move-alone-title">
                {{ count($alone) === 1 ? '1 customer has' : count($alone) . ' customers have' }} a name and nothing else. People or businesses?
            </h4>
            <p class="tssg-move-lead">
                The file gives {{ count($alone) === 1 ? 'it' : 'them' }} no Company and no person's name, so nothing in it says which {{ count($alone) === 1 ? 'it is' : 'they are' }}.
                One answer is for the whole file. A client's type is not changed afterwards.
            </p>

            <div class="segmented-toggle-field">
                <div class="tssg-segmented-toggle"
                     role="radiogroup"
                     aria-labelledby="tssg-crm-move-alone-title"
                     data-toggle-name="alone"
                     data-toggle-attr="move-answer">
                    <button type="button" class="tssg-segmented-toggle__option {{ $aloneAs === 'people' ? 'is-active' : '' }}" role="radio" aria-checked="{{ $aloneAs === 'people' ? 'true' : 'false' }}" data-toggle-value="people">People</button>
                    <button type="button" class="tssg-segmented-toggle__option {{ $aloneAs === 'businesses' ? 'is-active' : '' }}" role="radio" aria-checked="{{ $aloneAs === 'businesses' ? 'true' : 'false' }}" data-toggle-value="businesses">Businesses</button>
                </div>
                <input type="hidden"
                       value="{{ $aloneAs }}"
                       data-move-answer="alone"
                       data-move-key="_run"
                       data-move-field="alone">
                {{-- The hint class forces display, so the hint not chosen
                     is hidden inline, as the toggle component draws it. --}}
                <span class="field-hint" data-toggle-hint="people" @if($aloneAs !== 'people') style="display:none" @endif>Each comes in as a person under its name.</span>
                <span class="field-hint" data-toggle-hint="businesses" @if($aloneAs !== 'businesses') style="display:none" @endif>Each comes in as a company under its name, with no contact person yet.</span>
            </div>
        @else
            <h4 class="tssg-move-heading">
                {{ count($alone) === 1 ? '1 customer with a name and nothing else came in as a ' . ($aloneAs === 'businesses' ? 'company' : 'person') : count($alone) . ' customers with a name and nothing else came in as ' . ($aloneAs === 'businesses' ? 'companies' : 'people') }}.
            </h4>
            <p class="tssg-move-lead">The file was imported with {{ $aloneAs === 'businesses' ? 'Businesses' : 'People' }} chosen for them.</p>
        @endif

        <ul class="tssg-move-names">
            @foreach($aloneShown as $name)
                <li>{{ $name }}</li>
            @endforeach
        </ul>

        @if($aloneMore !== [])
            <details class="tssg-move-more">
                <summary>Show all {{ count($alone) }}</summary>
                <ul class="tssg-move-names">
                    @foreach($aloneMore as $name)
                        <li>{{ $name }}</li>
                    @endforeach
                </ul>
            </details>
        @endif
    </div>
@endif

@if($unreachable !== [])
    <div class="tssg-notice tssg-notice-info tssg-move-note" data-crm-move-unreachable>
        <strong>
            {{ count($unreachable) }} {{ count($unreachable) === 1 ? 'has' : 'have' }} no email or phone in the file.
        </strong>
        <p>
            @if($pass === 'check')
                Each comes in all the same, since its unpaid invoices come in under it. Nothing can be sent to it until an email or a phone is added on its page.
            @else
                Each came in all the same, since its unpaid invoices come in under it. Nothing can be sent to it until an email or a phone is added on its page.
            @endif
        </p>

        <ul class="tssg-move-names">
            @foreach($unreachableShown as $name)
                <li>{{ $name }}</li>
            @endforeach
        </ul>

        @if($unreachableMore !== [])
            <details class="tssg-move-more">
                <summary>Show all {{ count($unreachable) }}</summary>
                <ul class="tssg-move-names">
                    @foreach($unreachableMore as $name)
                        <li>{{ $name }}</li>
                    @endforeach
                </ul>
            </details>
        @endif
    </div>
@endif

@if($pass === 'bring' && $made > 0)
    <div class="tssg-btn-row">
        <button type="button"
                class="tssg-btn tssg-btn-secondary"
                data-crm-move-welcome
                data-token="{{ $token }}"
                {{ $welcomed ? 'disabled' : '' }}>
            {{ $welcomed ? 'Welcome queued' : 'Send a welcome to the ' . number_format_i18n($made) . ($made === 1 ? ' new client' : ' new clients') }}
        </button>
    </div>
    <p class="tssg-btn-row-hint">Nobody has been told. A welcome goes only to a client who can be reached, by the welcome's own rules, and consent is never read from a file.</p>
@endif
