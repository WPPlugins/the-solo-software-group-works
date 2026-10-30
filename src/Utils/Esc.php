<?php
// src/Utils/Esc.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

use BackedEnum;
use TSSG\Works\Vendor\Illuminate\Contracts\Support\Htmlable;

/**
 * The escaper behind every {{ }} in a Blade template.
 *
 * Blade's default echo format names the global e() helper from
 * illuminate/support, straight from the compiled template. The
 * release build prefixes every vendored function (see
 * bin/prefix-gate.php), so a compiled template must not name one:
 * bootstrap-blade.php points the compiler here instead.
 *
 * The escaping is WordPress's own esc_html(). Markup built in PHP
 * (list cells, activity text, the icon SVG, nonce fields) is escaped
 * where it is built and travels as an HtmlString, which passes
 * through untouched, the way e() treats an Htmlable; a backed enum
 * prints its value. Everything else is cast to a string and escaped.
 */
final class Esc
{
    public static function html(mixed $value): string
    {
        if ($value instanceof Htmlable) {
            return $value->toHtml();
        }

        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }

        return esc_html((string) $value);
    }
}
