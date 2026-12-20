<?php
// src/Utils/EmailBody.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

/**
 * An email body as the email editor reads it and as a model keeps
 * it (MAIL.md, Part 27, conversation 3).
 *
 * The stored body stays markup, body_html, as every sender and
 * every reader of it expects. The editor's view of it is a list of
 * blocks: a paragraph, a heading, a button, a picture, a table, a
 * list, a rule. blocks() cuts a body into that list without
 * rewriting a byte. A block is its own stretch of the body, split
 * into the parts a person changes (the words, a link's address, a
 * picture's) and the parts between them (the layout), and every
 * part joined end to end is the body again. Markup the editor does
 * not know is a block too, shown as it is and changed only as
 * markup.
 *
 * clean() is what a model's sanitizer and the autosave boundary
 * call before a body is stored. A body is operator-authored markup
 * (HtmlPreview), so the rule is the one the field has always had,
 * wp_kses_post(), applied to no more than what changed:
 *
 *   - a block whose bytes the stored body already holds is kept as
 *     it is, so a body saved untouched is the body it was;
 *   - a block the editor draws, whose every layout tag is one the
 *     stored body holds or one NotifierHtml writes, keeps its
 *     layout and has its words cleaned to what the editor allows:
 *     bold, italic, a link and a line break;
 *   - anything else is cleaned whole, as the field always was.
 *
 * A tag is known by its own text with the values a person may
 * change (a link's address, a picture's address and description)
 * left out, so changing where a button leads does not make its
 * layout new.
 *
 * A body read from a request has been through wp_kses_post()
 * before it comes here (HandlesSaveSequence::postedFieldValue()),
 * and that spells a tag its own way: a style loses its last
 * semicolon, and the attributes may be put in another order. So a
 * stored block is known under both spellings, and so is each of
 * its tags, and what is kept is the stored one. That holds only
 * where the two differ in spelling alone. A block WordPress would
 * take something out of (a handler, a style it does not allow) is
 * not known by what is left, so nothing it took out of a posted
 * body is put back.
 *
 * Nothing here reads a request or holds state.
 * bin/smoke/email-body.php proves it on every stock notifier.
 */
final class EmailBody
{
    /** Elements with no content and no closing tag. */
    private const VOID = [
        'br', 'hr', 'img', 'input', 'meta', 'link', 'area', 'base',
        'col', 'embed', 'source', 'track', 'wbr',
    ];

    /** Elements whose content is never markup, taken whole. */
    private const SEALED = ['script', 'style', 'textarea', 'title', 'xmp', 'noscript', 'iframe'];

    /** The start tags that end an open paragraph, as a browser reads them. */
    private const ENDS_PARAGRAPH = [
        'address', 'article', 'aside', 'blockquote', 'div', 'dl',
        'fieldset', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5',
        'h6', 'header', 'hr', 'main', 'nav', 'ol', 'p', 'pre',
        'section', 'table', 'ul',
    ];

    /** Bold and italic, as the editor and older bodies spell them. */
    private const MARKS = ['strong', 'b', 'em', 'i'];

    /**
     * Elements that sit inside a line of words. A run of them
     * outside any block is a paragraph with no tag around it; one
     * the editor cannot change makes that run markup.
     */
    private const PHRASING = [
        'a', 'strong', 'b', 'em', 'i', 'br', 'u', 's', 'span',
        'small', 'sub', 'sup', 'code', 'font', 'abbr', 'cite', 'q',
        'mark', 'label',
    ];

    /** Where a link may lead. A picture loads over the web only. */
    private const LINK_SCHEMES  = ['http', 'https', 'mailto', 'tel', 'sms'];
    private const IMAGE_SCHEMES = ['http', 'https'];

    /** Stands in a tag's key where a value a person may change was. */
    private const BLANK = "\0";

    // -- Reading

    /**
     * The body as the editor's blocks, in order. Each block is
     * ['type' => string, 'parts' => list] and the hints its type
     * draws with (look, level, variant, ordered). A part is
     * ['k' => kind, 'v' => its bytes]: 'f' is layout and never
     * changes, 'inline' is words with their marks, 'url' a link's
     * or a picture's address, 'attr' a picture's description. A
     * part of a table or a list carries its 'row', and a cell its
     * 'col'; an address or a description its 'name'.
     *
     * Types: text, heading, button, image, table, list, panel,
     * divider, html (markup the editor does not draw) and gap
     * (the space between two blocks).
     *
     * @return list<array<string, mixed>>
     */
    public static function blocks(string $html): array
    {
        $nodes  = self::tree($html);
        $count  = count($nodes);
        $blocks = [];

        for ($i = 0; $i < $count; $i++) {
            $node = $nodes[$i];

            if (self::isSpace($html, $node)) {
                $blocks[] = ['type' => 'gap', 'parts' => [self::fixed($html, $node['start'], $node['end'])]];
                continue;
            }

            if (!self::isPhrasing($node)) {
                self::push($blocks, self::block($html, $node));
                continue;
            }

            // Words outside any block run on until a block begins.
            // The space after the last of them is the gap that
            // follows, not part of the run.
            $last = $i;
            while ($last + 1 < $count && self::isPhrasing($nodes[$last + 1])) {
                $last++;
            }
            while ($last > $i && self::isSpace($html, $nodes[$last])) {
                $last--;
            }

            $run   = array_slice($nodes, $i, $last - $i + 1);
            $start = $run[0]['start'];
            $end   = $run[count($run) - 1]['end'];

            self::push($blocks, self::isInline($html, $run)
                ? ['type' => 'text', 'look' => 'plain', 'parts' => [['k' => 'inline', 'v' => substr($html, $start, $end - $start)]]]
                : self::markup($html, $start, $end));

            $i = $last;
        }

        return $blocks;
    }

    /** A block's bytes: its parts, end to end. */
    public static function source(array $block): string
    {
        return implode('', array_column($block['parts'], 'v'));
    }

    /**
     * The blocks the editor offers to add, each as blocks() reads
     * what NotifierHtml writes for it, so a block added in the
     * editor is the block a stock notifier carries. 'button' and
     * 'panel' are keyed by variant. 'link' is the tag around words
     * that lead somewhere, cut where its address goes.
     *
     * @return array<string, mixed>
     */
    public static function palette(): array
    {
        static $palette = null;

        if ($palette !== null) {
            return $palette;
        }

        $one = static fn(string $html): array => self::blocks($html)[0];

        $buttons = [];
        $panels  = [];
        foreach (NotifierHtml::variants() as $variant) {
            $buttons[$variant] = $one((string) NotifierHtml::button('', 'Button', $variant));
            $panels[$variant]  = $one((string) NotifierHtml::callout('', $variant));
        }

        return $palette = [
            'text'      => $one('<p></p>'),
            'heading'   => $one((string) NotifierHtml::heading('')),
            'button'    => $buttons,
            'image'     => $one((string) NotifierHtml::image('', '')),
            'table'     => $one((string) NotifierHtml::table(['Label' => 'Value', 'Label 2' => 'Value'])),
            'list'      => $one((string) NotifierHtml::bullets([''])),
            'divider'   => $one((string) NotifierHtml::divider()),
            'note'      => $one((string) NotifierHtml::note('')),
            'panel'     => $panels,
            'signature' => $one('<p>{signoff}</p>'),
            'link'      => explode(self::BLANK, self::key(self::linkOpen(''))),
        ];
    }

    // -- Keeping

    /**
     * A posted body made fit to store, against the body stored now
     * ('' for a new record). The class docblock gives the rule.
     */
    public static function clean(string $posted, string $stored): string
    {
        $posted = trim($posted);

        if ($posted === '') {
            return '';
        }

        [$kept, $known] = self::held(self::blocks($stored));

        $known += self::written();
        $out    = '';

        foreach (self::blocks($posted) as $block) {
            $source = self::source($block);

            if ($block['type'] === 'gap') {
                $out .= $source;
                continue;
            }

            if (isset($kept[$source])) {
                $out .= $kept[$source];
                continue;
            }

            $drawn = $block['type'] === 'html' ? null : self::redraw($block, $known);

            $out .= $drawn ?? wp_kses_post($source);
        }

        return $out;
    }

    /**
     * What a posted body is held against: each block's bytes and
     * each tag's key, as they are stored and as WordPress spells
     * them, every one leading to the stored spelling.
     *
     * @param list<array<string, mixed>> $blocks
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private static function held(array $blocks): array
    {
        $kept    = [];
        $known   = [];
        $sources = [];

        foreach ($blocks as $block) {
            if ($block['type'] === 'gap') {
                continue;
            }

            $source        = self::source($block);
            $kept[$source] = $source;
            $sources[]     = $source;
            $known        += self::keys($source);
        }

        // The stored spelling is settled for every block before the
        // other one is added, so a block stored both ways is each
        // kept as it is.
        foreach ($sources as $source) {
            $plain = wp_kses_post($source);
            $keys  = $plain === $source ? null : self::respelling($source, $plain);

            if ($keys === null) {
                continue;
            }

            $kept[$plain] ??= $source;
            $known         += $keys;
        }

        return [$kept, $known];
    }

    /**
     * Each tag's key in $plain against its key in $raw, when $plain
     * is $raw spelled another way with nothing taken out: token for
     * token the same words, and tags of one name with the same
     * attributes in whatever order, since WordPress may sort them,
     * each value the same as it is read (read()). Null when the two
     * differ by more than that.
     *
     * @return array<string, string>|null
     */
    private static function respelling(string $raw, string $plain): ?array
    {
        $from = self::tokens($raw);
        $to   = self::tokens($plain);

        if (count($from) !== count($to)) {
            return null;
        }

        $keys = [];

        foreach ($from as $i => $token) {
            if ($token['t'] !== $to[$i]['t']) {
                return null;
            }

            $a = substr($raw, $token['s'], $token['e'] - $token['s']);
            $b = substr($plain, $to[$i]['s'], $to[$i]['e'] - $to[$i]['s']);

            if ($token['t'] === 'other') {
                if ($a !== $b) {
                    return null;
                }
                continue;
            }

            if ($token['t'] === 'text') {
                if ($a !== $b && self::read('', $a) !== self::read('', $b)) {
                    return null;
                }
                continue;
            }

            if ($a !== $b && !self::sameTag($a, $b)) {
                return null;
            }

            $keys[self::key($b)] ??= self::key($a);
        }

        return $keys;
    }

    /** Whether two tags are one tag spelled two ways (respelling()). */
    private static function sameTag(string $a, string $b): bool
    {
        if (self::name($a) !== self::name($b)) {
            return false;
        }

        $mine   = self::attrs($a);
        $theirs = self::attrs($b);

        if (count($mine) !== count($theirs) || array_diff_key($mine, $theirs)) {
            return false;
        }

        foreach ($mine as $name => $attr) {
            if (self::read($name, $attr['v']) !== self::read($name, $theirs[$name]['v'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * A value as it is read, whatever its spelling: its entities
     * decoded and, for a style, its declarations without the space
     * and the last semicolon around them.
     */
    private static function read(string $name, string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if ($name !== 'style') {
            return $value;
        }

        return implode(';', array_filter(
            array_map('trim', explode(';', $value)),
            static fn(string $declaration): bool => $declaration !== ''
        ));
    }

    /**
     * A drawn block with its words and addresses cleaned and its
     * layout in the stored spelling, or null when a layout tag is
     * neither the stored body's nor NotifierHtml's, which leaves
     * the block to the whole-field rule.
     *
     * @param array<string, string> $known a tag's key => that key as it is stored
     */
    private static function redraw(array $block, array $known): ?string
    {
        $source = '';
        $words  = [];

        foreach ($block['parts'] as $part) {
            if ($part['k'] === 'inline') {
                $words[] = [strlen($source), strlen($source) + strlen($part['v'])];
            }
            $source .= $part['v'];
        }

        $out = '';

        foreach (self::tokens($source) as $token) {
            $raw     = substr($source, $token['s'], $token['e'] - $token['s']);
            $inWords = self::within($words, $token['s'], $token['e']);

            if ($token['t'] === 'text') {
                if (!$inWords && trim($raw) !== '') {
                    return null;
                }
                $out .= $inWords ? self::words($raw) : $raw;
                continue;
            }

            // A comment is not something the editor draws: blocks()
            // reads a block that holds one as markup, so none is met
            // here unless the two fall out of step.
            if ($token['t'] === 'other') {
                return null;
            }

            $key     = self::key($raw);
            $isKnown = isset($known[$key]);

            if ($isKnown && $known[$key] !== $key) {
                $raw = self::spelled($raw, $known[$key]);
            }

            if ($inWords) {
                $out .= self::mark($token, $raw, $isKnown);
                continue;
            }

            if (!$isKnown) {
                return null;
            }

            $out .= self::values($raw);
        }

        return $out;
    }

    /**
     * A tag among the words. A mark and a line break carry no
     * attribute (isInline()), so they pass as written. A link keeps
     * its own tag where that tag is known, and is otherwise written
     * as NotifierHtml writes one, around its cleaned address.
     */
    private static function mark(array $token, string $raw, bool $isKnown): string
    {
        if ($token['name'] !== 'a' || $token['t'] === 'close') {
            return $raw;
        }

        if ($isKnown) {
            return self::values($raw);
        }

        $href = self::attrs($raw)['href'] ?? null;

        return self::linkOpen($href === null ? '' : self::address($href['v'], self::LINK_SCHEMES));
    }

    /** NotifierHtml's link tag, opened around an address that is already clean. */
    private static function linkOpen(string $address): string
    {
        $link = (string) NotifierHtml::link('{}', '');

        return str_replace('{}', $address, substr($link, 0, -strlen('</a>')));
    }

    /**
     * A known tag with the values a person may change cleaned where
     * they stand: a link's address, a picture's address and its
     * description. Every other byte of the tag is kept.
     */
    private static function values(string $tag): string
    {
        $name  = self::name($tag);
        $attrs = self::attrs($tag);
        $swaps = [];

        if ($name === 'a' && isset($attrs['href']) && $attrs['href']['q'] !== '') {
            $swaps[] = $attrs['href'] + ['to' => self::address($attrs['href']['v'], self::LINK_SCHEMES)];
        }

        if ($name === 'img') {
            if (isset($attrs['src']) && $attrs['src']['q'] !== '') {
                $swaps[] = $attrs['src'] + ['to' => self::address($attrs['src']['v'], self::IMAGE_SCHEMES)];
            }
            if (isset($attrs['alt']) && $attrs['alt']['q'] !== '') {
                // sanitize_text_field() spells a bracket that is no
                // tag as an entity, so its answer is read once more
                // before it is spelled for the attribute.
                $swaps[] = $attrs['alt'] + ['to' => self::attribute(self::decoded(sanitize_text_field(self::decoded($attrs['alt']['v']))))];
            }
        }

        usort($swaps, static fn(array $a, array $b): int => $b['s'] <=> $a['s']);

        foreach ($swaps as $swap) {
            $tag = substr($tag, 0, $swap['s']) . $swap['to'] . substr($tag, $swap['e']);
        }

        return $tag;
    }

    /**
     * An address fit for an attribute, or '' for one that may not
     * be kept. A merge tag at the front stands for the whole
     * address and is filled at send time, so it passes; anything
     * else names a scheme a link or a picture may use. An address
     * typed with no scheme (example.com/prices, or a host and its
     * port) is read as https, since a mail app would otherwise read
     * it as a path of its own. One that holds a merge tag further
     * in (mailto:{email}) keeps its braces, which esc_url_raw()
     * would strip.
     *
     * @param string[] $schemes
     */
    private static function address(string $value, array $schemes): string
    {
        $url = (string) preg_replace('/[\x00-\x20\x7F"\'<>`\\\\]+/', '', self::decoded($value));

        if ($url === '') {
            return '';
        }

        if (!in_array($url[0], ['{', '#', '/'], true)) {
            $scheme = preg_match('/^([a-zA-Z][a-zA-Z0-9+\-]*):/', $url, $m) ? strtolower($m[1]) : '';

            if ($scheme === '') {
                $url = 'https://' . $url;
            } elseif (!in_array($scheme, $schemes, true)) {
                return '';
            }
        }

        if (!str_contains($url, '{')) {
            $url = esc_url_raw($url);
        }

        return self::attribute($url);
    }

    /** Words made safe to sit between tags: a stray bracket or ampersand is spelled out. */
    private static function words(string $text): string
    {
        $text = (string) preg_replace(
            '/&(?!(?:[a-zA-Z][a-zA-Z0-9]{1,31}|#[0-9]{1,7}|#[xX][0-9a-fA-F]{1,6});)/',
            '&amp;',
            $text
        );

        return str_replace(['<', '>'], ['&lt;', '&gt;'], $text);
    }

    private static function decoded(string $value): string
    {
        return trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function attribute(string $value): string
    {
        return str_replace(
            ['&', '"', "'", '<', '>'],
            ['&amp;', '&quot;', '&#39;', '&lt;', '&gt;'],
            $value
        );
    }

    /** @param list<array{0: int, 1: int}> $ranges */
    private static function within(array $ranges, int $start, int $end): bool
    {
        foreach ($ranges as [$from, $to]) {
            if ($start >= $from && $end <= $to) {
                return true;
            }
        }

        return false;
    }

    // -- Known tags

    /**
     * The key of every tag in a stretch of markup, each under
     * itself: the spelling it is known and kept in.
     *
     * @return array<string, string>
     */
    private static function keys(string $html): array
    {
        $keys = [];

        foreach (self::tokens($html) as $token) {
            if ($token['t'] === 'open' || $token['t'] === 'void' || $token['t'] === 'close') {
                $key        = self::key(substr($html, $token['s'], $token['e'] - $token['s']));
                $keys[$key] = $key;
            }
        }

        return $keys;
    }

    /**
     * The key of every tag NotifierHtml writes and the editor
     * adds, in every variant and under both spellings (held()):
     * what a new block may be made of.
     *
     * @return array<string, string>
     */
    private static function written(): array
    {
        static $known = null;

        if ($known !== null) {
            return $known;
        }

        $blocks = self::blocks(
            '<p></p><strong></strong><em></em><br>' . self::linkOpen('') . '</a>'
            . NotifierHtml::table(['Label' => 'Value', 'Label 2' => 'Value'], 'Label')
            . NotifierHtml::quote('Words')
        );

        foreach (self::palette() as $name => $entry) {
            if ($name === 'link') {
                continue;
            }
            foreach (isset($entry['parts']) ? [$entry] : $entry as $block) {
                $blocks[] = $block;
            }
        }

        return $known = self::held($blocks)[1];
    }

    /**
     * A tag's text with the values a person may change left out: a
     * link's address, a picture's address and description. A value
     * with no quotes around it is part of the key, since nothing
     * could be put in its place without risk to the tag.
     */
    private static function key(string $tag): string
    {
        foreach (self::changeable($tag) as $cut) {
            $tag = substr($tag, 0, $cut['s']) . self::BLANK . substr($tag, $cut['e']);
        }

        return $tag;
    }

    /**
     * A tag written as the key it is known under spells it, around
     * its own values, each put where the key has that attribute:
     * what turns a tag back into the stored spelling. The tag as it
     * is, where the two do not hold the same values to change.
     */
    private static function spelled(string $tag, string $key): string
    {
        $values = self::changeable($tag);
        $slots  = self::changeable($key);

        if (count($values) !== count($slots) || array_diff_key($values, $slots)) {
            return $tag;
        }

        foreach ($slots as $name => $slot) {
            $key = substr($key, 0, $slot['s']) . $values[$name]['v'] . substr($key, $slot['e']);
        }

        return $key;
    }

    /**
     * The values in a tag that a person may change, by attribute,
     * the last in the tag first so each can be cut out or filled
     * without moving the ones before it: a link's quoted address,
     * a picture's quoted address and description.
     *
     * @return array<string, array{v: string, s: int, e: int, q: string}>
     */
    private static function changeable(string $tag): array
    {
        $name  = self::name($tag);
        $names = $name === 'a' ? ['href'] : ($name === 'img' ? ['src', 'alt'] : []);

        if (!$names || str_starts_with($tag, '</')) {
            return [];
        }

        $attrs = self::attrs($tag);
        $found = [];

        foreach ($names as $attr) {
            if (isset($attrs[$attr]) && $attrs[$attr]['q'] !== '') {
                $found[$attr] = $attrs[$attr];
            }
        }

        uasort($found, static fn(array $a, array $b): int => $b['s'] <=> $a['s']);

        return $found;
    }

    // -- Blocks

    /**
     * Add a block to the list. Markup beside markup is one block,
     * with the gap between them, so a stretch the editor does not
     * draw is one frame on the page and not one a tag.
     */
    private static function push(array &$blocks, array $block): void
    {
        $last = count($blocks) - 1;

        if ($block['type'] === 'html' && $last >= 0) {
            $before = $blocks[$last]['type'] === 'gap' ? $last - 1 : $last;

            if ($before >= 0 && $blocks[$before]['type'] === 'html') {
                $joined = '';
                for ($i = $before; $i <= $last; $i++) {
                    $joined .= self::source($blocks[$i]);
                }

                array_splice($blocks, $before);
                $blocks[] = ['type' => 'html', 'parts' => [['k' => 'f', 'v' => $joined . self::source($block)]]];

                return;
            }
        }

        $blocks[] = $block;
    }

    /** One top-level node as the block it is. */
    private static function block(string $html, array $node): array
    {
        if ($node['kind'] !== 'el') {
            return self::markup($html, $node['start'], $node['end']);
        }

        $name = $node['name'];

        if ($name === 'p') {
            return self::paragraph($html, $node);
        }

        if (preg_match('/^h([1-6])$/', $name, $level) && self::isInline($html, $node['kids'])) {
            return ['type' => 'heading', 'level' => (int) $level[1], 'parts' => self::cut($html, $node, [self::inner($node)])];
        }

        if ($name === 'hr') {
            return ['type' => 'divider', 'parts' => [self::fixed($html, $node['start'], $node['end'])]];
        }

        if ($name === 'img') {
            return self::picture($html, $node, $node, null);
        }

        if ($name === 'ul' || $name === 'ol') {
            return self::rows($html, $node, 'list', ['ordered' => $name === 'ol']);
        }

        if ($name === 'table') {
            return self::rows($html, $node, 'table', []);
        }

        if (($name === 'div' || $name === 'blockquote') && !$node['implied'] && self::isInline($html, $node['kids'])) {
            return [
                'type'  => 'panel',
                'look'  => $name === 'div' ? 'callout' : 'quote',
                'parts' => self::cut($html, $node, [self::inner($node)]),
            ];
        }

        return self::markup($html, $node['start'], $node['end']);
    }

    /** A paragraph: a button, a picture, or words. */
    private static function paragraph(string $html, array $node): array
    {
        $kids = array_values(array_filter($node['kids'], static fn(array $kid): bool => !self::isSpace($html, $kid)));
        $only = count($kids) === 1 && $kids[0]['kind'] === 'el' ? $kids[0] : null;

        if ($only !== null && $only['name'] === 'a' && !$only['implied']) {
            $tag   = self::open($html, $only);
            $attrs = self::attrs($tag);
            $inner = array_values(array_filter($only['kids'], static fn(array $kid): bool => !self::isSpace($html, $kid)));

            if (count($inner) === 1 && $inner[0]['kind'] === 'el' && $inner[0]['name'] === 'img') {
                return self::picture($html, $node, $inner[0], $only);
            }

            $style = strtolower((string) preg_replace('/\s+/', '', $attrs['style']['v'] ?? ''));

            if (str_contains($style, 'display:inline-block')
                && isset($attrs['href']) && $attrs['href']['q'] !== ''
                && self::isInline($html, $only['kids'], false)
            ) {
                return [
                    'type'    => 'button',
                    'variant' => self::variant($tag),
                    'parts'   => self::cut($html, $node, [
                        self::value($only, $attrs['href'], 'url', 'url'),
                        self::inner($only),
                    ]),
                ];
            }
        }

        if ($only !== null && $only['name'] === 'img') {
            return self::picture($html, $node, $only, null);
        }

        if (!self::isInline($html, $node['kids'])) {
            return self::markup($html, $node['start'], $node['end']);
        }

        return [
            'type'  => 'text',
            'look'  => self::open($html, $node) === self::noteOpen() ? 'note' : 'plain',
            'parts' => self::cut($html, $node, [self::inner($node)]),
        ];
    }

    /**
     * A picture, alone or inside a paragraph, with the link around
     * it where it has one. Its address must be quoted to be a part
     * a person changes; a picture with none is markup.
     */
    private static function picture(string $html, array $outer, array $img, ?array $link): array
    {
        $attrs = self::attrs(self::open($html, $img));

        if (!isset($attrs['src']) || $attrs['src']['q'] === '') {
            return self::markup($html, $outer['start'], $outer['end']);
        }

        $slots = [];

        if ($link !== null) {
            $href = self::attrs(self::open($html, $link))['href'] ?? null;
            if ($href !== null && $href['q'] !== '') {
                $slots[] = self::value($link, $href, 'url', 'link');
            }
        }

        $slots[] = self::value($img, $attrs['src'], 'url', 'src');

        if (isset($attrs['alt']) && $attrs['alt']['q'] !== '') {
            $slots[] = self::value($img, $attrs['alt'], 'attr', 'alt');
        }

        return ['type' => 'image', 'parts' => self::cut($html, $outer, $slots)];
    }

    /**
     * A table or a list: rows of cells whose words a person
     * changes. A table whose cell holds anything but words (a table
     * inside a table, a paragraph) is markup, and so is a list
     * with anything but items in it.
     *
     * @param array<string, mixed> $hints
     */
    private static function rows(string $html, array $node, string $type, array $hints): array
    {
        $rows  = [];
        $slots = [];

        $lines = $type === 'table' ? self::tableRows($html, $node) : self::listItems($html, $node);

        if ($lines === null || $node['implied']) {
            return self::markup($html, $node['start'], $node['end']);
        }

        foreach ($lines as $row => $line) {
            $rows[] = [$line['start'], $line['end']];

            foreach ($line['cells'] as $col => $cell) {
                if (!self::isInline($html, $cell['kids'])) {
                    return self::markup($html, $node['start'], $node['end']);
                }
                $slots[] = self::inner($cell) + ['row' => $row, 'col' => $col];
            }
        }

        if (!$slots) {
            return self::markup($html, $node['start'], $node['end']);
        }

        return ['type' => $type] + $hints + ['parts' => self::cut($html, $node, $slots, $rows)];
    }

    /** @return list<array{start: int, end: int, cells: list<array>}>|null */
    private static function tableRows(string $html, array $table): ?array
    {
        $rows = [];

        foreach ($table['kids'] as $kid) {
            if (self::isSpace($html, $kid)) {
                continue;
            }
            if ($kid['kind'] !== 'el') {
                return null;
            }

            if (in_array($kid['name'], ['thead', 'tbody', 'tfoot'], true)) {
                $inner = self::tableRows($html, $kid);
                if ($inner === null) {
                    return null;
                }
                $rows = array_merge($rows, $inner);
                continue;
            }

            if ($kid['name'] !== 'tr') {
                return null;
            }

            $cells = [];
            foreach ($kid['kids'] as $cell) {
                if (self::isSpace($html, $cell)) {
                    continue;
                }
                if ($cell['kind'] !== 'el' || !in_array($cell['name'], ['td', 'th'], true)) {
                    return null;
                }
                $cells[] = $cell;
            }

            $rows[] = ['start' => $kid['start'], 'end' => $kid['end'], 'cells' => $cells];
        }

        return $rows;
    }

    /** @return list<array{start: int, end: int, cells: list<array>}>|null */
    private static function listItems(string $html, array $list): ?array
    {
        $rows = [];

        foreach ($list['kids'] as $kid) {
            if (self::isSpace($html, $kid)) {
                continue;
            }
            if ($kid['kind'] !== 'el' || $kid['name'] !== 'li') {
                return null;
            }
            $rows[] = ['start' => $kid['start'], 'end' => $kid['end'], 'cells' => [$kid]];
        }

        return $rows;
    }

    /** A stretch of the body the editor does not draw. */
    private static function markup(string $html, int $start, int $end): array
    {
        return ['type' => 'html', 'parts' => [self::fixed($html, $start, $end)]];
    }

    /** @return array{k: string, v: string} */
    private static function fixed(string $html, int $start, int $end): array
    {
        return ['k' => 'f', 'v' => substr($html, $start, $end - $start)];
    }

    /** The words inside an element, as a part to cut out. */
    private static function inner(array $node): array
    {
        return ['k' => 'inline', 'start' => $node['openEnd'], 'end' => $node['closeStart']];
    }

    /**
     * An attribute's value, as a part to cut out.
     *
     * @param array{s: int, e: int} $attr offsets inside the element's own tag
     */
    private static function value(array $node, array $attr, string $kind, string $name): array
    {
        return ['k' => $kind, 'name' => $name, 'start' => $node['start'] + $attr['s'], 'end' => $node['start'] + $attr['e']];
    }

    /**
     * A node's bytes as parts: the slots a person changes, and the
     * layout between them. Layout is cut again where a row begins
     * and ends, so a row's parts are its own and a row can be added
     * or taken away whole.
     *
     * @param list<array<string, mixed>>   $slots
     * @param list<array{0: int, 1: int}>  $rows
     * @return list<array<string, mixed>>
     */
    private static function cut(string $html, array $node, array $slots, array $rows = []): array
    {
        usort($slots, static fn(array $a, array $b): int => $a['start'] <=> $b['start']);

        $edges = [];
        foreach ($rows as [$from, $to]) {
            $edges[] = $from;
            $edges[] = $to;
        }

        $rowOf = static function (int $at) use ($rows): ?int {
            foreach ($rows as $row => [$from, $to]) {
                if ($at >= $from && $at < $to) {
                    return $row;
                }
            }

            return null;
        };

        $parts = [];
        $at    = $node['start'];

        $layout = static function (int $to) use (&$parts, &$at, $html, $edges, $rowOf): void {
            while ($at < $to) {
                $stop = $to;
                foreach ($edges as $edge) {
                    if ($edge > $at && $edge < $stop) {
                        $stop = $edge;
                    }
                }

                $part = ['k' => 'f', 'v' => substr($html, $at, $stop - $at)];
                $row  = $rowOf($at);
                if ($row !== null) {
                    $part['row'] = $row;
                }

                $parts[] = $part;
                $at      = $stop;
            }
        };

        foreach ($slots as $slot) {
            $layout($slot['start']);

            $part = ['k' => $slot['k'], 'v' => substr($html, $slot['start'], $slot['end'] - $slot['start'])];
            foreach (['name', 'row', 'col'] as $extra) {
                if (isset($slot[$extra])) {
                    $part[$extra] = $slot[$extra];
                }
            }

            $parts[] = $part;
            $at      = $slot['end'];
        }

        $layout($node['end']);

        return $parts;
    }

    /** The button variant whose tag this is, or '' for a button written some other way. */
    private static function variant(string $tag): string
    {
        $key = self::key($tag);

        foreach (NotifierHtml::variants() as $variant) {
            $written = (string) NotifierHtml::button('', '', $variant);
            if (str_contains(self::keyed($written), $key)) {
                return $variant;
            }
        }

        return '';
    }

    /** A stretch of markup with every tag as its key. */
    private static function keyed(string $html): string
    {
        $out = '';

        foreach (self::tokens($html) as $token) {
            $raw  = substr($html, $token['s'], $token['e'] - $token['s']);
            $out .= $token['t'] === 'text' || $token['t'] === 'other' ? $raw : self::key($raw);
        }

        return $out;
    }

    private static function noteOpen(): string
    {
        static $open = null;

        return $open ??= substr((string) NotifierHtml::note(''), 0, -strlen('</p>'));
    }

    // -- Nodes

    private static function isSpace(string $html, array $node): bool
    {
        return $node['kind'] === 'text'
            && trim(substr($html, $node['start'], $node['end'] - $node['start'])) === '';
    }

    private static function isPhrasing(array $node): bool
    {
        return $node['kind'] === 'text'
            || ($node['kind'] === 'el' && in_array($node['name'], self::PHRASING, true));
    }

    /**
     * Whether a run of nodes is words the editor can change: text,
     * bold and italic with no attribute, a line break, and a link,
     * which may carry any attribute and no link of its own. A mark
     * left open, or any other element, makes the run markup.
     */
    private static function isInline(string $html, array $nodes, bool $links = true): bool
    {
        foreach ($nodes as $node) {
            if ($node['kind'] === 'text') {
                continue;
            }
            if ($node['kind'] !== 'el') {
                return false;
            }

            $name = $node['name'];
            $open = self::open($html, $node);

            if ($name === 'br') {
                if (!preg_match('/^<br\s*\/?>$/i', $open)) {
                    return false;
                }
                continue;
            }

            if ($node['implied']) {
                return false;
            }

            if ($name === 'a') {
                if (!$links || !self::isInline($html, $node['kids'], false)) {
                    return false;
                }
                continue;
            }

            if (!in_array($name, self::MARKS, true)
                || strtolower($open) !== '<' . $name . '>'
                || !self::isInline($html, $node['kids'], $links)
            ) {
                return false;
            }
        }

        return true;
    }

    /** An element's own tag. */
    private static function open(string $html, array $node): string
    {
        return substr($html, $node['start'], $node['openEnd'] - $node['start']);
    }

    private static function name(string $tag): string
    {
        return preg_match('/^<\/?([a-zA-Z][^\s>\/]*)/', $tag, $m) ? strtolower($m[1]) : '';
    }

    /**
     * A tag's attributes: name => its value, the offsets of that
     * value inside the tag, and the quote around it ('' for none).
     * The first of a repeated name counts, as a browser reads it.
     *
     * @return array<string, array{v: string, s: int, e: int, q: string}>
     */
    private static function attrs(string $tag): array
    {
        if (!preg_match('/^<[a-zA-Z][^\s>\/]*/', $tag, $m)) {
            return [];
        }

        $at    = strlen($m[0]);
        $found = [];

        while (preg_match(
            '/\G[\s\/]*([^\s"\'<>\/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?/',
            $tag,
            $m,
            PREG_OFFSET_CAPTURE,
            $at
        )) {
            $at   = $m[0][1] + strlen($m[0][0]);
            $name = strtolower($m[1][0]);
            $attr = ['v' => '', 's' => $at, 'e' => $at, 'q' => ''];

            foreach ([2 => '"', 3 => "'", 4 => ''] as $group => $quote) {
                if (isset($m[$group]) && $m[$group][1] >= 0) {
                    $attr = [
                        'v' => $m[$group][0],
                        's' => $m[$group][1],
                        'e' => $m[$group][1] + strlen($m[$group][0]),
                        'q' => $quote,
                    ];
                }
            }

            $found[$name] ??= $attr;
        }

        return $found;
    }

    /**
     * The body's top-level nodes, each with its children. A node is
     * ['kind' => 'el'|'text'|'other', 'start', 'end'] and, for an
     * element, its name, where its own tag ends (openEnd), where
     * its closing tag begins (closeStart), whether that closing tag
     * was left out (implied), and its kids. 'other' is a comment, a
     * sealed element taken whole, or a closing tag that closes
     * nothing.
     *
     * A closing tag left out is supplied where a browser would
     * supply it: a paragraph before the next block, an item before
     * the next item, a cell or a row before the next, and anything
     * still open where its parent closes.
     *
     * @return list<array<string, mixed>>
     */
    private static function tree(string $html): array
    {
        $top   = [];
        $stack = [];

        $add = static function (array $node) use (&$top, &$stack): void {
            if ($stack) {
                $stack[count($stack) - 1]['kids'][] = $node;
            } else {
                $top[] = $node;
            }
        };

        $close = static function (int $closeStart, int $end, bool $implied) use (&$stack, $add): void {
            $node               = array_pop($stack);
            $node['closeStart'] = $closeStart;
            $node['end']        = $end;
            $node['implied']    = $implied;
            $add($node);
        };

        foreach (self::tokens($html) as $token) {
            if ($token['t'] === 'text' || $token['t'] === 'other') {
                $add(['kind' => $token['t'], 'start' => $token['s'], 'end' => $token['e']]);
                continue;
            }

            $name = $token['name'];

            if ($token['t'] === 'close') {
                $at = null;
                for ($i = count($stack) - 1; $i >= 0; $i--) {
                    if ($stack[$i]['name'] === $name) {
                        $at = $i;
                        break;
                    }
                }

                if ($at === null) {
                    $add(['kind' => 'other', 'start' => $token['s'], 'end' => $token['e']]);
                    continue;
                }

                while (count($stack) - 1 > $at) {
                    $close($token['s'], $token['s'], true);
                }
                $close($token['s'], $token['e'], false);
                continue;
            }

            while ($stack && self::endsOpen($stack[count($stack) - 1]['name'], $name)) {
                $close($token['s'], $token['s'], true);
            }

            $node = [
                'kind'       => 'el',
                'name'       => $name,
                'start'      => $token['s'],
                'end'        => $token['e'],
                'openEnd'    => $token['e'],
                'closeStart' => $token['e'],
                'implied'    => false,
                'kids'       => [],
            ];

            if ($token['t'] === 'void') {
                $add($node);
            } else {
                $stack[] = $node;
            }
        }

        $end = strlen($html);
        while ($stack) {
            $close($end, $end, true);
        }

        return $top;
    }

    /** Whether a start tag ends the element open above it. */
    private static function endsOpen(string $open, string $next): bool
    {
        return match ($open) {
            'p'                       => in_array($next, self::ENDS_PARAGRAPH, true),
            'li'                      => $next === 'li',
            'td', 'th'                => in_array($next, ['td', 'th', 'tr', 'tbody', 'thead', 'tfoot'], true),
            'tr'                      => in_array($next, ['tr', 'tbody', 'thead', 'tfoot'], true),
            'tbody', 'thead', 'tfoot' => in_array($next, ['tbody', 'thead', 'tfoot'], true),
            default                   => false,
        };
    }

    /**
     * The body as tokens, each with where it starts and ends:
     * 'text', a start tag ('open', or 'void' for an element with no
     * content), 'close', and 'other' for a comment, a declaration
     * or a sealed element with all it holds. A bracket that begins
     * no tag is text.
     *
     * @return list<array{t: string, name: string, s: int, e: int}>
     */
    private static function tokens(string $html): array
    {
        $tokens = [];
        $length = strlen($html);
        $text   = 0;
        $at     = 0;

        $flush = static function (int $to) use (&$tokens, &$text): void {
            if ($to > $text) {
                $tokens[] = ['t' => 'text', 'name' => '', 's' => $text, 'e' => $to];
            }
        };

        while ($at < $length) {
            $lt = strpos($html, '<', $at);
            if ($lt === false) {
                break;
            }

            $next = $html[$lt + 1] ?? '';

            if ($next === '!' || $next === '?') {
                if (substr($html, $lt, 4) === '<!--') {
                    $end = strpos($html, '-->', $lt + 4);
                    $end = $end === false ? $length : $end + 3;
                } else {
                    $end = strpos($html, '>', $lt);
                    $end = $end === false ? $length : $end + 1;
                }

                $flush($lt);
                $tokens[] = ['t' => 'other', 'name' => '', 's' => $lt, 'e' => $end];
                $at       = $text = $end;
                continue;
            }

            $closing = $next === '/';
            $end     = ctype_alpha($closing ? ($html[$lt + 2] ?? '') : $next) ? self::tagEnd($html, $lt) : null;

            if ($end === null) {
                $at = $lt + 1;
                continue;
            }

            $name = self::name(substr($html, $lt, $end - $lt));
            $flush($lt);

            if (!$closing && in_array($name, self::SEALED, true)) {
                $shut = stripos($html, '</' . $name, $end);
                $shut = $shut === false ? null : self::tagEnd($html, $shut);
                $end  = $shut ?? $length;

                $tokens[] = ['t' => 'other', 'name' => $name, 's' => $lt, 'e' => $end];
            } else {
                $type = $closing
                    ? 'close'
                    : (in_array($name, self::VOID, true) || substr($html, $end - 2, 2) === '/>' ? 'void' : 'open');

                $tokens[] = ['t' => $type, 'name' => $name, 's' => $lt, 'e' => $end];
            }

            $at = $text = $end;
        }

        $flush($length);

        return $tokens;
    }

    /** Where the tag that begins at $start ends, past its '>', or null when it never does. */
    private static function tagEnd(string $html, int $start): ?int
    {
        $length = strlen($html);
        $quote  = '';

        for ($i = $start + 1; $i < $length; $i++) {
            $char = $html[$i];

            if ($quote !== '') {
                if ($char === $quote) {
                    $quote = '';
                }
                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '>') {
                return $i + 1;
            }
        }

        return null;
    }
}
