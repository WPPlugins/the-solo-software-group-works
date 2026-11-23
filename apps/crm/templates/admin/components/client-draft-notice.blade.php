<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/client-draft-notice.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    What a draft client still needs (ClientDraftNotice). client.js
    rewrites the needs as fields are saved and hides the notice on
    the save that completes the client. The attributes are the
    stored row's answers: which name and contact fields hold
    something, and how many contacts a business has.
--}}

<div class="tssg-notice tssg-notice-warning"
     id="tssg-client-draft"
     data-draft="{{ $isDraft ? '1' : '0' }}"
     data-name-fields="{{ implode(' ', $nameFields) }}"
     data-held="{{ implode(' ', $held) }}"
     data-contacts="{{ $contacts }}"
     data-phrases="{{ $phrasesJson() }}"
     @if(!$shown()) hidden @endif>
    <p>This client is a draft. It needs <span id="tssg-client-draft-needs">{{ $needsText() }}</span> before it shows on the Clients list and in pickers. Drafts are discarded after {{ $window() }}.</p>
</div>
