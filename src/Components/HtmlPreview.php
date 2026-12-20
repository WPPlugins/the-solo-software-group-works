<?php
// src/Components/HtmlPreview.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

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
 * the field is that it is markup. Containment is, and the frame
 * that contains it is x-tssg.sealed-frame under its own policy: a
 * bare sandbox attribute, the most restrictive form, and a document
 * that links Works' email stylesheet (SealedFrame says why at
 * length). This component is that frame for a stored body, under
 * the name and the look the messaging pages have always had.
 *
 * Containment beats filtering here. wp_kses_post() would strip
 * style blocks and any tag it does not know, so the preview would
 * stop matching what the client actually received, and every gap
 * in the allowlist would be a hole. The frame renders the real
 * thing and the browser refuses to execute it either way.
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

    public function render(): string
    {
        return 'admin.components.html-preview';
    }
}
