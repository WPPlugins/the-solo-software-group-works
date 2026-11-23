<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/move/books-move-compare.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    What the Compare a trial balance card found in a file
    (modules/setup.md 4 and 5), drawn by core's move handler where a
    card that reads rows has its counts: the card is no list, so this
    view is the whole of what Check answers, and it carries the
    card's one action.

    A file that cannot be compared says why. One that can says what
    it is: the day it is as of, how many accounts hold a balance in
    it, and the accounts nothing stands for, each of which will read
    as a difference. Under that, the basis to read Books on, set to
    the one the file names, and Compare, which books-move.js posts to
    tssg_af_move_compare with the run's token. The table it answers
    (partials.move-compare-table) is placed under the button, and
    again each time the basis is changed and Compare pressed. The
    button stands in core's button row, centered, with its line under
    it.

    Variables from TrialBalanceCompare::readWhole():
      $token    (string) the run
      $refusal  (string) why the file cannot be compared, '' when it can
      $asOf     (string) the day the file is as of
      $basis    (string) accrual or cash: what the file names, accrual where it names none
      $named    (bool)   whether the file says its basis
      $accounts (int)    the accounts that hold a balance in the file
      $loose    (array)  the names nothing stands for
--}}

@if($refusal !== '')

    <div class="tssg-notice tssg-notice-warning tssg-move-note">
        <strong>{{ $refusal }}</strong>
    </div>

@else

    <div class="tssg-move-block tssg-af-move-compare" data-af-move-compare data-token="{{ $token }}">
        <h4 class="tssg-move-heading">A trial balance as of {{ $asOf }}</h4>
        <p class="tssg-move-lead">
            {{ number_format_i18n($accounts) }} {{ $accounts === 1 ? 'account holds' : 'accounts hold' }} a balance in it.
            Books reads the same day from its own ledger and sets the two side by side. Nothing is imported and nothing is posted.
        </p>

        @if($loose !== [])
            <div class="tssg-notice tssg-notice-warning tssg-move-note">
                <strong>{{ number_format_i18n(count($loose)) }} {{ count($loose) === 1 ? 'account in this file is' : 'accounts in this file are' }} not set against your chart.</strong>
                <p>{{ count($loose) === 1 ? 'It reads' : 'Each reads' }} as a difference. Set {{ count($loose) === 1 ? 'it' : 'them' }} in the Chart of accounts section to compare {{ count($loose) === 1 ? 'it' : 'them' }}.</p>
                <ul class="tssg-move-names">
                    @foreach($loose as $name)
                        <li>{{ $name }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="field tssg-move-set-all">
            <label class="field-label" for="tssg-af-move-compare-basis">Compare on</label>
            <select id="tssg-af-move-compare-basis" data-af-move-compare-basis>
                <option value="accrual" {{ $basis === 'accrual' ? 'selected' : '' }}>An accrual basis</option>
                <option value="cash" {{ $basis === 'cash' ? 'selected' : '' }}>A cash basis</option>
            </select>
            <span class="field-hint">
                @if($named)
                    The file says it was run on {{ $basis === 'cash' ? 'a cash' : 'an accrual' }} basis.
                @else
                    The file does not say which basis it was run on. Choose the one you ran it on.
                @endif
            </span>
        </div>

        <div class="tssg-btn-row">
            <button type="button" class="tssg-btn tssg-btn-primary" data-af-move-compare-run>Compare</button>
        </div>
        <p class="tssg-btn-row-hint">Reads Books as of {{ $asOf }} and draws the two side by side.</p>

        <div class="tssg-send-feedback" data-af-move-compare-feedback style="display: none;">
            <span class="tssg-send-feedback-msg"></span>
        </div>

        <div data-af-move-compare-table></div>
    </div>

@endif
