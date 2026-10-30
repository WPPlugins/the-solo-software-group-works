<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/partials/pro-overview.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    The Pro page. On the free (wordpress.org) build the Pro
    dashboard card, the Plugins row link, and every old module
    bookmark land here, and the page explains the separate plugin.
    On a paid install whose license has lapsed the same page says
    so and leads to the license screen.

    Variables from ProOverviewController::renderOverview() (free)
    or LicenseLockedPage::renderLapsedOverview() (lapsed):
      $pageTitle   (string) Edition::proName()
      $state       (string) 'free' (default) or 'lapsed'
      $features    (array)  [feature, title, line, tier] per paid
                            feature, from Access::features()
      $upgradeUrl  (string) pricing page
      $downloadUrl (string) the site's download page; free only
      $uploadUrl   (string) Plugins > Add New Plugin > Upload;
                            free only
      $licenseUrl  (string) the license section of Settings;
                            lapsed only
--}}

@extends('admin.layouts.admin')

@section('page-header')
    <x-tssg.admin-header
        page-type="locked"
        title="{{ $pageTitle }}"
    />
@endsection

@section('content')

    <hr class="wp-header-end">

    <div class="tssg-notice tssg-notice-info tssg-pro-overview">

        @if(($state ?? 'free') === 'lapsed')
            <div class="tssg-notice-title">
                <span class="dashicons dashicons-star-filled"></span>
                <strong>Your license has lapsed</strong>
            </div>

            <p class="tssg-notice-body">
                The paid modules stay installed and nothing in them
                is lost. They unlock again the moment a valid key is
                active.
            </p>
        @else
            <div class="tssg-notice-title">
                <span class="dashicons dashicons-star-filled"></span>
                <strong>{{ $pageTitle }} is a separate plugin</strong>
            </div>

            <p class="tssg-notice-body">
                It uses the same tables as this one, so every client,
                quote, invoice, job, and file you have here carries over.
                When you activate it, it retires this plugin by itself.
                Nothing is re-entered and nothing is lost.
            </p>
        @endif

        <ul class="tssg-pro-overview__features">
            @foreach($features as $feature)
                <li>
                    <strong>{{ $feature['title'] }}</strong>
                    @if($feature['tier'] !== 'premium')
                        <span class="tssg-pro-overview__tier">{{ ucfirst($feature['tier']) }}</span>
                    @endif
                    <span class="tssg-pro-overview__line">{{ $feature['line'] }}</span>
                </li>
            @endforeach
        </ul>

        <p class="tssg-notice-actions">
            @if(($state ?? 'free') === 'lapsed')
                <a class="tssg-btn tssg-btn-primary"
                   href="{!! esc_url($licenseUrl) !!}">
                    Manage your license
                </a>
                <a class="tssg-btn tssg-btn-secondary"
                   href="{!! esc_url($upgradeUrl) !!}"
                   target="_blank"
                   rel="noopener">
                    See plans and pricing
                </a>
            @else
                <a class="tssg-btn tssg-btn-primary"
                   href="{!! esc_url($upgradeUrl) !!}"
                   target="_blank"
                   rel="noopener">
                    See plans and pricing
                </a>
            @endif
        </p>

        @if(($state ?? 'free') === 'free')
            <div class="tssg-pro-overview__steps">
                <strong>Already bought it?</strong>
                <ol>
                    <li>
                        <a href="{!! esc_url($downloadUrl) !!}">Download the Pro zip</a>
                        from our site, then
                        <a href="{!! esc_url($uploadUrl) !!}">upload it</a>
                        under Plugins &rsaquo; Add New Plugin.
                    </li>
                    <li>Activate it. This plugin steps aside on its own.</li>
                    <li>Paste the license key on the screen that opens.</li>
                </ol>
            </div>
        @endif
    </div>

@endsection
