<?php
// src/Bootstrap/Edition.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

/**
 * Which product this install is: Edition::PRODUCT (the free build
 * served from WordPress.org) or Edition::proName() (the licensed
 * build).
 *
 * The free build script writes define('TSSG_WORKS_EDITION', 'free')
 * into the plugin's main file; the paid build defines nothing.
 * The constant decides product identity only: the name in the menu
 * and on the wizard, whether the license prompt shows, where the
 * plugin-row link goes. It never decides whether a paid class can
 * be called. Presence does that: the free build physically omits
 * the paid files, and every shared code path that would reach one
 * checks class_exists() first, so a paid checkout with the
 * constant set behaves as a free preview and a free zip with the
 * constant missing still cannot fatal.
 */
final class Edition
{
    public const FREE = 'free';

    /**
     * The product's base name, shared by both editions. The plugin
     * header carries the same words as text because WordPress reads
     * it before any PHP runs; both build scripts refuse to package
     * when the two disagree, so this constant is the one place the
     * name is typed.
     */
    public const PRODUCT = 'The Solo Software Group Works';

    /**
     * The wordpress.org slug: the free zip's top folder and its
     * text domain (wp.org requires the two to match). Read by
     * bin/build-free.sh.
     */
    public const FREE_SLUG = 'the-solo-software-group-works';

    /**
     * The paid channel's slug: the plugin folder, the zip name, the
     * Update URI path, and the R2 key. Read by bin/build-release.sh
     * and UpdateChecker.
     */
    public const PAID_SLUG = 'tssg-works-pro';

    public static function isFree(): bool
    {
        return defined('TSSG_WORKS_EDITION') && TSSG_WORKS_EDITION === self::FREE;
    }

    /** The product name as it appears in menus and headings. */
    public static function name(): string
    {
        return self::isFree() ? self::PRODUCT : self::proName();
    }

    /** The paid edition's name, wherever the free build points at it. */
    public static function proName(): string
    {
        return self::PRODUCT . ' Pro';
    }
}
