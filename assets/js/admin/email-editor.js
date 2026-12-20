// assets/js/admin/email-editor.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The email editor (x-tssg.email-editor; MAIL.md, Part 27,
 * conversation 3): Write, HTML and Preview over one stored field.
 *
 * A body is a list of blocks. The server reads them
 * (EmailBody::blocks()); this file never parses a body. A block is
 * its parts: the layout between ('f'), and what a person changes,
 * which is words ('inline'), an address ('url') and a description
 * ('attr'). The body is every part joined end to end, so a part
 * nobody touched goes back as the bytes it came in, and a body
 * opened and left alone is never rewritten.
 *
 * Nothing stored is written into the page as markup. Words are
 * drawn by drawInline(), which makes text, bold, italic, a line
 * break and a link out of its own elements and nothing else. A link
 * is drawn with no address to follow: where it leads rides in
 * data-ee-href. A stretch the editor does not know is shown in a
 * sandboxed frame. The server cleans every save (EmailBody::clean()),
 * so what this file sends is a courtesy, not the guard.
 *
 * The textarea in the HTML pane is the field autosave watches in
 * every view. Write keeps it in step: each change sets its value and
 * raises input on it, and focus leaving the editor raises blur, so a
 * body saves as any field does (model-save.js). Coming back to Write
 * after the markup was changed, the editor saves, then asks the
 * server for the stored body's blocks, and so it does when a reload
 * puts back what was typed before the page went (save-core.js,
 * tssg:field-restored).
 *
 * window.TSSGEmailEditor.insertText(textarea, text) is the Insert
 * Field picker's way in (merge-tag-insert.js): it answers true when
 * the textarea is an editor's and Write took the text.
 * window.TSSGEmailEditor.init(root) starts an editor put on the page
 * later; a sheet's filled body is started by itself.
 * window.TSSGEmailEditor.replace(textarea, blocks) puts a whole body
 * in, as the server read it (mail-assist.js). An editor
 * inside data-model-scope saves into the record that scope names.
 *
 * A block is added from Insert, the toolbar's + (MAIL.md, decision
 * 172): its menu lists the palette's blocks, and the one chosen lands
 * after the block the caret is in. In the email modal Signature puts
 * in the writer's own signature, read from data-ee-signature.
 *
 * Localized data (tssgEmailEditor):
 *   palette  the blocks Write can add, as EmailBody::palette()
 *   colors   variant => [background, text, border]
 *   cssUrl   the email-document stylesheet, for a frame
 *
 * Requires: jQuery, TSSGAjax, TSSGSave, tssgEmailEditor
 */

(function (window, $) {
    'use strict';

    var config  = window.tssgEmailEditor || {};
    var palette = config.palette || {};
    var colors  = config.colors || {};
    var uid     = 0;

    // A tag in a stretch of words: its slash, its name and the rest.
    var TAG = /<(\/?)([a-zA-Z][^\s>\/]*)((?:"[^"]*"|'[^']*'|[^'">])*)>/g;

    // What execCommand('createLink') is given, so the links it makes
    // can be found and drawn the editor's way.
    var NEW_LINK = 'https://new-link.invalid/';

    var LINK_SCHEMES  = ['http', 'https', 'mailto', 'tel', 'sms'];
    var IMAGE_SCHEMES = ['http', 'https'];

    // The palette's paragraph with no words in it
    var EMPTY = palette.text ? palette.text.parts.map(function (part) { return part.v; }).join('') : '<p></p>';

    // Pasted elements that end one paragraph and begin the next.
    var PASTE_BLOCKS = {
        p: 1, div: 1, li: 1, ul: 1, ol: 1, h1: 1, h2: 1, h3: 1, h4: 1,
        h5: 1, h6: 1, tr: 1, table: 1, blockquote: 1, section: 1,
        article: 1, header: 1, footer: 1, pre: 1, dt: 1, dd: 1,
    };

    // Pasted elements whose content is never words.
    var PASTE_SKIPPED = {
        script: 1, style: 1, head: 1, title: 1, meta: 1, link: 1,
        xml: 1, noscript: 1, template: 1, svg: 1, math: 1, iframe: 1,
        object: 1, embed: 1, select: 1, textarea: 1, button: 1,
    };

    // -- Text

    function clone(value) {
        return JSON.parse(JSON.stringify(value));
    }

    var decoder = null;

    /**
     * Entities in a stretch of source as the characters they stand
     * for, read in a document that runs nothing and loads nothing.
     */
    function decode(text) {
        if (text.indexOf('&') === -1) return text;

        if (!decoder) {
            decoder = document.implementation.createHTMLDocument('').createElement('div');
        }

        decoder.innerHTML = text.replace(/</g, '&lt;');
        return decoder.textContent;
    }

    function escapeText(text) {
        return text
            .replace(/ /g, ' ')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    /** A value as EmailBody::attribute() writes it. */
    function escapeAttribute(value) {
        return value
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    /**
     * An address as EmailBody::address() keeps it, short of the
     * server's own escaping: a field at the front passes, a scheme
     * must be one a link or a picture may use, and an address typed
     * with none is read as https.
     */
    function address(value, schemes) {
        var url = String(value || '').replace(/[\u0000- \u007F"'<>`\\]+/g, '');

        if (url === '') return '';

        if ('{#/'.indexOf(url.charAt(0)) === -1) {
            var scheme = /^([a-zA-Z][a-zA-Z0-9+\-]*):/.exec(url);

            if (!scheme) {
                url = 'https://' + url;
            } else if (schemes.indexOf(scheme[1].toLowerCase()) === -1) {
                return '';
            }
        }

        return url;
    }

    function hrefOf(tag) {
        var found = /\shref\s*=\s*(?:"([^"]*)"|'([^']*)')/i.exec(tag);

        return found ? decode(found[1] !== undefined ? found[1] : found[2]) : '';
    }

    // -- Words: drawing and reading back

    /**
     * Draw a stretch of words into an element. Only the tags a
     * stretch of words may hold are drawn (EmailBody::isInline());
     * any other is passed over and its words kept.
     */
    function drawInline(source, into) {
        var stack = [into];
        var at    = 0;
        var match;

        function top() {
            return stack[stack.length - 1];
        }

        function text(to) {
            if (to > at) {
                top().appendChild(document.createTextNode(decode(source.substring(at, to))));
            }
        }

        TAG.lastIndex = 0;

        while ((match = TAG.exec(source)) !== null) {
            text(match.index);
            at = TAG.lastIndex;

            var name = match[2].toLowerCase();

            if (match[1] === '/') {
                for (var i = stack.length - 1; i > 0; i--) {
                    if (stack[i].getAttribute('data-ee-name') === name) {
                        stack.length = i;
                        break;
                    }
                }
                continue;
            }

            if (name === 'br') {
                top().appendChild(document.createElement('br'));
                continue;
            }

            var el = null;

            if (name === 'strong' || name === 'b') {
                el = document.createElement('strong');
            } else if (name === 'em' || name === 'i') {
                el = document.createElement('em');
            } else if (name === 'a') {
                var href = hrefOf(match[0]);

                el = document.createElement('a');
                el.setAttribute('data-ee-tag', match[0]);
                el.setAttribute('data-ee-href', href);
                el.setAttribute('data-ee-was', href);
            }

            if (!el) continue;

            el.setAttribute('data-ee-name', name);
            top().appendChild(el);
            stack.push(el);
        }

        text(source.length);
    }

    /**
     * A link's own tag. One that came in with the body and still
     * leads where it led is the bytes it came in as. One whose
     * address changed keeps the rest of its tag, so the server still
     * knows it. A new link is written as NotifierHtml writes one.
     */
    function linkOpen(node) {
        var tag  = node.getAttribute('data-ee-tag');
        var href = node.getAttribute('data-ee-href') || '';

        if (tag && href === node.getAttribute('data-ee-was')) return tag;

        var value = escapeAttribute(address(href, LINK_SCHEMES));

        if (tag) {
            return tag.replace(/(\shref\s*=\s*)(?:"[^"]*"|'[^']*')/i, function (all, lead) {
                var quote = all.charAt(all.length - 1);
                return lead + quote + value + quote;
            });
        }

        return palette.link[0] + value + palette.link[1];
    }

    /**
     * Words read back from what was drawn and typed. Whatever a
     * browser or a paste left in the element, only text, bold,
     * italic, a line break and a link come out.
     */
    function serialize(node) {
        var out  = '';
        var kids = node.childNodes;

        for (var i = 0; i < kids.length; i++) {
            var kid = kids[i];

            if (kid.nodeType === 3) {
                out += escapeText(kid.nodeValue);
                continue;
            }

            if (kid.nodeType !== 1) continue;

            var name = kid.nodeName.toLowerCase();

            if (name === 'br') {
                out += '<br>';
                continue;
            }

            var inner = serialize(kid);

            if (name === 'a') {
                out += inner === '' ? '' : linkOpen(kid) + inner + '</a>';
                continue;
            }

            var weight = kid.style ? kid.style.fontWeight : '';
            var bold   = name === 'strong' || name === 'b' || /^(bold|[6-9]00)$/.test(weight);
            var italic = name === 'em' || name === 'i' || (kid.style && kid.style.fontStyle === 'italic');

            if (inner !== '' && italic) inner = '<em>' + inner + '</em>';
            if (inner !== '' && bold)   inner = '<strong>' + inner + '</strong>';

            // A line of its own, where a browser made one
            if (name === 'div' || name === 'p') {
                if (out !== '' && !/<br>$/.test(out)) out += '<br>';
                inner += '<br>';
            }

            out += inner;
        }

        return out;
    }

    function slotSource(slot) {
        var source = serialize(slot).replace(/(?:<br>)+$/, '');

        // A button is one link already, so its words hold none
        if (slot.hasAttribute('data-ee-nolinks')) {
            source = source.replace(/<\/?a\b(?:"[^"]*"|'[^']*'|[^'">])*>/gi, '');
        }

        return source;
    }

    // -- The caret

    function slotOf(node) {
        while (node && node !== document) {
            if (node.nodeType === 1 && node.classList.contains('tssg-ee-slot')) return node;
            node = node.parentNode;
        }

        return null;
    }

    function rangeIn(slot) {
        var selection = window.getSelection();

        if (!selection || !selection.rangeCount) return null;

        var range = selection.getRangeAt(0);

        return slot.contains(range.commonAncestorContainer) ? range : null;
    }

    function select(range) {
        var selection = window.getSelection();

        selection.removeAllRanges();
        selection.addRange(range);
    }

    function caretAtStart(slot, range) {
        if (!range.collapsed) return false;

        var before = document.createRange();
        before.selectNodeContents(slot);
        before.setEnd(range.startContainer, range.startOffset);

        return before.toString() === '' && !before.cloneContents().querySelector('br');
    }

    function placeCaret(slot, atEnd) {
        var range = document.createRange();

        slot.focus();
        range.selectNodeContents(slot);
        range.collapse(!atEnd);
        select(range);
    }

    /** Put the caret between a slot's children, at a child's index. */
    function placeCaretAt(slot, index) {
        var range = document.createRange();

        slot.focus();
        range.setStart(slot, Math.min(index, slot.childNodes.length));
        range.collapse(true);
        select(range);
    }

    /** Take what follows the caret out of a slot, and answer it as source. */
    function cutAtCaret(slot, range) {
        range.deleteContents();

        var tail = document.createRange();
        tail.selectNodeContents(slot);
        tail.setStart(range.startContainer, range.startOffset);

        return serialize(tail.extractContents()).replace(/(?:<br>)+$/, '');
    }

    /** Draw source where a range is, and leave the caret after it. */
    function insertSource(range, source) {
        var fragment = document.createDocumentFragment();

        drawInline(source, fragment);

        var last = fragment.lastChild;

        range.deleteContents();
        range.insertNode(fragment);

        if (last) {
            range.setStartAfter(last);
            range.collapse(true);
            select(range);
        }
    }

    function linkAround(node, slot) {
        while (node && node !== slot) {
            if (node.nodeType === 1 && node.nodeName.toLowerCase() === 'a') return node;
            node = node.parentNode;
        }

        return null;
    }

    // -- Pasted text

    /**
     * What was pasted, as paragraphs of clean words. Markup from a
     * word processor or a web page is read in a document that runs
     * nothing, and only its words, bold, italic, line breaks and
     * links to the web or an address are kept.
     */
    function pasted(data) {
        var html = data.getData('text/html');

        return html ? pastedHtml(html) : pastedText(data.getData('text/plain') || '');
    }

    function pastedText(text) {
        var out = [];

        text.replace(/\r\n?/g, '\n').split(/\n{2,}/).forEach(function (paragraph) {
            var words = escapeText(paragraph.replace(/^\s+|\s+$/g, '')).replace(/\n/g, '<br>');
            if (words !== '') out.push(words);
        });

        return out;
    }

    function pastedHtml(html) {
        var body   = new DOMParser().parseFromString(html, 'text/html').body;
        var out    = [];
        var buffer = '';

        function push() {
            var words = buffer
                .replace(/<\/strong><strong>/g, '')
                .replace(/<\/em><em>/g, '')
                .replace(/ {2,}/g, ' ')
                .replace(/^(?: |<br>)+|(?: |<br>)+$/g, '');

            if (words !== '') out.push(words);
            buffer = '';
        }

        function run(words, bold, italic, href) {
            if (italic) words = '<em>' + words + '</em>';
            if (bold)   words = '<strong>' + words + '</strong>';
            if (href)   words = palette.link[0] + escapeAttribute(href) + palette.link[1] + words + '</a>';

            return words;
        }

        function walk(node, bold, italic, href) {
            for (var i = 0; i < node.childNodes.length; i++) {
                var kid = node.childNodes[i];

                if (kid.nodeType === 3) {
                    var words = kid.nodeValue.replace(/[\s ]+/g, ' ');
                    if (words !== '' && !(words === ' ' && buffer === '')) {
                        buffer += words === ' ' ? ' ' : run(escapeText(words), bold, italic, href);
                    }
                    continue;
                }

                if (kid.nodeType !== 1) continue;

                var name = (kid.localName || '').toLowerCase();

                if (PASTE_SKIPPED[name] || name.indexOf(':') !== -1) continue;

                if (name === 'br') {
                    buffer += '<br>';
                    continue;
                }

                var weight = kid.style ? kid.style.fontWeight : '';
                var style  = kid.style ? kid.style.fontStyle : '';
                var isBold = bold;
                var isItal = italic;
                var leads  = href;

                if (/^(normal|[1-4]00)$/.test(weight)) {
                    isBold = false;
                } else if (name === 'b' || name === 'strong' || /^(bold|bolder|[6-9]00)$/.test(weight)) {
                    isBold = true;
                }

                if (style === 'normal') {
                    isItal = false;
                } else if (name === 'i' || name === 'em' || style === 'italic') {
                    isItal = true;
                }

                if (name === 'a') {
                    leads = address(kid.getAttribute('href') || '', LINK_SCHEMES);
                    if (!/^(https?|mailto|tel|sms):/i.test(leads)) leads = href;
                }

                if (PASTE_BLOCKS[name]) push();

                walk(kid, isBold, isItal, leads);

                if (PASTE_BLOCKS[name]) {
                    push();
                } else if (name === 'td' || name === 'th') {
                    buffer += ' ';
                }
            }
        }

        walk(body, false, false, '');
        push();

        return out;
    }

    // -- Blocks

    function source(block) {
        return block.parts.map(function (part) { return part.v; }).join('');
    }

    function partIndex(block, kind, name) {
        for (var i = 0; i < block.parts.length; i++) {
            var part = block.parts[i];
            if (part.k === kind && (name === undefined || part.name === name)) return i;
        }

        return -1;
    }

    function words(block) {
        var index = partIndex(block, 'inline');

        return index === -1 ? '' : block.parts[index].v;
    }

    function setWords(block, source) {
        var index = partIndex(block, 'inline');

        if (index !== -1) block.parts[index].v = source;
    }

    /** A new block from the palette, with an id of its own. */
    function fresh(key, variant) {
        var entry = palette[key];

        if (!entry) return null;
        if (!entry.parts) entry = entry[variant] || entry[Object.keys(entry)[0]];
        if (!entry) return null;

        var block = clone(entry);
        block.id  = ++uid;

        return block;
    }

    /** The rows of a table or a list: each row's index, in order. */
    function rowsOf(block) {
        var rows = [];

        block.parts.forEach(function (part) {
            if (part.row !== undefined && rows.indexOf(part.row) === -1) rows.push(part.row);
        });

        return rows;
    }

    function rowParts(block, row) {
        return block.parts.filter(function (part) {
            return part.row === row;
        });
    }

    /**
     * The variant a callout is drawn in: the palette's whose layout
     * it has, or '' for one written some other way. A button's is
     * told by the server.
     */
    function variantOf(block) {
        if (block.type === 'button') return block.variant || '';
        if (block.type !== 'panel' || !palette.panel) return '';

        var open = block.parts[0] ? block.parts[0].v : '';

        for (var variant in palette.panel) {
            if (palette.panel[variant].parts[0].v === open) return variant;
        }

        return '';
    }

    function paint(el, variant, parts) {
        var color = colors[variant];

        el.style.background  = '';
        el.style.color       = '';
        el.style.borderColor = '';

        if (!color) return;

        if (parts.background) el.style.background  = color[0];
        if (parts.text)       el.style.color       = color[1];
        if (parts.border)     el.style.borderColor = color[2];
    }

    function template($wrap, name) {
        var holder = $wrap.find('template[data-ee-template="' + name + '"]')[0];

        return holder && holder.content
            ? $(holder.content.firstElementChild.cloneNode(true))
            : $();
    }

    // A stretch the editor does not draw, and the Preview: a frame
    // that runs no script and follows no link.
    function frame(html, title) {
        var el = document.createElement('iframe');

        el.className = 'tssg-ee-frame';
        el.setAttribute('sandbox', 'allow-same-origin');
        el.setAttribute('referrerpolicy', 'no-referrer');
        el.setAttribute('title', title);

        function fit() {
            try {
                var body = el.contentDocument && el.contentDocument.body;
                if (body) el.style.height = Math.max(body.scrollHeight + 24, 60) + 'px';
            } catch (e) {
                el.style.height = '300px';
            }
        }

        // Fitted when the frame loads, and again once its pictures
        // have had time to arrive and push the words down
        el.addEventListener('load', function () {
            fit();
            window.setTimeout(fit, 400);
            window.setTimeout(fit, 1500);
        });

        el.srcdoc = html;

        return el;
    }

    function fragmentDocument(html) {
        var link = typeof config.cssUrl === 'string' && config.cssUrl !== ''
            ? '<link rel="stylesheet" href="' + escapeAttribute(config.cssUrl) + '">'
            : '';

        return '<!DOCTYPE html><html><head><meta charset="UTF-8"><base target="_blank">'
            + link + '</head><body>' + html + '</body></html>';
    }

    // -- The editor

    function Editor($wrap) {
        this.$wrap   = $wrap;
        this.$canvas = $wrap.find('[data-ee-canvas]');
        this.$field  = $wrap.find('textarea[data-field]').first();
        this.blocks  = [];
        this.active  = null;
        this.caret   = null;
        this.linking = null;
        this.view    = 'visual';
        this.saved   = window.TSSGSave.getFieldValue(this.$field);
        this.read    = this.$field.val() || '';

        // The field never takes focus in Write, so its baseline is
        // primed here (save-core.js primes it on focus)
        this.$field.data('original-value', this.saved);

        var blocks = [];
        try {
            blocks = JSON.parse($wrap.attr('data-blocks') || '[]');
        } catch (e) {
            blocks = [];
        }

        // The email modal's signature, which Insert's Signature puts in
        // where a notifier's puts in the {signoff} tag
        var signature = null;
        try {
            signature = JSON.parse($wrap.attr('data-ee-signature') || 'null');
        } catch (e) {
            signature = null;
        }

        this.signature = Array.isArray(signature) && signature.length ? signature : null;

        this.load(blocks);
    }

    Editor.prototype.load = function (blocks) {
        this.blocks = (blocks || []).map(function (block) {
            block.id = ++uid;
            return block;
        });
        this.active = null;
        this.caret  = null;
        this.draw();
    };

    /**
     * The body: every part of every block, joined. The paragraph an
     * empty body opens with is no body until it holds words.
     */
    Editor.prototype.html = function () {
        var html = this.blocks.map(source).join('');

        return html === EMPTY ? '' : html;
    };

    Editor.prototype.drawn = function () {
        return this.blocks.filter(function (block) { return block.type !== 'gap'; });
    };

    Editor.prototype.block = function (id) {
        id = parseInt(id, 10);

        for (var i = 0; i < this.blocks.length; i++) {
            if (this.blocks[i].id === id) return this.blocks[i];
        }

        return null;
    };

    Editor.prototype.blockOf = function (node) {
        var $block = $(node).closest('.tssg-ee-block');

        return $block.length ? this.block($block.attr('data-ee-id')) : null;
    };

    Editor.prototype.$block = function (block) {
        return this.$canvas.children('[data-ee-id="' + block.id + '"]');
    };

    /** The body changed: the field follows, and saves as a field does. */
    Editor.prototype.sync = function () {
        var html = this.html();

        this.read = html;
        this.$field.val(html).trigger('input');
    };

    Editor.prototype.draw = function () {
        var self = this;

        this.$canvas.empty();

        // An empty body opens with a paragraph to type in. It is not
        // part of the body until something is typed.
        if (!this.drawn().length) {
            var first = fresh('text');
            if (first) this.blocks.push(first);
        }

        this.drawn().forEach(function (block) {
            self.$canvas.append(self.drawBlock(block));
        });
    };

    Editor.prototype.redraw = function (block) {
        var $old = this.$block(block);
        var $new = this.drawBlock(block);

        if ($old.hasClass('is-active')) $new.addClass('is-active');
        $old.replaceWith($new);

        return $new;
    };

    Editor.prototype.drawBlock = function (block) {
        var $el   = template(this.$wrap, 'block');
        var rows  = block.type === 'table' || block.type === 'list';
        var draws = drawers[block.type] || drawers.html;

        $el.attr('data-ee-id', block.id).addClass('is-' + block.type);
        $el.find('[data-ee-act="row-add"], [data-ee-act="row-remove"]').prop('hidden', !rows);
        $el.find('[data-ee-act="edit-html"]').prop('hidden', block.type !== 'html');

        draws(this, block, $el.find('.tssg-ee-content'));

        return $el;
    };

    function slot(tag, block, index, label, placeholder) {
        var el = document.createElement(tag);

        el.className = 'tssg-ee-slot';
        el.setAttribute('contenteditable', 'true');
        el.setAttribute('role', 'textbox');
        el.setAttribute('aria-label', label);
        el.setAttribute('data-ee-part', index);
        if (placeholder) el.setAttribute('data-placeholder', placeholder);

        drawInline(block.parts[index].v, el);

        return el;
    }

    /**
     * A picture block's picture. Only an address on the web is
     * loaded; a field ({logo_url}) or anything else is named in
     * words, since it has no picture until the email is sent.
     */
    function drawPicture(holder, block) {
        var src = decode(block.parts[partIndex(block, 'url', 'src')].v);
        var alt = partIndex(block, 'attr', 'alt');

        while (holder.firstChild) holder.removeChild(holder.firstChild);
        holder.classList.remove('is-empty');

        if (/^https?:\/\//i.test(src)) {
            var img = document.createElement('img');

            img.setAttribute('referrerpolicy', 'no-referrer');
            img.alt = alt === -1 ? '' : decode(block.parts[alt].v);
            img.src = src;
            holder.appendChild(img);
            return;
        }

        holder.classList.add('is-empty');
        holder.textContent = src === '' ? 'No picture yet.' : 'Picture: ' + src;
    }

    function note(text) {
        var el = document.createElement('p');

        el.className   = 'tssg-ee-meta';
        el.textContent = text;

        return el;
    }

    var drawers = {
        text: function (editor, block, $content) {
            var el = slot('div', block, partIndex(block, 'inline'), 'Paragraph', 'Write here');

            el.classList.add('tssg-ee-words');
            if (block.look === 'note') el.classList.add('is-note');
            $content.append(el);
        },

        heading: function (editor, block, $content) {
            var el = slot('div', block, partIndex(block, 'inline'), 'Heading', 'Heading');

            el.classList.add('tssg-ee-heading');
            $content.append(el);
        },

        panel: function (editor, block, $content) {
            var el      = slot('div', block, partIndex(block, 'inline'), 'Callout', 'Write here');
            var variant = variantOf(block);

            el.classList.add('tssg-ee-panel');
            if (block.look === 'quote') el.classList.add('is-quote');
            paint(el, variant, { background: true, border: true });
            $content.append(el);

            if (block.look !== 'quote') {
                var $fields = template(editor.$wrap, 'fields-panel');

                $fields.find('[data-ee-as-written]').prop('hidden', variant !== '');
                $fields.find('[data-ee-set="variant"]').val(variant);
                $content.append($fields);
            }
        },

        button: function (editor, block, $content) {
            var row     = document.createElement('div');
            var el      = slot('span', block, partIndex(block, 'inline'), 'Button words', 'Button');
            var leads   = decode(block.parts[partIndex(block, 'url', 'url')].v);
            var $fields = template(editor.$wrap, 'fields-button');

            row.className = 'tssg-ee-button-row';
            el.classList.add('tssg-ee-button');
            el.setAttribute('data-ee-nolinks', '');
            paint(el, block.variant, { background: true, text: true, border: true });
            row.appendChild(el);

            $fields.find('[data-ee-set="url"]').val(leads);
            $fields.find('[data-ee-as-written]').prop('hidden', !!block.variant);
            $fields.find('[data-ee-set="variant"]').val(block.variant || '');

            $content.append(row, note(leads === '' ? 'Leads nowhere yet.' : 'Leads to ' + leads), $fields);
        },

        image: function (editor, block, $content) {
            var src     = decode(block.parts[partIndex(block, 'url', 'src')].v);
            var alt     = partIndex(block, 'attr', 'alt');
            var link    = partIndex(block, 'url', 'link');
            var $fields = template(editor.$wrap, 'fields-image');
            var holder  = document.createElement('div');

            holder.className = 'tssg-ee-picture';
            drawPicture(holder, block);

            $fields.find('[data-ee-set="src"]').val(src);
            $fields.find('[data-ee-set="alt"]').val(alt === -1 ? '' : decode(block.parts[alt].v))
                .closest('.tssg-ee-field').prop('hidden', alt === -1);
            $fields.find('[data-ee-when="link"]').prop('hidden', link === -1)
                .find('[data-ee-set="link"]').val(link === -1 ? '' : decode(block.parts[link].v));

            $content.append(holder, $fields);
        },

        table: function (editor, block, $content) {
            var table = document.createElement('table');
            var body  = document.createElement('tbody');
            var lines = {};

            table.className = 'tssg-ee-table';
            table.appendChild(body);

            block.parts.forEach(function (part, index) {
                if (part.k !== 'inline') return;

                if (!lines[part.row]) {
                    lines[part.row] = document.createElement('tr');
                    body.appendChild(lines[part.row]);
                }

                var cell = slot('td', block, index, 'Table cell', '');
                cell.setAttribute('data-ee-row', part.row);
                lines[part.row].appendChild(cell);
            });

            $content.append(table);
        },

        list: function (editor, block, $content) {
            var list = document.createElement(block.ordered ? 'ol' : 'ul');

            list.className = 'tssg-ee-list';

            block.parts.forEach(function (part, index) {
                if (part.k !== 'inline') return;

                var item = slot('li', block, index, 'List item', 'List item');
                item.setAttribute('data-ee-row', part.row);
                list.appendChild(item);
            });

            $content.append(list);
        },

        divider: function (editor, block, $content) {
            var rule = document.createElement('hr');

            rule.className = 'tssg-ee-rule';
            $content.append(rule);
        },

        html: function (editor, block, $content) {
            var label = note('Custom layout. It is sent as it is, and changed in the HTML view.');

            $content.append(label, frame(fragmentDocument(source(block)), 'A part of the email the editor does not draw'));
        },
    };

    // -- Changing blocks

    Editor.prototype.activate = function (block) {
        if (this.active === block) return;

        this.active = block;
        this.$canvas.children('.is-active').removeClass('is-active');
        if (block) this.$block(block).addClass('is-active');
    };

    /** A slot was typed in: its part is what the slot now reads as. */
    Editor.prototype.slotChanged = function (slotEl) {
        var block = this.blockOf(slotEl);

        if (!block) return;

        block.parts[parseInt(slotEl.getAttribute('data-ee-part'), 10)].v = slotSource(slotEl);
        this.sync();
    };

    Editor.prototype.indexOf = function (block) {
        return this.blocks.indexOf(block);
    };

    /** The block drawn before or after one, passing over the gaps. */
    Editor.prototype.neighbour = function (block, step) {
        for (var i = this.indexOf(block) + step; i >= 0 && i < this.blocks.length; i += step) {
            if (this.blocks[i].type !== 'gap') return this.blocks[i];
        }

        return null;
    };

    Editor.prototype.insertAfter = function (block, added) {
        if (block) {
            this.blocks.splice(this.indexOf(block) + 1, 0, added);
            this.$block(block).after(this.drawBlock(added));
        } else {
            this.blocks.push(added);
            this.$canvas.append(this.drawBlock(added));
        }
    };

    Editor.prototype.remove = function (block) {
        var index = this.indexOf(block);
        var gapBefore = index > 0 && this.blocks[index - 1].type === 'gap';
        var gapAfter  = index + 1 < this.blocks.length && this.blocks[index + 1].type === 'gap';

        this.$block(block).remove();
        this.blocks.splice(index, 1);

        // Two gaps left side by side are one too many
        if (gapBefore && gapAfter) this.blocks.splice(index, 1);
        if (this.active === block) this.active = null;
    };

    Editor.prototype.focusBlock = function (block, atEnd) {
        var $slots = this.$block(block).find('.tssg-ee-slot');

        this.activate(block);

        if ($slots.length) {
            placeCaret(atEnd ? $slots.last()[0] : $slots.first()[0], atEnd);
        }
    };

    /**
     * A paragraph with the layout of the one beside it and no words.
     * Words that stand in the body with no tag around them take the
     * palette's paragraph first, so two of them stay two.
     */
    Editor.prototype.twin = function (block) {
        if (block.type !== 'text' || block.parts.length === 1) {
            if (block.type === 'text') {
                var wrapped = fresh('text');
                setWords(wrapped, words(block));
                block.parts = wrapped.parts;
                block.look  = wrapped.look;
            }

            return fresh('text');
        }

        var twin = clone(block);
        twin.id  = ++uid;
        setWords(twin, '');

        return twin;
    };

    /**
     * The blocks Insert's row puts in: one from the palette, or the
     * email modal's signature, which may be more than one.
     */
    Editor.prototype.made = function (key) {
        if (key === 'signature' && this.signature) {
            return this.signature.map(function (block) {
                var made = clone(block);
                made.id  = ++uid;

                return made;
            });
        }

        var block = fresh(key, key === 'panel' ? 'money' : 'primary');

        return block ? [block] : [];
    };

    Editor.prototype.add = function (key) {
        var added = this.made(key);
        var after = this.active || this.drawn().pop() || null;

        if (!added.length) return;

        // The starting paragraph gives way to the first thing added,
        // but for a signature, which goes under the words still to come
        if (key !== 'signature' && after && after.type === 'text' && this.html() === '' && this.drawn().length === 1) {
            this.remove(after);
            after = null;
        }

        added.forEach(function (block) {
            this.insertAfter(after, block);
            after = block;
        }, this);

        this.focusBlock(added[0], false);
        this.sync();

        var $el = this.$block(added[0]);
        if ($el[0] && $el[0].scrollIntoView) $el[0].scrollIntoView({ block: 'nearest' });
    };

    Editor.prototype.move = function (block, step) {
        var other = this.neighbour(block, step);

        if (!other) return;

        var from = this.indexOf(block);
        var to   = this.indexOf(other);

        this.blocks[from] = other;
        this.blocks[to]   = block;

        if (step < 0) {
            this.$block(block).insertBefore(this.$block(other));
        } else {
            this.$block(block).insertAfter(this.$block(other));
        }

        this.sync();
    };

    Editor.prototype.erase = function (block) {
        var next = this.neighbour(block, 1) || this.neighbour(block, -1);

        this.remove(block);

        if (!this.drawn().length) {
            this.blocks = [];
            this.draw();
        } else if (next) {
            this.activate(next);
        }

        this.sync();
    };

    /** Enter in a slot: a new paragraph, a new item, or a line break. */
    Editor.prototype.enter = function (slotEl) {
        var block = this.blockOf(slotEl);
        var range = rangeIn(slotEl);

        if (!block || !range || block.type === 'button') return;

        if (block.type === 'text' || block.type === 'heading') {
            var tail = cutAtCaret(slotEl, range);
            var next = this.twin(block);

            setWords(block, slotSource(slotEl));
            setWords(next, tail);

            // twin() may have given this block the palette's layout
            this.redraw(block);
            this.insertAfter(block, next);
            this.focusBlock(next, false);
            this.sync();
            return;
        }

        if (block.type === 'list') {
            var rest = cutAtCaret(slotEl, range);
            var row  = parseInt(slotEl.getAttribute('data-ee-row'), 10);

            block.parts[parseInt(slotEl.getAttribute('data-ee-part'), 10)].v = slotSource(slotEl);
            this.addRow(block, row, rest);
            return;
        }

        document.execCommand('insertLineBreak');
    };

    /** Backspace at the front of a slot: join what is behind it. */
    Editor.prototype.joinBack = function (slotEl) {
        var block = this.blockOf(slotEl);

        if (!block) return false;

        if (block.type === 'list') {
            var rows = rowsOf(block);
            var row  = parseInt(slotEl.getAttribute('data-ee-row'), 10);
            var at   = rows.indexOf(row);

            if (at > 0) {
                var mine = rowParts(block, row).filter(function (part) { return part.k === 'inline'; })[0];
                var prev = rowParts(block, rows[at - 1]).filter(function (part) { return part.k === 'inline'; })[0];
                var kept = prev.v;

                prev.v = kept + mine.v;
                this.dropRow(block, row);
                this.caretAtJoin(block, block.parts.indexOf(prev), kept, mine.v);
                return true;
            }

            if (rows.length === 1 && slotSource(slotEl) === '') {
                this.erase(block);
                return true;
            }

            return false;
        }

        if (block.type !== 'text' && block.type !== 'heading') return false;

        var before = this.neighbour(block, -1);
        var mineIs = slotSource(slotEl);

        if (before && (before.type === 'text' || before.type === 'heading')) {
            var held = words(before);

            setWords(before, held + mineIs);
            this.remove(block);
            this.caretAtJoin(before, partIndex(before, 'inline'), held, mineIs);
            this.sync();
            return true;
        }

        if (mineIs === '' && this.drawn().length > 1) {
            this.erase(block);
            if (before) this.focusBlock(before, true);
            return true;
        }

        return false;
    };

    /** Redraw a slot as two stretches joined, with the caret between them. */
    Editor.prototype.caretAtJoin = function (block, index, head, tail) {
        var $el    = this.redraw(block);
        var slotEl = $el.find('[data-ee-part="' + index + '"]')[0];

        if (!slotEl) return;

        while (slotEl.firstChild) slotEl.removeChild(slotEl.firstChild);
        drawInline(head, slotEl);

        var at = slotEl.childNodes.length;

        drawInline(tail, slotEl);
        this.activate(block);
        placeCaretAt(slotEl, at);
    };

    // -- Rows of a table and a list

    /**
     * Rows that take turns between two looks (a table's stripes)
     * keep taking turns after one is added or taken away: each row's
     * opening layout is set again from its place.
     */
    function restripe(block, looks) {
        if (!looks) return;

        rowsOf(block).forEach(function (row, at) {
            rowParts(block, row)[0].v = looks[at % 2];
        });
    }

    function stripes(block) {
        var rows  = rowsOf(block);
        var looks = rows.map(function (row) { return rowParts(block, row)[0].v; });

        if (rows.length < 2 || looks[0] === looks[1]) return null;

        for (var i = 0; i < looks.length; i++) {
            if (looks[i] !== looks[i % 2]) return null;
        }

        return [looks[0], looks[1]];
    }

    /** Give a table's or a list's rows their numbers again, in order. */
    function renumber(block) {
        var seen = {};
        var next = 0;

        block.parts.forEach(function (part) {
            if (part.row === undefined) return;
            if (seen[part.row] === undefined) seen[part.row] = next++;
        });
        block.parts.forEach(function (part) {
            if (part.row !== undefined) part.row = seen[part.row];
        });
    }

    Editor.prototype.addRow = function (block, row, firstWords) {
        var looks = stripes(block);
        var parts = rowParts(block, row);
        var last  = block.parts.indexOf(parts[parts.length - 1]);
        var added = clone(parts);
        var first = true;

        added.forEach(function (part) {
            part.row = row + 0.5;
            if (part.k === 'inline') {
                part.v = first ? (firstWords || '') : '';
                first  = false;
            }
        });

        Array.prototype.splice.apply(block.parts, [last + 1, 0].concat(added));
        renumber(block);
        restripe(block, looks);

        var $el  = this.redraw(block);
        var $new = $el.find('[data-ee-row="' + (rowsOf(block).indexOf(row) + 1) + '"]').first();

        this.activate(block);
        if ($new.length) placeCaret($new[0], false);
        this.sync();
    };

    Editor.prototype.dropRow = function (block, row) {
        var looks = stripes(block);

        if (rowsOf(block).length < 2) {
            this.erase(block);
            return;
        }

        block.parts = block.parts.filter(function (part) { return part.row !== row; });
        renumber(block);
        restripe(block, looks);
        this.redraw(block);
        this.sync();
    };

    /** The row the caret was last in, or the last row. */
    Editor.prototype.currentRow = function (block) {
        var rows = rowsOf(block);

        if (this.caret && this.blockOf(this.caret.slot) === block && document.contains(this.caret.slot)) {
            return parseInt(this.caret.slot.getAttribute('data-ee-row'), 10);
        }

        return rows[rows.length - 1];
    };

    // -- A block's own fields

    Editor.prototype.setField = function (block, name, value, settled) {
        if (name === 'variant') {
            this.recolor(block, value);
            return;
        }

        var kind  = name === 'alt' ? 'attr' : 'url';
        var index = partIndex(block, kind, name);

        if (index === -1) return;

        // A description is plain words: the server drops a tag from
        // one, so it is dropped here and the field shows what is kept
        var kept = name === 'alt'
            ? value.replace(/<\/?[a-zA-Z!?][^>]*>/g, '').replace(/\s+/g, ' ').replace(/^ | $/g, '')
            : address(value, name === 'src' ? IMAGE_SCHEMES : LINK_SCHEMES);

        block.parts[index].v = escapeAttribute(kept);

        var $block = this.$block(block);

        if (block.type === 'button') {
            $block.find('.tssg-ee-meta').text(kept === '' ? 'Leads nowhere yet.' : 'Leads to ' + kept);
        }

        // A picture is loaded from an address that is finished, not
        // from each letter of one being typed
        if (block.type === 'image' && settled) {
            drawPicture($block.find('.tssg-ee-picture')[0], block);
        }

        this.sync();
    };

    /** A button or a callout in another of the palette's colors. */
    Editor.prototype.recolor = function (block, variant) {
        var entry = palette[block.type] && palette[block.type][variant];

        if (!entry) return;

        var to = clone(entry);

        to.parts.forEach(function (part) {
            if (part.k === 'f') return;

            var from = partIndex(block, part.k, part.name);
            if (from !== -1) part.v = block.parts[from].v;
        });

        block.parts   = to.parts;
        block.variant = variant;

        this.redraw(block);
        this.sync();
    };

    Editor.prototype.upload = function (block, file, $note) {
        var self = this;
        var data = new FormData();

        data.append('action', 'tssg_upload_file');
        data.append('nonce', window.TSSGAjax.nonce('tssg_upload_file'));
        data.append('file', file);
        data.append('upload_dir', 'email');

        $note.text('Uploading...');

        $.ajax({
            url:         window.TSSGAjax.ajaxUrl(),
            type:        'POST',
            data:        data,
            processData: false,
            contentType: false,
        }).done(function (response) {
            if (!response || !response.success || !response.data || !response.data.url) {
                $note.text((response && response.data && response.data.message) || 'The picture could not be uploaded.');
                return;
            }

            block.parts[partIndex(block, 'url', 'src')].v = escapeAttribute(address(response.data.url, IMAGE_SCHEMES));
            self.redraw(block);
            self.sync();
        }).fail(function () {
            $note.text('The picture could not be uploaded. Check the connection and try again.');
        });
    };

    // -- The toolbar: bold, italic, a link, a field

    /** The caret as it last stood in this editor, put back. */
    Editor.prototype.restoreCaret = function () {
        var caret = this.caret;

        if (!caret || !document.contains(caret.slot)) return null;

        var current = rangeIn(caret.slot);

        if (!current) {
            caret.slot.focus();
            select(caret.range);
        }

        return { slot: caret.slot, range: current || caret.range };
    };

    Editor.prototype.mark = function (command) {
        var caret = this.restoreCaret();

        if (!caret) return;

        document.execCommand(command);
        this.slotChanged(caret.slot);
    };

    Editor.prototype.insert = function (text) {
        var caret = this.restoreCaret();

        if (!caret) {
            var last = this.drawn().filter(function (block) {
                return block.type === 'text';
            }).pop();

            if (!last) {
                last = fresh('text');
                this.insertAfter(this.drawn().pop() || null, last);
            }

            this.focusBlock(last, true);
            caret = { slot: this.$block(last).find('.tssg-ee-slot')[0], range: rangeIn(this.$block(last).find('.tssg-ee-slot')[0]) };
        }

        if (!caret.slot || !caret.range) return;

        insertSource(caret.range, escapeText(text));
        this.remember();
        this.slotChanged(caret.slot);
    };

    Editor.prototype.remember = function () {
        var selection = window.getSelection();

        if (!selection || !selection.rangeCount) return;

        var range  = selection.getRangeAt(0);
        var slotEl = slotOf(range.commonAncestorContainer);

        if (slotEl && this.$canvas[0].contains(slotEl)) {
            this.caret = { slot: slotEl, range: range.cloneRange() };
        }
    };

    Editor.prototype.$linkbar = function () {
        return this.$wrap.find('[data-ee-linkbar]');
    };

    Editor.prototype.openLink = function () {
        var caret = this.restoreCaret();

        if (!caret) return;

        var block = this.blockOf(caret.slot);

        // A button's link is its own field
        if (block && block.type === 'button') {
            this.$block(block).find('[data-ee-set="url"]').trigger('focus');
            return;
        }

        var link = linkAround(caret.range.commonAncestorContainer, caret.slot);
        var $bar = this.$linkbar();

        this.linking = { slot: caret.slot, range: caret.range.cloneRange(), link: link };

        $bar.prop('hidden', false);
        $bar.find('[data-ee-link="remove"]').prop('hidden', !link);
        $bar.find('[data-ee-link-address]').val(link ? link.getAttribute('data-ee-href') : '').trigger('focus');
    };

    Editor.prototype.closeLink = function () {
        this.linking = null;
        this.$linkbar().prop('hidden', true);
    };

    // -- Insert

    Editor.prototype.$insert = function () {
        return this.$wrap.find('[data-ee-insert-menu]');
    };

    Editor.prototype.insertOpen = function () {
        var $menu = this.$insert();

        return $menu.length > 0 && !$menu.prop('hidden');
    };

    /** Insert's menu, opened. From the keyboard its first row takes the focus. */
    Editor.prototype.openInsert = function (fromKeys) {
        var $menu = this.$insert();

        this.closeLink();
        $menu.prop('hidden', false);
        this.$wrap.find('[data-ee-insert-open]').attr('aria-expanded', 'true');

        if (fromKeys) $menu.find('[role="menuitem"]').first().trigger('focus');
    };

    Editor.prototype.closeInsert = function (refocus) {
        if (!this.insertOpen()) return;

        this.$insert().prop('hidden', true);

        var $open = this.$wrap.find('[data-ee-insert-open]').attr('aria-expanded', 'false');

        if (refocus) $open.trigger('focus');
    };

    Editor.prototype.applyLink = function (remove) {
        var linking = this.linking;

        if (!linking || !document.contains(linking.slot)) {
            this.closeLink();
            return;
        }

        var leads = remove ? '' : address(this.$linkbar().find('[data-ee-link-address]').val(), LINK_SCHEMES);
        var link  = linking.link;

        if (link && leads === '') {
            while (link.firstChild) link.parentNode.insertBefore(link.firstChild, link);
            link.parentNode.removeChild(link);
        } else if (link) {
            link.setAttribute('data-ee-href', leads);
        } else if (leads !== '') {
            linking.slot.focus();
            select(linking.range);

            if (linking.range.collapsed) {
                var made = document.createElement('a');

                made.setAttribute('data-ee-href', leads);
                made.textContent = leads;
                linking.range.insertNode(made);
            } else {
                document.execCommand('createLink', false, NEW_LINK);

                $(linking.slot).find('a[href]').each(function () {
                    this.removeAttribute('href');
                    this.setAttribute('data-ee-href', leads);
                });
            }
        }

        this.slotChanged(linking.slot);
        this.closeLink();
    };

    // -- Pasting

    Editor.prototype.paste = function (slotEl, paragraphs) {
        var block = this.blockOf(slotEl);
        var range = rangeIn(slotEl);
        var index = parseInt(slotEl.getAttribute('data-ee-part'), 10);

        if (!block || !range || !paragraphs.length) return;

        if (block.type !== 'text' || paragraphs.length === 1) {
            var joiner = block.type === 'button' || block.type === 'heading' ? ' ' : '<br>';

            insertSource(range, paragraphs.join(joiner));
            this.remember();
            this.slotChanged(slotEl);
            return;
        }

        // Several paragraphs into a paragraph: the first joins what
        // stands before the caret, the last what stands after it,
        // and each between is a paragraph of its own.
        var tail = cutAtCaret(slotEl, range);
        var twin = this.twin(block);
        var last = block;
        var self = this;

        index = partIndex(block, 'inline');
        block.parts[index].v = slotSource(slotEl) + paragraphs[0];
        this.redraw(block);

        paragraphs.slice(1).forEach(function (paragraph, at) {
            var next = at === 0 ? twin : self.twin(block);

            setWords(next, paragraph);
            self.insertAfter(last, next);
            last = next;
        });

        var held = words(last);

        setWords(last, held + tail);
        this.caretAtJoin(last, partIndex(last, 'inline'), held, tail);
        this.sync();
    };

    // -- Views

    Editor.prototype.status = function (text) {
        this.$wrap.find('[data-ee-status]').text(text || '').prop('hidden', !text);
    };

    Editor.prototype.show = function (view) {
        var $wrap = this.$wrap;

        this.view = view;

        $wrap.find('.tssg-editor-tab').removeClass('is-active')
            .filter('[data-tab="' + view + '"]').addClass('is-active');
        $wrap.find('.tssg-editor-pane').prop('hidden', true).removeClass('is-active')
            .filter('[data-pane="' + view + '"]').prop('hidden', false).addClass('is-active');
        $wrap.find('[data-ee-visual-only]').prop('hidden', view !== 'visual');
        $wrap.find('.tssg-ee-toolbar').prop('hidden', view === 'preview');

        if (view !== 'visual') {
            this.closeLink();
            this.closeInsert(false);
        }
    };

    /**
     * Send what the field holds now, and answer once it is in: true
     * when the record holds it, false when the save was refused or
     * did not get there.
     */
    Editor.prototype.save = function () {
        var self  = this;
        var saved = $.Deferred();

        this.$field.trigger('blur');

        window.TSSGSave.whenIdle().always(function () {
            saved.resolve(window.TSSGSave.getFieldValue(self.$field) === self.saved);
        });

        return saved.promise();
    };

    // The record the body saves into: the page's own, or the one a
    // part of the page writes instead (data-model-scope: the email
    // modal's draft). A send's email step has no row: its scope adds
    // what names the send (data-editor-params) and says who answers
    // the editor's two reads (data-editor-blocks, data-editor-preview).
    Editor.prototype.record = function () {
        var $scope = this.$wrap.closest('[data-model-scope]');

        return $.extend({
            model_class: $scope.length ? $scope.attr('data-model-class') : $('#model-class').val(),
            model_id:    $scope.length ? $scope.attr('data-model-id') : $('#model-id').val(),
            field:       this.$wrap.attr('data-field-name'),
        }, $scope.data('editorParams') || {});
    };

    Editor.prototype.action = function (read) {
        return this.$wrap.closest('[data-model-scope]').attr('data-editor-' + read) || 'tssg_email_editor_' + read;
    };

    Editor.prototype.open = function (view) {
        if (view === this.view) return;

        if (view === 'raw') {
            this.show('raw');
            return;
        }

        if (view === 'preview') {
            this.show('preview');
            this.preview();
            return;
        }

        // Back to Write. Markup changed by hand is saved first, then
        // read back as blocks from what the record holds.
        if ((this.$field.val() || '') === this.read) {
            this.show('visual');
            return;
        }

        this.reread();
    };

    /**
     * Write drawn again from what the record holds, once the field's
     * save is in: after the markup was changed by hand, and after a
     * reload put back what was typed (save-core.js, Back after a
     * reload). A save that did not go through leaves the markup in
     * HTML, where its error is.
     */
    Editor.prototype.reread = function () {
        var self = this;

        this.show('visual');
        this.$canvas.empty();
        this.status('Reading the email...');

        this.save().done(function (stored) {
            if (!stored) {
                self.show('raw');
                return;
            }

            window.TSSGAjax.post(self.action('blocks'), self.record(), { silentFail: true })
                .done(function (data) {
                    self.$field.val(data.html);
                    self.saved = window.TSSGSave.getFieldValue(self.$field);
                    self.read  = data.html;
                    self.$field.data('original-value', self.saved);
                    self.status('');
                    self.load(data.blocks);
                })
                .fail(function (res) {
                    self.status(window.TSSGAjax.message(res, 'The email could not be read. Try again.'));
                    self.show('raw');
                });
        });
    };

    Editor.prototype.preview = function () {
        var self     = this;
        var $preview = this.$wrap.find('[data-ee-preview]');
        var $subject = this.$wrap.find('[data-ee-preview-subject]');

        function say(text) {
            var empty = document.createElement('p');

            empty.className   = 'tssg-preview-empty';
            empty.textContent = text;
            $subject.prop('hidden', true);
            $preview.empty().append(empty);
        }

        say('Drawing the preview...');

        this.save().done(function (stored) {
            if (!stored) {
                say('The email could not be saved, so there is nothing new to show.');
                return;
            }

            if (window.TSSGSave.getFieldValue(self.$field) === '') {
                say('No content to preview yet.');
                return;
            }

            window.TSSGAjax.post(self.action('preview'), self.record(), { silentFail: true })
                .done(function (data) {
                    var html = String(data.html || '').replace(/<head>/i, '<head><base target="_blank">');

                    $subject.text('Subject: ' + (data.subject || '(none)')).prop('hidden', false);
                    $preview.empty().append(frame(html, 'The email as it will arrive'));
                })
                .fail(function (res) {
                    say(window.TSSGAjax.message(res, 'The preview could not be drawn. Try again.'));
                });
        });
    };

    Editor.prototype.editHtml = function (block) {
        var start = 0;

        for (var i = 0; i < this.blocks.length && this.blocks[i] !== block; i++) {
            start += source(this.blocks[i]).length;
        }

        var length = source(block).length;
        var field  = this.$field[0];

        this.show('raw');
        field.focus();

        try {
            field.setSelectionRange(start, start + length);
        } catch (e) {
            // A field that cannot hold a selection still has the focus
        }
    };

    // -- Wiring

    function editorOf(node) {
        return $(node).closest('.tssg-email-editor').data('tssgEmailEditor') || null;
    }

    function each(fn) {
        $('.tssg-email-editor').each(function () {
            var editor = $(this).data('tssgEmailEditor');
            if (editor) fn(editor);
        });
    }

    // Every editor in root not started yet: the page's own as it
    // loads, and one put on the page later, as a sheet's body is.
    function init(root) {
        if (!window.TSSGSave || !window.TSSGAjax) return;

        $(root || document).find('.tssg-email-editor').addBack('.tssg-email-editor').each(function () {
            if (!$(this).data('tssgEmailEditor')) $(this).data('tssgEmailEditor', new Editor($(this)));
        });
    }

    $(function () { init(document); });

    $(document).on('tssg:sheet:filled', function (e, body) { init(body); });

    // A reload drew the page before its parting save was in, and
    // save-core.js put what was typed back in the field: Write is
    // drawn again once that save is in
    $(document).on('tssg:field-restored', 'textarea[data-field]', function () {
        var editor = editorOf(this);

        if (editor && editor.$field[0] === this) editor.reread();
    });

    // What a save put in the record, so the editor can tell a save
    // that went through from one that did not
    $(document).on('tssg:field-saved', function (e, data) {
        if (!data || !data.$field) return;

        each(function (editor) {
            if (editor.$field[0] === data.$field[0]) editor.saved = String(data.value == null ? '' : data.value);
        });
    });

    document.addEventListener('selectionchange', function () {
        each(function (editor) { editor.remember(); });
    });

    $(document).on('click', '.tssg-email-editor .tssg-editor-tab', function (e) {
        var editor = editorOf(this);

        e.preventDefault();
        if (editor) editor.open($(this).data('tab'));
    });

    $(document).on('focusin click', '.tssg-ee-block', function () {
        var editor = editorOf(this);

        if (editor) editor.activate(editor.blockOf(this));
    });

    $(document).on('input', '.tssg-ee-slot', function () {
        var editor = editorOf(this);

        if (editor) editor.slotChanged(this);
    });

    $(document).on('keydown', '.tssg-ee-slot', function (e) {
        var editor = editorOf(this);

        if (!editor || e.originalEvent.isComposing) return;

        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            editor.enter(this);
            return;
        }

        if (e.key === 'Backspace') {
            var range = rangeIn(this);
            if (range && caretAtStart(this, range) && editor.joinBack(this)) e.preventDefault();
        }
    });

    // A phone's keyboard does not always name its keys: the same two
    // presses, as the change the browser is about to make
    $(document).on('beforeinput', '.tssg-ee-slot', function (e) {
        var editor = editorOf(this);
        var type   = e.originalEvent.inputType;

        if (!editor) return;

        if (type === 'insertParagraph') {
            e.preventDefault();
            editor.enter(this);
            return;
        }

        if (type === 'deleteContentBackward') {
            var range = rangeIn(this);
            if (range && caretAtStart(this, range) && editor.joinBack(this)) e.preventDefault();
        }
    });

    $(document).on('paste', '.tssg-ee-slot', function (e) {
        var editor = editorOf(this);
        var data   = e.originalEvent.clipboardData;

        if (!editor || !data) return;

        e.preventDefault();
        editor.paste(this, pasted(data));
    });

    // Dropped markup would land as it is; words are typed or pasted
    $(document).on('drop', '.tssg-ee-slot', function (e) {
        e.preventDefault();
    });

    // Focus gone from the Write view: the body saves, as a field
    // left does. The blur raised on the field is itself a focusout
    // here, so only what the canvas loses counts.
    $(document).on('focusout', '.tssg-ee-canvas', function (e) {
        var editor = editorOf(this);
        var to     = e.relatedTarget;

        if (!editor || editor.view !== 'visual') return;
        if (to && editor.$wrap[0].contains(to)) return;

        editor.$field.trigger('blur');
    });

    // A tool, and a row of Insert, keeps the caret where it is
    $(document).on('mousedown', '.tssg-ee-tool, .tssg-ee-insert-item', function (e) {
        e.preventDefault();
    });

    $(document).on('click', '.tssg-ee-toolbar [data-ee-tool]', function (e) {
        var editor = editorOf(this);
        var tool   = $(this).data('ee-tool');

        e.preventDefault();
        if (!editor) return;

        if (tool === 'link') {
            editor.openLink();
        } else {
            editor.mark(tool);
        }
    });

    $(document).on('click', '[data-ee-link]', function (e) {
        var editor = editorOf(this);
        var what   = $(this).data('ee-link');

        e.preventDefault();
        if (!editor) return;

        if (what === 'cancel') {
            editor.closeLink();
        } else {
            editor.applyLink(what === 'remove');
        }
    });

    $(document).on('keydown', '[data-ee-link-address]', function (e) {
        var editor = editorOf(this);

        if (!editor) return;

        if (e.key === 'Enter') {
            e.preventDefault();
            editor.applyLink(false);
        } else if (e.key === 'Escape') {
            e.stopPropagation();
            editor.closeLink();
        }
    });

    $(document).on('click', '[data-ee-insert-open]', function (e) {
        var editor = editorOf(this);

        e.preventDefault();
        if (!editor) return;

        if (editor.insertOpen()) {
            editor.closeInsert(false);
        } else {
            editor.openInsert(e.detail === 0);
        }
    });

    $(document).on('click', '[data-ee-add]', function (e) {
        var editor = editorOf(this);

        e.preventDefault();
        if (!editor) return;

        editor.closeInsert(false);
        editor.add($(this).data('ee-add'));
    });

    // The menu's rows walk with the arrows, as a menu's do
    $(document).on('keydown', '[data-ee-insert-menu]', function (e) {
        var editor = editorOf(this);
        var $items = $(this).find('[role="menuitem"]');
        var at     = $items.index(document.activeElement);

        if (!editor) return;

        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            $items.eq((at + (e.key === 'ArrowDown' ? 1 : -1) + $items.length) % $items.length).trigger('focus');
        } else if (e.key === 'Home' || e.key === 'End') {
            e.preventDefault();
            (e.key === 'Home' ? $items.first() : $items.last()).trigger('focus');
        } else if (e.key === 'Tab') {
            editor.closeInsert(false);
        }
    });

    // A press anywhere else closes the menu
    $(document).on('click', function (e) {
        each(function (editor) {
            if (editor.insertOpen() && !$(e.target).closest('[data-ee-insert]').is(editor.$wrap.find('[data-ee-insert]'))) {
                editor.closeInsert(false);
            }
        });
    });

    // Escape with the menu open is the menu's. It is marked on the way
    // down, so a sheet around the editor does not close on the same
    // press (modal-swipe.js, the overlay stack).
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;

        each(function (editor) {
            if (!editor.insertOpen()) return;

            var inMenu = editor.$insert()[0].contains(document.activeElement);

            editor.closeInsert(inMenu);
            if (window.TSSGOverlayStack) window.TSSGOverlayStack.markEscapeHandled(e);
        });
    }, true);

    $(document).on('click', '.tssg-ee-block [data-ee-act]', function (e) {
        var editor = editorOf(this);
        var block  = editor ? editor.blockOf(this) : null;
        var act    = $(this).data('ee-act');

        e.preventDefault();
        if (!block) return;

        if (act === 'up')         editor.move(block, -1);
        if (act === 'down')       editor.move(block, 1);
        if (act === 'delete')     editor.erase(block);
        if (act === 'edit-html')  editor.editHtml(block);
        if (act === 'row-add')    editor.addRow(block, editor.currentRow(block), '');
        if (act === 'row-remove') editor.dropRow(block, editor.currentRow(block));
        if (act === 'upload')     $(this).closest('.tssg-ee-fields').find('[data-ee-file]')[0].click();
    });

    $(document).on('input change', '.tssg-ee-block [data-ee-set]', function (e) {
        var editor = editorOf(this);
        var block  = editor ? editor.blockOf(this) : null;
        var name   = $(this).data('ee-set');

        if (!block) return;

        // A color is chosen, not typed
        if (name === 'variant' && e.type !== 'change') return;

        editor.setField(block, name, $(this).val() || '', e.type === 'change');
    });

    $(document).on('change', '.tssg-ee-block [data-ee-file]', function () {
        var editor = editorOf(this);
        var block  = editor ? editor.blockOf(this) : null;
        var file   = this.files && this.files[0];

        if (!block || !file) return;

        editor.upload(block, file, $(this).closest('.tssg-ee-fields').find('[data-ee-upload-note]'));
        this.value = '';
    });

    window.TSSGEmailEditor = {
        /** Start the editors in markup put on the page after it loaded. */
        init: init,

        /**
         * Put text where the caret last stood in the editor that
         * owns a textarea. False when the textarea is no editor's or
         * the editor is not in Write, and the caller inserts into
         * the textarea as it always has.
         */
        insertText: function (textarea, text) {
            var editor = editorOf(textarea);

            if (!editor || editor.$field[0] !== textarea || editor.view !== 'visual') return false;

            editor.insert(text);
            return true;
        },

        /**
         * Put a whole body in the editor that owns a textarea, as
         * blocks the server read (EmailBody::blocks()), and show it in
         * Write. The field follows and saves as typing does. False
         * when the textarea is no editor's. Mail's AI presses fill
         * the email modal this way (mail-assist.js), and Undo puts the
         * earlier blocks back the same way.
         */
        replace: function (textarea, blocks) {
            var editor = editorOf(textarea);

            if (!editor || editor.$field[0] !== textarea) return false;

            editor.show('visual');
            editor.load(blocks);
            editor.sync();
            editor.$field.trigger('blur');
            return true;
        },
    };

})(window, jQuery);
