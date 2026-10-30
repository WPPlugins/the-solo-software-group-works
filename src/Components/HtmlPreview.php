<?php
// src/Components/HtmlPreview.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Enqueue\AssetConfig;
use TSSG\Works\Bootstrap\Enqueue\SharedAssets;

/**
 * Renders stored message HTML inside a sandboxed frame.
 *
 * A campaign or notifier body is operator-authored markup, so it
 * is stored and sent verbatim by design. That makes it unsafe to
 * echo into an admin page: campaigns are authored at the features
 * tier, so a CRM Manager could put script in a body that then runs
 * against an Admin's session when the log is opened.
 *
 * Escaping the body is not the answer, because the whole point of
 * the field is that it is markup. Containment is. The frame
 * carries a bare sandbox attribute, which is the most restrictive
 * form: no scripts, no forms, no plugins, no top-level navigation,
 * and an opaque origin, so nothing inside can reach the admin
 * document even if it escapes the markup.
 *
 * Containment beats filtering here. wp_kses_post() would strip
 * style blocks and any tag it does not know, so the preview would
 * stop matching what the client actually received, and every gap
 * in the allowlist would be a hole. The frame renders the real
 * thing and the browser refuses to execute it either way.
 *
 * The frame also isolates layout: an unclosed tag or a positioned
 * element in an email body can no longer disturb the page around
 * it.
 *
 * There is deliberately no raw fallback. An empty body renders
 * nothing rather than reaching for the original markup.
 *
 * Usage:
 *   <x-tssg.html-preview :html="$model->body_rendered" />
 */
class HtmlPreview extends Component
{
    public string $html;

    public function __construct(?string $html = '')
    {
        $this->html = (string) $html;
    }

    /**
     * Whether there is anything to show.
     */
    public function hasContent(): bool
    {
        return trim($this->html) !== '';
    }

    /**
     * The stylesheet link WordPress prints for the registered
     * email-document handle, captured once per request. A frame
     * document is its own page: the sandbox keeps it off the admin
     * page's stylesheets, so the base styles it needs are linked
     * into it, by handle, the way the public layout links its own.
     * wp_print_styles() prints a handle once, and a queue-row page
     * draws two previews, hence the memo.
     */
    private static ?string $styleTag = null;

    private static function styleTag(): string
    {
        if (self::$styleTag === null) {
            SharedAssets::registerEmailDocumentStyle();
            self::$styleTag = AssetConfig::printStyles([SharedAssets::EMAIL_DOCUMENT_STYLE]);
        }

        return self::$styleTag;
    }

    /**
     * The body wrapped in a minimal document.
     *
     * Stored bodies are fragments, not whole documents. Without a
     * charset the frame guesses the encoding and mangles anything
     * non-ASCII, and without the base stylesheet the fragment
     * inherits nothing and renders in the browser default.
     *
     * The value is escaped for the srcdoc attribute by the blade,
     * not here, so this returns the document as-is.
     */
    public function document(): string
    {
        return '<!DOCTYPE html><html><head>'
            . '<meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . self::styleTag()
            . '</head><body>'
            . $this->html
            . '</body></html>';
    }

    public function render(): string
    {
        return 'admin.components.html-preview';
    }
}
