<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/setup/books-setup-business.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 2, Business: the two answers that finish Books. How the
    business files picks the starting chart and is asked only of a
    United States business; when the books start is always the first
    day of a month. Under the dates, what that day would read from
    the CRM, redrawn on every change. Reports open on Cash or
    Accrual, following the filing answer until it is touched. The
    fiscal year's first month sits behind a disclosure, on the
    general chart only.

    Nothing here autosaves: books-setup.js sends the step's one post
    on Next (tssg_af_setup_business). The two questions are core's
    x-tssg.choice-list, an answer a row with its note under it. The
    three proposed dates are all drawn, and the script shows the ones
    SetupService offers for the fiscal month chosen. After Finish the
    step reads as what was answered, and on a site that kept books
    before the wizard existed, where nothing was answered here, as
    how Books stands.

    Variables:
      $isLive        (bool)
      $finished      (?array) when Books was set up and by whom; null on a site set up before the wizard
      $asksFiling    (bool)   a United States business
      $filing        (string) the answer, or the default
      $filingFixed   (bool)   the chart exists, so the answer stays
      $filingLabels  (array)  key => the answer in a person's words
      $filingNotes   (array)  key => the line under each answer
      $startRows     (array)  key, date, label, dateLabel, offered
      $startDate     (string) the date chosen, Y-m-d
      $startIsOther  (bool)   the date is none of the proposals
      $otherMonth    (int)    the Another month selects' month
      $otherYear     (int)    and year
      $monthOptions  (array)  month number => name
      $yearOptions   (list)   the years Another month offers
      $fiscalMonth   (int)
      $basis         (string) cash or accrual
      $basisTouched  (bool)   a basis was chosen, so it no longer follows the filing answer
      $currency      (string)
      $billingUrl    (string) Settings > Billing, where the currency is changed before Finish
      $settingsUrl   (string) Settings > Accounting, where the basis and the fiscal month are changed after
      $previewSentences (list<string>)
      $startLabel    (string) the start date as a person reads it
--}}

<div class="tssg-wizard-panel"
     data-setup-business
     data-basis-touched="{{ $basisTouched ? '1' : '0' }}">

    <h2 class="tssg-wizard-step-title">Your business</h2>

    @if($isLive)

        <p class="tssg-wizard-step-lead">
            @if($finished)
                What was answered when Books was set up.
            @else
                How Books stands for this business. It was set up before this wizard existed.
            @endif
        </p>

        <div class="tssg-wizard-card">
            <dl class="tssg-setup-answers">
                @if($asksFiling)
                    <div class="tssg-setup-answers__row">
                        <dt>How the business files</dt>
                        <dd>{{ $filingLabels[$filing] ?? 'Not recorded' }}</dd>
                    </div>
                @endif
                <div class="tssg-setup-answers__row">
                    <dt>Books start date</dt>
                    <dd>
                        <strong>{{ $startLabel }}</strong>
                        <span class="description">The day the books begin. It cannot be changed.</span>
                    </dd>
                </div>
                <div class="tssg-setup-answers__row">
                    <dt>Currency</dt>
                    <dd>
                        <strong>{{ $currency }}</strong>
                        <span class="description">Books is kept in this currency. It was fixed when Books was set up.</span>
                    </dd>
                </div>
                <div class="tssg-setup-answers__row">
                    <dt>Reports open on</dt>
                    <dd>{{ $basis === 'cash' ? 'Cash' : 'Accrual' }}</dd>
                </div>
                <div class="tssg-setup-answers__row">
                    <dt>Fiscal year starts in</dt>
                    <dd>{{ $monthOptions[$fiscalMonth] ?? '' }}</dd>
                </div>
            </dl>
            <p class="description">
                The basis reports open on and the fiscal year's first month are changed under
                <a class="tssg-link" href="{!! esc_url($settingsUrl) !!}">Settings, Accounting</a>.
            </p>
        </div>

        <footer class="tssg-wizard-footer">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
            <span class="tssg-wizard-footer-spacer"></span>
            <button type="button" class="tssg-btn tssg-btn-primary" data-wizard-next>Next</button>
        </footer>

    @else

        <p class="tssg-wizard-step-lead">
            @if($asksFiling)
                Two answers. Everything else on this step has a default that suits most businesses.
            @else
                One answer. Everything else on this step has a default that suits most businesses.
            @endif
        </p>

        @if($asksFiling)
            <div class="tssg-wizard-card">
                <h3 class="tssg-wizard-card-title" id="tssg-setup-filing-title">How does the business file its taxes?</h3>

                @if($filingFixed)
                    <p class="tssg-setup-fixed">{{ $filingLabels[$filing] ?? '' }}</p>
                    <p class="description">The chart of accounts is made for this answer, so it stays.</p>
                    <input type="hidden" data-setup-filing-fixed value="{{ $filing }}">
                @else
                    <x-tssg.choice-list labelled-by="tssg-setup-filing-title">
                        @foreach($filingLabels as $key => $label)
                            <x-tssg.choice
                                name="setup_filing"
                                :value="$key"
                                :label="$label"
                                :note="$filingNotes[$key]"
                                :checked="$filing === $key"
                                input-attr="setup-filing" />
                        @endforeach
                    </x-tssg.choice-list>
                    <p class="description">This picks the starting chart of accounts. It cannot be changed once the chart is made, on the next step.</p>
                @endif
            </div>
        @else
            <input type="hidden" data-setup-filing-fixed value="{{ $filing }}">
        @endif

        <div class="tssg-wizard-card">
            <h3 class="tssg-wizard-card-title" id="tssg-setup-start-title">When do the books start?</h3>

            <p class="description tssg-setup-quickbooks-hint">Pick the first day after the last month you finished in QuickBooks.</p>

            <x-tssg.choice-list labelled-by="tssg-setup-start-title">
                @foreach($startRows as $row)
                    <x-tssg.choice
                        name="setup_start"
                        :value="$row['date']"
                        :label="$row['label']"
                        :note="$row['dateLabel']"
                        :checked="!$startIsOther && $row['offered'] && $startDate === $row['date']"
                        :input-id="'tssg-setup-start-' . $row['key']"
                        input-attr="setup-start"
                        :hidden="!$row['offered']"
                        data-setup-start-choice="{{ $row['key'] }}" />
                @endforeach

                <x-tssg.choice
                    name="setup_start"
                    value="other"
                    label="Another month"
                    :checked="$startIsOther"
                    input-id="tssg-setup-start-other"
                    input-attr="setup-start"
                    data-setup-start-choice="other">
                    <select data-setup-other-month aria-label="Month the books start in">
                        @foreach($monthOptions as $number => $name)
                            <option value="{{ $number }}" {{ (int) $number === $otherMonth ? 'selected' : '' }}>{{ $name }}</option>
                        @endforeach
                    </select>
                    <select data-setup-other-year aria-label="Year the books start in">
                        @foreach($yearOptions as $year)
                            <option value="{{ $year }}" {{ $year === $otherYear ? 'selected' : '' }}>{{ $year }}</option>
                        @endforeach
                    </select>
                </x-tssg.choice>
            </x-tssg.choice-list>

            <p class="description">The books always start on the first day of a month.</p>

            <div class="tssg-setup-preview" data-setup-preview aria-live="polite">
                @include('admin.modules.setup.partials.setup-start-preview')
            </div>
        </div>

        <div class="tssg-wizard-card">
            <h3 class="tssg-wizard-card-title">Reports open on</h3>

            <x-tssg.segmented-toggle
                :model="(object) ['setup_basis' => $basis]"
                name="setup_basis"
                label=""
                :options="['cash' => 'Cash', 'accrual' => 'Accrual']"
                :allow-clear="false"
                input-attr="setup-field"
            />

            <p class="description">
                The books are kept on accrual either way. This is only the reading a report opens with, and every report has its own switch.
            </p>

            <p class="description tssg-setup-currency">
                The books are kept in <strong>{{ $currency }}</strong>. The currency is fixed when you finish. If it is not the one the business keeps its books in, change it under
                <a class="tssg-link" href="{!! esc_url($billingUrl) !!}">Settings, Billing</a> first.
            </p>
        </div>

        <div class="tssg-wizard-card"
             data-setup-fiscal
             @if($filing !== 'general') hidden @endif>
            <div class="tssg-wizard-disclosure {{ $fiscalMonth === 1 ? '' : 'is-open' }}">
                <button type="button"
                        class="tssg-wizard-disclosure-toggle"
                        data-wizard-disclosure
                        aria-expanded="{{ $fiscalMonth === 1 ? 'false' : 'true' }}">
                    My fiscal year does not start in January
                </button>

                <div class="tssg-wizard-disclosure-body">
                    <label class="tssg-setup-inline-field">
                        <span>The fiscal year starts in</span>
                        <select data-setup-fiscal-month>
                            @foreach($monthOptions as $number => $name)
                                <option value="{{ $number }}" {{ (int) $number === $fiscalMonth ? 'selected' : '' }}>{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <p class="description">The year-end close and the fiscal-year reports follow this month. It can be changed later under Settings, Accounting.</p>
                </div>
            </div>
        </div>

        <footer class="tssg-wizard-footer">
            <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
            <span class="tssg-wizard-footer-spacer"></span>
            <button type="button" class="tssg-btn tssg-btn-primary" data-setup-save="business">Next</button>
        </footer>

    @endif

</div>
