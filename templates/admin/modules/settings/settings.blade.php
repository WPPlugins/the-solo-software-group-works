<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/settings/settings.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    Settings page, extends admin.layouts.admin.

    Variables from SettingsController::render():
      $tabPath              (string) Blade dot-path prefix for core's tab partials
      $tabs                 (array)  ['user' => 'My Profile', ...]; core's admin
                                     tabs for admins, ai and team only where the
                                     build carries them, then the active app's
      $panels               (array)  app tab key => its panel view
      $panelData            (array)  app tab key => the data its panel renders with
      $activeTab            (string) current active tab slug
      $isAdmin              (bool)   admin tier flag
      $userSettings         (array)  per-user overrides for the logged-in user
      + admin-tab settings arrays, passed only when $isAdmin

    The admin slots sit behind one $isAdmin guard: hiding a tab
    is not enough, since unrendered secrets must never reach the
    DOM and the admin partials reference data the controller
    withholds from non-admins. An app's tab arrives as a panel
    (the Tabs component includes its view with its own data), and
    the controller lists it only for a person past its capability.
--}}

@extends('admin.layouts.admin')

{{-- HEADER, outside .wrap, full-bleed via admin.blade.php --}}
@section('page-header')
    <x-tssg.admin-header
        page-type="settings"
        title="Settings"
    />
@endsection

{{-- CONTENT - rendered inside .tssg-wrap by admin.blade.php --}}
@section('content')

    <hr class="wp-header-end">

    {{-- The key prompt is a paid-build partial; the free build strips it. --}}
    @includeIf('admin.modules.settings.partials.settings-license-prompt')

    {{-- sync-url keeps the open tab in ?tab= so a refresh returns
         to it, and clears a section deep-link hash that would
         otherwise re-open its tab on every reload. --}}
    <x-tssg.tabs
        :tabs="$tabs"
        :active="$activeTab"
        :sync-url="true"
        :panels="$panels"
        :panel-data="$panelData"
        id="settings-tabs">

        <x-slot:user>
            @include($tabPath . '.settings-user')
        </x-slot:user>

        @if($isAdmin)

            <x-slot:company>
                @include($tabPath . '.settings-company')
            </x-slot:company>

            <x-slot:integrations>
                @include($tabPath . '.settings-integrations')
            </x-slot:integrations>

            <x-slot:mail>
                @include($tabPath . '.settings-mail')
            </x-slot:mail>

            <x-slot:system>
                @include($tabPath . '.settings-system')
            </x-slot:system>

            @if(isset($tabs['ai']))
                <x-slot:ai>
                    @includeIf($tabPath . '.settings-ai')
                </x-slot:ai>
            @endif

            @if(isset($tabs['team']))
                <x-slot:team>
                    @includeIf($tabPath . '.settings-team')
                </x-slot:team>
            @endif

        @endif

    </x-tssg.tabs>

    {{-- Crop modal for branding image fields (logo, profile photo) --}}
    @include('admin.partials.image-crop-modal')

    {{-- Clone templates for the settings file-upload fields --}}
    @include('admin.partials.settings-upload-templates')

@endsection
