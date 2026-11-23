<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/components/vendor-select.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{-- The vendor picker (VendorSelect): core's select in remote mode,
     marked data-vendor-select so vendors.js answers its event rows. --}}

<x-tssg.select :model="$model"
               :name="$name"
               :label="$label"
               :options="$options"
               :header="$header"
               :hint="$hint"
               :disabled="$disabled"
               :autosave="$autosave"
               :remote-action="\TSSG\Works\Af\Components\VendorSelect::SEARCH_ACTION"
               :remote-min="2"
               :add-new-options="$addNewOptions()"
               empty-text="Type two or more letters to find a vendor"
               data-vendor-select="1" />
