<?php
// src/Bootstrap/Shortcodes.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;

/**
 * Registers all public-facing shortcodes.
 *
 * Each shortcode class wires its own add_shortcode and
 * conditional asset enqueue inside ::register(). This
 * bootstrap is the single point of activation called
 * from TSSGWorks; core has no shortcodes of its own, and each
 * installed app's shortcodes() lists its classes. A class the
 * build does not carry is skipped: the free build ships no
 * testimonials shortcode.
 */
final class Shortcodes
{
    public static function register(): void
    {
        foreach (Apps::merged('shortcodes') as $shortcode) {
            if (class_exists($shortcode)) {
                $shortcode::register();
            }
        }
    }
}
