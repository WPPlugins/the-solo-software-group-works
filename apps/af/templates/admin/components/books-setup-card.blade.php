<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/books-setup-card.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Books setup card (BooksSetupCard), in its three states:
    the offer a Works Admin reads before Finish, the sentence
    anyone else reads, and the progress line while Books reads the
    CRM's history after Finish. books-reading.js repaints that line
    and, once the read has finished, shows the second in its place;
    the component then draws nothing from the next visit on.

    Variables: $state, $wizardUrl, $pitch, $started, $readingLine,
      $dashboardUrl
--}}

@if($state === 'offer')
    <section class="tssg-notice tssg-notice-info tssg-books-setup-card" aria-label="Set up Books">
        <div class="tssg-notice-title">
            <strong>Set up Books</strong>
        </div>
        <p class="tssg-notice-body">{{ $pitch }}</p>
        <p class="tssg-notice-body">Two answers start your books: how the business files, and the day the books start. Nothing posts until you finish.</p>
        <p class="tssg-notice-actions">
            <a class="tssg-btn tssg-btn-primary" href="{!! esc_url($wizardUrl) !!}">{{ $started ? 'Continue setup' : 'Set up Books' }}</a>
        </p>
    </section>
@elseif($state === 'waiting')
    <section class="tssg-notice tssg-notice-info tssg-books-setup-card" aria-label="Books setup">
        <p class="tssg-notice-body">Books isn't set up yet. A Works Admin sets it up.</p>
    </section>
@elseif($state === 'reading')
    <section class="tssg-notice tssg-notice-info tssg-books-setup-card" aria-label="Books setup" data-books-reading>
        <p class="tssg-notice-body" data-books-reading-line>{{ $readingLine }}</p>
        <p class="tssg-notice-body" data-books-reading-done hidden>
            Books has read your history. <a href="{!! esc_url($dashboardUrl) !!}">Show the figures</a>
        </p>
    </section>
@endif
