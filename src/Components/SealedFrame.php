<?php
// src/Components/SealedFrame.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\Support\HtmlString;
use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Enqueue\AssetConfig;
use TSSG\Works\Bootstrap\Enqueue\SharedAssets;

/**
 * A sandboxed frame for markup the page around it must not trust:
 * what an operator wrote and Works stored, and what someone outside
 * sent.
 *
 * Such markup is never echoed into an admin page. Escaping it is not
 * the answer, because it is markup and is to be seen as it was
 * written. Filtering it is not the answer alone, because every gap
 * in a filter is a hole. Containment is: the frame draws the real
 * thing and the browser refuses to let it do anything. The frame
 * also isolates layout, so an unclosed tag cannot disturb the page.
 * srcdoc carries the whole document, so the frame asks no server
 * for it and has no address to guess or share.
 *
 * policy says how far the content is trusted, and there are three.
 *
 * own is Works' own stored markup, a notifier's or a campaign's
 * body. The frame carries a bare sandbox attribute, the most
 * restrictive form there is: no script, no form, no popup, no
 * navigating the page, and an origin of its own, so nothing inside
 * can reach the admin document. Its document links Works' email
 * stylesheet. The page cannot see into such a frame either, so it
 * keeps a fixed height.
 *
 * mail and mail-pictures are markup from outside. Their sandbox
 * reads allow-same-origin allow-popups allow-popups-to-escape-sandbox,
 * and each token is there for one reason:
 *
 *   allow-same-origin
 *       lets the page around the frame reach the frame's document,
 *       to measure it and fit the frame to the email. It gives the
 *       content no power: an origin is of use only to script, and
 *       nothing in the frame can run.
 *   allow-popups
 *       lets a link open in a new tab. Without it a link in the
 *       email does nothing when it is pressed.
 *   allow-popups-to-escape-sandbox
 *       lets that tab be an ordinary page. Without it the site a
 *       link leads to opens sandboxed as well, its own script off,
 *       and looks broken.
 *
 * Three tokens are never there, on any policy, and adding one
 * reopens what this component exists to close:
 *
 *   allow-scripts
 *       script from an email would run as the person reading it,
 *       with their session, and beside allow-same-origin it could
 *       take the sandbox off the frame it runs in.
 *   allow-forms
 *       a form in an email could send what a person types into it,
 *       or a press on its button, to whoever wrote the email.
 *   allow-top-navigation, in either of its forms
 *       a link could put a look-alike page where Works was.
 *
 * No other token (modals, downloads, pointer lock, presentation,
 * orientation lock) has a use in an email, so none is given.
 *
 * A mail policy's document carries a content policy as the first
 * thing after its charset, default-src 'none'; img-src data:;
 * style-src 'unsafe-inline': it loads nothing from outside, no
 * picture, font, stylesheet, frame or media. That, and not any
 * cleaning of the markup, is what keeps a remote picture from
 * telling its sender the email was opened. Style written in the
 * email is allowed because an email is styled by nothing else, and
 * a picture written into the markup itself (data:) because it asks
 * nobody for anything. mail-pictures is the same with https: added
 * to img-src, for an email whose reader asked to see its pictures.
 * The document also sends no referrer, so the admin address does
 * not ride a link or a picture, and its base target makes a link a
 * new tab.
 *
 * fit grows a frame the page can reach to the height of its content
 * and draws a document wider than the frame smaller, as a phone's
 * mail app does (sealed-frame.js). It does nothing for own.
 *
 * There is deliberately no raw fallback. Empty content draws
 * nothing, and a policy the component does not know is read as
 * mail, the one that trusts least.
 *
 * Usage:
 *   <x-tssg.sealed-frame :html="$stored" title="Message body preview" policy="own" />
 *   <x-tssg.sealed-frame :html="$cleaned" title="Email from Dana Whitfield" />
 *   SealedFrame::document($cleaned, SealedFrame::POLICY_PICTURES)
 */
class SealedFrame extends Component
{
    public const POLICY_OWN      = 'own';
    public const POLICY_MAIL     = 'mail';
    public const POLICY_PICTURES = 'mail-pictures';

    /** The sandbox of markup from outside. The class docblock says why each token is there. */
    private const MAIL_SANDBOX = 'allow-same-origin allow-popups allow-popups-to-escape-sandbox';

    /** What a mail policy's document may load: nothing, then pictures at their reader's asking. */
    private const CONTENT_POLICIES = [
        self::POLICY_MAIL     => "default-src 'none'; img-src data:; style-src 'unsafe-inline'",
        self::POLICY_PICTURES => "default-src 'none'; img-src data: https:; style-src 'unsafe-inline'",
    ];

    /**
     * How an email's words stand where the email itself says
     * nothing: a plain one would otherwise be drawn in the browser's
     * default serif against the frame's edge. A long address wraps
     * in running text; a table keeps the widths it was given.
     */
    private const MAIL_BODY_STYLE = 'margin:0;padding:12px 14px;background:#ffffff;color:#1a2740;'
        . 'font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;'
        . 'font-size:14px;line-height:1.5;overflow-wrap:break-word;';

    public string $html;
    public string $title;
    public string $policy;
    public bool   $fit;

    public function __construct(
        ?string $html   = '',
        string  $title  = 'Message',
        string  $policy = self::POLICY_MAIL,
        bool    $fit    = true
    ) {
        $this->html   = (string) $html;
        $this->title  = $title;
        $this->policy = self::policy($policy);
        $this->fit    = $fit;
    }

    public function hasContent(): bool
    {
        return trim($this->html) !== '';
    }

    /** A bare sandbox attribute, with no token at all. */
    public function isBare(): bool
    {
        return $this->policy === self::POLICY_OWN;
    }

    public function sandbox(): string
    {
        return self::sandboxOf($this->policy);
    }

    /** Only a frame the page can reach can be fitted to its content. */
    public function fits(): bool
    {
        return $this->fit && !$this->isBare();
    }

    /**
     * The document as the srcdoc attribute carries it.
     *
     * A mail policy's is encoded here, every ampersand included, so
     * the frame's parser reads back the document as it was built:
     * text an email escaped stays text. The template's own escape
     * leaves an entity it finds alone, which would turn such text
     * back into markup inside the frame. own's document goes
     * through that escape as it always has.
     */
    public function srcdoc(): HtmlString|string
    {
        $document = self::document($this->html, $this->policy);

        if ($this->isBare()) {
            return $document;
        }

        return new HtmlString(htmlspecialchars($document, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true));
    }

    public function render(): string
    {
        return 'admin.components.sealed-frame';
    }

    // -- For a handler that answers a frame's document

    /**
     * The markup wrapped in the whole document its policy calls for,
     * for the frame's srcdoc: the component's own, and the answer a
     * handler gives TSSGSealedFrame.redraw() (Show pictures).
     *
     * What arrives is a fragment. Without a charset the frame
     * guesses the encoding and mangles anything that is not ASCII.
     * A mail policy's document opens with its charset and its
     * content policy, in that order and nothing before them:
     * redraw() draws no document that opens otherwise
     * (sealed-frame.js, MAIL_OPENING).
     */
    public static function document(string $html, string $policy = self::POLICY_MAIL): string
    {
        $policy = self::policy($policy);

        if ($policy === self::POLICY_OWN) {
            return '<!DOCTYPE html><html><head>'
                . '<meta charset="utf-8">'
                . '<meta name="viewport" content="width=device-width,initial-scale=1">'
                . self::styleTag()
                . '</head><body>'
                . $html
                . '</body></html>';
        }

        return '<!DOCTYPE html><html><head>'
            . '<meta charset="utf-8">'
            . '<meta http-equiv="Content-Security-Policy" content="' . self::CONTENT_POLICIES[$policy] . '">'
            . '<meta name="referrer" content="no-referrer">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<base target="_blank">'
            . '</head><body style="' . self::MAIL_BODY_STYLE . '">'
            . $html
            . '</body></html>';
    }

    /** The sandbox tokens of a policy; none for own, whose attribute is bare. */
    public static function sandboxOf(string $policy): string
    {
        return self::policy($policy) === self::POLICY_OWN ? '' : self::MAIL_SANDBOX;
    }

    // -- Internal

    private static function policy(string $policy): string
    {
        return in_array($policy, [self::POLICY_OWN, self::POLICY_MAIL, self::POLICY_PICTURES], true)
            ? $policy
            : self::POLICY_MAIL;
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
}
