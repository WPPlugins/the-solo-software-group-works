<?php
// src/Components/Icon.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\Support\HtmlString;
use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Apps\Apps;

/**
 * Inline SVG line icon.
 *
 * Embeds a hand-drawn icon from assets/images/icons/ (core's, or
 * an installed app's) directly in the page so its stroke follows
 * currentColor and can be tinted per context with CSS. An <img>
 * cannot recolor, which is why the markup is inlined rather than
 * linked.
 *
 * The name is matched against a fixed whitelist, core's list plus
 * each app's icons(); an unknown or missing icon renders nothing.
 * Reads are memoized per request so an icon used many times on a
 * page touches disk once.
 *
 * Usage:
 *   <x-tssg.icon name="proposal" />
 *
 * Size and color come from CSS. The root svg carries the
 * tssg-icon and tssg-icon-{name} classes, so callers style by
 * context, e.g. .tssg-context-title .tssg-icon.
 */
class Icon extends Component
{
    /** Icons shipped in core's assets/images/icons/ (name maps 1:1 to filename). */
    private const ICONS = [
        'dashboard', 'client', 'company', 'proposal', 'job', 'project',
        'service', 'invoice', 'campaign', 'promotion', 'testimonial',
        'survey', 'preset', 'message', 'log', 'settings', 'back',
        'plus', 'actions', 'minimize', 'pro', 'bell', 'calendar',
        'report', 'report-trend', 'report-balance', 'report-flow',
        'report-aging', 'report-list', 'report-tag', 'report-pie',
        'report-package', 'report-target', 'report-form',
        // Mail's own (MAIL.md, Part 10): its action bar, the sender
        // card, its toolbar and its files
        'reply', 'reply-all', 'forward', 'done', 'clock', 'assign',
        'spam', 'more', 'mail', 'inbox', 'trash', 'unread', 'folder',
        'clip', 'warning', 'phone', 'mobile', 'team', 'address-book', 'chevron',
        'search', 'close', 'edit', 'link',
        // The picker's Filters (MAIL.md, decision 185)
        'filter',
    ];

    public string $name;
    public HtmlString $svg;

    public function __construct(string $name)
    {
        $this->name = $name;
        $this->svg  = new HtmlString(self::markup($name));
    }

    /**
     * Whether an icon name is shipped. Lets other code validate
     * against the same single source of truth.
     */
    public static function exists(string $name): bool
    {
        static $names = null;

        $names ??= Apps::merged('icons', self::ICONS);

        return in_array($name, $names, true);
    }

    /**
     * Class-tagged SVG markup for a name, or '' when the name is
     * unknown or the file is unreadable. Memoized per request.
     */
    private static function markup(string $name): string
    {
        static $cache = [];

        if (array_key_exists($name, $cache)) {
            return $cache[$name];
        }

        if (!self::exists($name)) {
            return $cache[$name] = '';
        }

        $path = self::path($name);
        $raw  = $path !== '' ? (string) file_get_contents($path) : '';

        if ($raw === '') {
            return $cache[$name] = '';
        }

        // Tag the root svg so CSS can size and tint it.
        $tagged = preg_replace(
            '/<svg\b/',
            '<svg class="tssg-icon tssg-icon-' . $name . '"',
            $raw,
            1
        );

        return $cache[$name] = (string) $tagged;
    }

    /**
     * The icon's file: core's assets/images/icons/ first, then each
     * installed app's, the first one that is readable; '' when none.
     */
    private static function path(string $name): string
    {
        $dirs = [TSSG_WORKS_PLUGIN_DIR];

        foreach (Apps::all() as $app) {
            $dirs[] = $app::dir();
        }

        foreach ($dirs as $dir) {
            $path = $dir . 'assets/images/icons/' . $name . '.svg';

            if (is_readable($path)) {
                return $path;
            }
        }

        return '';
    }

    public function render(): string
    {
        return 'admin.components.icon';
    }
}
