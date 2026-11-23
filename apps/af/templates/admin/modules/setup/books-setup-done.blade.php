<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/setup/books-setup-done.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Step 8, Finish: nothing is asked. The body (partials.setup-done-body)
    lists every answer with Change and says what will post;
    books-setup.js redraws it each time the step is opened, since
    the steps before it save on their own. Finish is the one press
    that starts posting (tssg_af_setup_finish): it is refused, with
    the step to open, while an answer Books needs is missing.

    After Finish the page opens here again as Books is set up, with
    the first read's progress line, which the script repaints until
    the read has finished, and where to start. The way out reads
    Back to Books, and Open Books on the visit that follows Finish,
    which the script knows.

    Variables:
      $isLive      (bool)
      $doneMissing (string) the step Finish still needs, '' when none
      $booksUrl    (string) the Books dashboard
      and those of partials.setup-done-body
--}}

<div class="tssg-wizard-panel" data-setup-done data-live="{{ $isLive ? '1' : '0' }}">

    <h2 class="tssg-wizard-step-title">{{ $isLive ? 'Books is set up.' : 'Finish' }}</h2>
    <p class="tssg-wizard-step-lead">
        @if($isLive)
            Invoices and payments post on their own from here on.
        @else
            What Books starts with. Change anything here, then finish.
        @endif
    </p>

    <div data-setup-done-body>
        @include('admin.modules.setup.partials.setup-done-body')
    </div>

    <footer class="tssg-wizard-footer">
        @if($isLive)
            <span class="tssg-wizard-footer-spacer"></span>
            <a class="tssg-btn tssg-btn-primary" href="{!! esc_url($booksUrl) !!}" data-setup-open-books>Back to Books</a>
        @else
            <button type="button" class="tssg-btn tssg-btn-secondary" data-wizard-back>Back</button>
            <span class="tssg-wizard-footer-spacer"></span>
            <button type="button"
                    class="tssg-btn tssg-btn-primary"
                    data-setup-finish
                    @if($doneMissing !== '') disabled @endif>
                Finish
            </button>
        @endif
    </footer>

</div>
