<?php
// src/Components/EmailEditor.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Utils\EmailBody;
use TSSG\Works\Utils\NotifierHtml;

/**
 * The email editor (MAIL.md, Part 27, conversation 3): one place an
 * email's body is written, on a notifier's edit page and a
 * campaign's alike.
 *
 * Three views of the one stored field. Write draws the body as
 * blocks (EmailBody::blocks()) a person changes by typing: the
 * words of a paragraph, a button, a table's cell. HTML is the
 * markup itself, the textarea the field always was, and the field
 * autosave watches. Preview is the email as it will arrive.
 *
 * The body is operator-authored markup (HtmlPreview), so nothing
 * stored is written into the page as markup: email-editor.js draws
 * each block from its parts with its own elements, and a stretch
 * the editor does not know is shown in a sandboxed frame.
 *
 * Usage:
 *   <x-tssg.email-editor :model="$model" :tags="$mergeTags" />
 *
 * The after slot sits under the editor (the notifier's footer
 * toggle).
 *
 * A block is added from the toolbar's Insert menu, the + after Bold,
 * Italic and Link, and lands after the block the caret is in (MAIL.md,
 * decision 172). It took the add row of pills under the canvas.
 *
 * compose is an email a person writes to someone, in the email modal
 * (MAIL.md, Part 10): Write alone. Nothing fills a merge tag in an
 * email written by hand, so there is no Insert Field, and Insert's
 * Signature puts in the signature itself (signature, the lines the
 * modal starts a new email with, Mail\Drafts::signature()) where a
 * notifier's is the {signoff} tag. There is no Preview either: the
 * email leaves in the document Works' other email uses, with no
 * footer, which is what Preview shows a notifier without one.
 *
 * previewHint is the line under the Preview: sample details on a
 * notifier's page, the first person on the list in a send's email
 * step (MAIL.md, Part 25).
 */
class EmailEditor extends Component
{
    /** What a person calls each color a button or a callout comes in. */
    private const COLORS = [
        'primary'    => 'Navy',
        'secondary'  => 'Gold outline',
        'money'      => 'Green',
        'refund'     => 'Purple',
        'teal'       => 'Teal',
        'periwinkle' => 'Blue',
        'danger'     => 'Red',
    ];

    /** The blocks Insert offers, in its order: EmailBody::palette() key to label. */
    private const ADDS = [
        'text'      => 'Text',
        'image'     => 'Picture',
        'button'    => 'Button',
        'heading'   => 'Heading',
        'list'      => 'List',
        'table'     => 'Table',
        'panel'     => 'Callout',
        'divider'   => 'Line',
        'signature' => 'Signature',
    ];

    /** The dashicon each of Insert's rows wears. */
    private const ICONS = [
        'text'      => 'editor-paragraph',
        'image'     => 'format-image',
        'button'    => 'button',
        'heading'   => 'heading',
        'list'      => 'editor-ul',
        'table'     => 'editor-table',
        'panel'     => 'format-aside',
        'divider'   => 'minus',
        'signature' => 'edit',
    ];

    public object $model;
    public array  $tags;
    public string $name;
    public string $category;
    public int    $rows;
    public bool   $compose;
    public string $previewHint;
    public string $signature;

    public function __construct(
        object $model,
        array  $tags = [],
        string $name = 'body_html',
        string $category = '',
        int    $rows = 12,
        bool   $compose = false,
        string $previewHint = 'Sample details stand in for the fields. Send Test shows how it arrives in a real inbox.',
        string $signature = ''
    ) {
        $this->model    = $model;
        $this->tags     = $tags;
        $this->name     = $name;
        $this->category = $category;
        $this->rows     = $rows;
        $this->compose     = $compose;
        $this->previewHint = $previewHint;
        $this->signature   = trim($signature);
    }

    /** @return list<array<string, mixed>> The stored body as the editor's blocks. */
    public function blocks(): array
    {
        return EmailBody::blocks((string) ($this->model->{$this->name} ?? ''));
    }

    /**
     * What Insert offers. An email written by hand offers Signature
     * only where there is a signature to put in.
     *
     * @return array<string, string>
     */
    public function adds(): array
    {
        return $this->compose && $this->signature === ''
            ? array_diff_key(self::ADDS, ['signature' => true])
            : self::ADDS;
    }

    public function icon(string $key): string
    {
        return 'dashicons-' . (self::ICONS[$key] ?? 'plus-alt2');
    }

    /** The id of the Insert menu, one per editor a page can hold. */
    public function insertId(): string
    {
        return 'tssg-ee-insert-' . ($this->compose ? 'compose' : sanitize_key($this->name));
    }

    /**
     * The signature an email written by hand puts in, as the editor's
     * blocks (email-editor.js reads them from data-ee-signature), or
     * none where Insert puts in the palette's own.
     *
     * @return list<array<string, mixed>>
     */
    public function signatureBlocks(): array
    {
        return $this->compose && $this->signature !== '' ? EmailBody::blocks($this->signature) : [];
    }

    /**
     * Variant to label, for every variant NotifierHtml draws. One it
     * gains before this map does is named by its key.
     *
     * @return array<string, string>
     */
    public function colors(): array
    {
        $colors = [];

        foreach (NotifierHtml::variants() as $variant) {
            $colors[$variant] = self::COLORS[$variant] ?? ucfirst($variant);
        }

        return $colors;
    }

    public function render(): string
    {
        return 'admin.components.email-editor';
    }
}
