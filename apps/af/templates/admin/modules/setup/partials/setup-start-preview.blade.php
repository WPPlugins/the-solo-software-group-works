<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/setup/partials/setup-start-preview.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    What a ledger starting on the chosen day would read from the CRM
    (Setup\StartPreview::sentences()): drawn under the Business
    step's dates, redrawn by SetupHandler::preview() on every change,
    and above Finish on the last step. Counts only.

    Variables:
      $previewSentences (list<string>)
--}}

@foreach($previewSentences as $sentence)
    <p class="tssg-setup-preview__line">{{ $sentence }}</p>
@endforeach
