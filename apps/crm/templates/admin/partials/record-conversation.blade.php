<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/record-conversation.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- Core's Conversation panel, drawn only through RecordConversation,
     which renders this partial where the panel's class exists. --}}
<x-tssg.correspondence :record="$record" :send="$send()" />
