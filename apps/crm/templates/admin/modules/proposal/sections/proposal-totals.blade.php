<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/proposal/sections/proposal-totals.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

<x-tssg.section title="Totals" id="tssg-totals-section">
    <x-tssg.balance-summary
        :model="$model"
        mode="edit"
        promo-target-type="proposal"
        promo-context="admin"
    />
</x-tssg.section>
