<?php
// src/Utils/NotifierHtml.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

/**
 * Inline-styled building blocks for notifier email bodies.
 *
 * Email clients ignore stylesheets, so every rule rides inline.
 * Stock notifier content files call these while being loaded, so
 * the seeded body_html is literal markup an admin can read and
 * edit in the notifier editor. Services building conditional
 * blocks call the same methods at send time.
 *
 * A url argument may carry merge tags ({payment_link},
 * mailto:{sender_email}) or be a real URL. Anything holding a tag
 * passes through untouched so it survives to render time; real
 * URLs are escaped.
 *
 * Colors track the .tssg-btn variants in assets/css/admin.css and
 * components.css. Every rgba tint there is flattened against white
 * here, because the Word rendering engine behind Outlook on Windows
 * drops rgba and would fall back to transparent.
 */
final class NotifierHtml
{
    /** Body copy. */
    private const INK = '#1A2740';

    /** Labels and supporting lines. */
    private const MUTED = '#5E6F87';

    /** Table zebra stripe. */
    private const STRIPE = '#F5F7FA';

    /** Inline anchor. */
    private const LINK = '#2D4470';

    /** The line a divider draws. */
    private const RULE = '#D9DFE8';

    /**
     * Variant to [background, text, border], mirroring
     * .tssg-btn-* in components.css.
     */
    private const VARIANTS = [
        // Solid navy, the only filled variant.
        'primary'    => ['#1B2D4F', '#FFFFFF', '#1B2D4F'],
        // Gold outline on white.
        'secondary'  => ['#FFFFFF', '#C09A45', '#C09A45'],
        // Money in: green on a green tint with the brand gold edge.
        'money'      => ['#F0F6F3', '#2E7D4F', '#C09A45'],
        // Money out.
        'refund'     => ['#EFE9F6', '#553A7E', '#CFC8DB'],
        // Completion accent.
        'teal'       => ['#F1F6F6', '#4E8F8A', '#D3E3E2'],
        // Send / notify accent.
        'periwinkle' => ['#F1F3F9', '#5468B5', '#D4D9EC'],
        // Destructive.
        'danger'     => ['#FBF4F4', '#B84040', '#F1D9D9'],
    ];

    /**
     * Centered call to action. Geometry follows the public page
     * action buttons (.iv-pay-btn, .pv-btn) rather than the compact
     * admin .tssg-btn, since an email CTA is a primary public action.
     *
     * @param string $variant Key of VARIANTS
     */
    public static function button(
        string $url,
        string $label,
        string $variant = 'primary'
    ): RawHtml {
        [$bg, $fg, $border] = self::variant($variant);

        return RawHtml::from('<p style="text-align:center;margin:28px 0;">'
            . '<a href="' . self::url($url) . '" '
            . 'style="display:inline-block;background:' . $bg . ';'
            . 'color:' . $fg . ';border:1.5px solid ' . $border . ';'
            . 'text-decoration:none;padding:12px 24px;'
            . 'border-radius:6px;font-weight:600;'
            . 'font-family:Arial,sans-serif;font-size:15px;">'
            . $label . '</a></p>');
    }

    /**
     * Two-column detail table, label on the left and value on the
     * right. Rows alternate on --fog.
     *
     * @param array<string, string> $rows      label => value
     * @param string|null           $emphasize Label of the row
     *                                         carrying the headline
     *                                         figure
     */
    public static function table(
        array $rows,
        ?string $emphasize = null
    ): RawHtml {
        if (!$rows) {
            return RawHtml::none();
        }

        $html = '<table cellpadding="10" cellspacing="0" '
            . 'role="presentation" style="border-collapse:collapse;'
            . 'width:100%;max-width:420px;margin:20px 0;'
            . 'font-size:14px;">';

        $stripe = true;

        foreach ($rows as $label => $value) {
            $bg     = $stripe ? self::STRIPE : '#FFFFFF';
            $weight = ($emphasize !== null && $label === $emphasize)
                ? 'font-weight:700;'
                : '';

            $html .= '<tr style="background:' . $bg . ';">'
                . '<td style="color:' . self::MUTED . ';font-weight:600;">'
                . $label . '</td>'
                . '<td style="color:' . self::INK . ';text-align:right;'
                . $weight . '">' . $value . '</td>'
                . '</tr>';

            $stripe = !$stripe;
        }

        return RawHtml::from($html . '</table>');
    }

    /**
     * Tinted panel for an offer or an aside that should read as
     * separate from the surrounding copy. Body text stays ink so
     * the panel is readable at length; the variant supplies the
     * tint and the accent rule.
     *
     * Pass a tinted variant. The white-background variants
     * (primary, secondary) leave nothing to see.
     *
     * @param string $html    Markup, already escaped by the caller
     * @param string $variant Key of VARIANTS
     */
    public static function callout(
        string $html,
        string $variant = 'money'
    ): RawHtml {
        [$bg, , $border] = self::variant($variant);

        return RawHtml::from('<div style="background:' . $bg . ';'
            . 'border-left:4px solid ' . $border . ';'
            . 'border-radius:4px;padding:14px 18px;margin:24px 0;'
            . 'color:' . self::INK . ';font-size:14px;'
            . 'line-height:1.6;">' . $html . '</div>');
    }

    /**
     * Client-supplied prose reproduced inside an admin email.
     *
     * Takes plain text and owns its own escaping, unlike the other
     * builders here which receive markup. Everything reaching this
     * method came from a public form, so escaping at the boundary
     * is the only placement a caller cannot forget.
     *
     * @param string      $text        Raw, unescaped
     * @param string|null $attribution Rendered below the quote
     */
    public static function quote(
        string $text,
        ?string $attribution = null
    ): RawHtml {
        $text = trim($text);
        if ($text === '') {
            return RawHtml::none();
        }

        [$bg, , $border] = self::variant('teal');

        $html = '<blockquote style="background:' . $bg . ';'
            . 'border-left:4px solid ' . $border . ';'
            . 'border-radius:4px;margin:24px 0;padding:14px 18px;'
            . 'color:' . self::INK . ';font-size:15px;'
            . 'line-height:1.6;font-style:italic;">'
            . nl2br(esc_html($text), false);

        $attribution = trim((string) $attribution);
        if ($attribution !== '') {
            $html .= '<span style="display:block;margin-top:10px;'
                . 'font-style:normal;font-size:13px;'
                . 'color:' . self::MUTED . ';">'
                . esc_html($attribution) . '</span>';
        }

        return RawHtml::from($html . '</blockquote>');
    }

    /** Muted supporting line below the main content. */
    public static function note(string $text): RawHtml
    {
        return RawHtml::from(
            '<p style="font-size:13px;color:' . self::MUTED . ';">'
            . $text . '</p>'
        );
    }

    /**
     * A section heading inside a body: one size, set in ink.
     *
     * @param string $text Markup, already escaped by the caller
     */
    public static function heading(string $text): RawHtml
    {
        return RawHtml::from('<h2 style="font-size:20px;line-height:1.3;'
            . 'color:' . self::INK . ';margin:28px 0 12px;">' . $text . '</h2>');
    }

    /** A thin rule between two parts of a body. */
    public static function divider(): RawHtml
    {
        return RawHtml::from('<hr style="border:0;border-top:1px solid '
            . self::RULE . ';margin:28px 0;">');
    }

    /**
     * A centered picture that never draws wider than the email.
     * The address may be a merge tag, as a button's may.
     *
     * @param string $alt Plain text, escaped here
     */
    public static function image(string $url, string $alt = ''): RawHtml
    {
        return RawHtml::from('<p style="text-align:center;margin:24px 0;">'
            . '<img src="' . self::url($url) . '" alt="' . esc_attr($alt) . '" '
            . 'style="max-width:100%;height:auto;border:0;"></p>');
    }

    /**
     * A bulleted list.
     *
     * @param string[] $items Markup, already escaped by the caller
     */
    public static function bullets(array $items): RawHtml
    {
        if (!$items) {
            return RawHtml::none();
        }

        return RawHtml::from('<ul style="margin:16px 0;padding-left:24px;">'
            . '<li>' . implode('</li><li>', $items) . '</li></ul>');
    }

    /** @return string[] The keys button() and callout() take as a variant. */
    public static function variants(): array
    {
        return array_keys(self::VARIANTS);
    }

    /**
     * Each variant's [background, text, border], for the email
     * editor to draw a button and a callout in the colors they are
     * sent in.
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function variantColors(): array
    {
        return self::VARIANTS;
    }

    /** Inline link for an entity reference inside a sentence. */
    public static function link(
        string $url,
        string $label
    ): RawHtml {
        return RawHtml::from(
            '<a href="' . self::url($url) . '" '
            . 'style="color:' . self::LINK . ';">' . $label . '</a>'
        );
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private static function variant(string $key): array
    {
        return self::VARIANTS[$key] ?? self::VARIANTS['primary'];
    }

    /**
     * Merge tags survive verbatim; anything else is a real URL and
     * gets escaped.
     *
     * The test is "holds a tag anywhere", not "starts with one":
     * esc_url strips braces, so mailto:{sender_email} would reach
     * the recipient as mailto:sender_email.
     */
    private static function url(string $url): string
    {
        return str_contains($url, '{') ? $url : esc_url($url);
    }
}
