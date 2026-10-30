<?php
// src/Bootstrap/Enqueue/AppAssets.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap\Enqueue;

defined('ABSPATH') || exit;

/**
 * AssetConfig bound to one app's assets/ (apps/<slug>/assets/),
 * from AssetConfig::app(). An app's asset router enqueues through
 * it with the same handles, files and areas core uses, so a
 * stylesheet that moved from assets/css/admin/ to
 * apps/crm/assets/css/admin/ is enqueued by the same line with
 * the root in front.
 */
final class AppAssets
{
    public function __construct(private readonly string $slug)
    {
    }

    public function style(string $handle, string $file, array $deps = [], string $area = 'admin'): void
    {
        AssetConfig::style($handle, $file, $deps, $area, $this->slug);
    }

    public function registerStyle(string $handle, string $file, array $deps = [], string $area = 'admin'): void
    {
        AssetConfig::registerStyle($handle, $file, $deps, $area, $this->slug);
    }

    public function styleUrl(string $file, string $area = 'admin'): string
    {
        return AssetConfig::styleUrl($file, $area, $this->slug);
    }

    public function script(string $handle, string $file, array $deps = ['jquery'], string $area = 'admin'): void
    {
        AssetConfig::script($handle, $file, $deps, $area, $this->slug);
    }

    public function image(string $file): string
    {
        return AssetConfig::image($file, $this->slug);
    }

    /** The app's root URL, for an asset outside the css, js and images areas. */
    public function url(): string
    {
        return AssetConfig::rootUrl($this->slug);
    }
}
