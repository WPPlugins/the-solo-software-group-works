<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/layouts/print.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    A bare layout for a sheet that is printed: a whole document with
    no admin header, no notice region, no assistant and no link, in
    the mould of public.layouts.public. Nothing of WordPress's own
    admin page is around it, because the controller answers the
    request before that page begins.

    No asset is written here. The controller registers what the sheet
    needs and prints it by handle into $headAssets (the fonts and the
    stylesheets) and $footerAssets (the script that opens the print
    dialog once the fonts are ready, as doc-preview.js does for a
    document), which keeps every other plugin's output out of it.
    The browser's dialog saves the PDF.

    Sections:
      title    -- the <title> text
      content  -- the sheet

    Variables:
      $headAssets    the printed stylesheet tags (HtmlString)
      $footerAssets  the printed script tags (HtmlString)
--}}

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title')</title>
    {{ $headAssets }}
</head>
<body class="tssg-print">

    @yield('content')

    {{ $footerAssets }}

</body>
</html>
