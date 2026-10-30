<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/job/partials/job-proposal-picker.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Proposal picker for linking a proposal to a job.

    Portable: uses only $model, $proposalOptions,
    $proposalEmptyText, and $proposalAddNew. Can live in
    details section, sidebar, or actions panel.

    When a client is selected the controller pre-filters
    options to that client's proposals. Otherwise all
    non-deleted proposals are listed. With nothing to list,
    the controller supplies the reason. On a service the link is
    the manager's or the lead's to change ($scheduleLocked, which
    only ServiceEditController sets): acceptance of the linked plan
    reschedules the service.

    The header value is what makes the link clearable: it
    renders the empty option the combobox surfaces as a
    Clear row. A locked job disables the field, so the link
    holds.
--}}

<x-tssg.select
    :model="$model"
    name="proposal_id"
    label="Linked Proposal"
    header="Select Proposal"
    :options="$proposalOptions"
    :searchable="true"
    :empty-text="$proposalEmptyText ?? null"
    :add-new-options="$proposalAddNew ?? []"
    :disabled="$scheduleLocked ?? false"
    hint="Optional reference to an existing proposal"
/>
