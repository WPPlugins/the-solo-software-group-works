<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/layouts/public.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Base layout for all public-facing pages.

    No asset is written here or in any page that extends this. The
    controller enqueues what the page needs through PublicAssets
    and AbstractPublicController::renderPage() prints the enqueued
    handles into $headAssets (stylesheets) and $footerAssets
    (scripts), which this layout echoes. The page never calls
    wp_head() or wp_footer(): it renders outside the theme, and
    printing by handle keeps every other plugin's output out of a
    client document.

    Sections:
      title     -- <title> text (before " - CompanyName" suffix)
      head      -- extra <meta> tags in <head>; never an asset tag
      bodyClass -- CSS class on <body>, default 'tssg-public'
      content   -- page body
      scripts   -- markup that must sit before the footer scripts
                   (a <template>, a <noscript>); never an asset tag

    Variables (from AbstractPublicController::renderPage()):
      $companyName   site's company name for the <title> suffix
      $headAssets    the printed stylesheet tags for the page's style handles
      $footerAssets  the printed script tags for the page's script handles
                     (both HtmlString, so {{ }} prints the markup as is)
--}}

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') - {{ ($companyName ?? '') ?: $productName }}</title>
    {{ $headAssets }}
    @yield('head')
</head>
<body class="@yield('bodyClass', 'tssg-public')">

    @yield('content')

    @yield('scripts')

    {{ $footerAssets }}

</body>
</html>
