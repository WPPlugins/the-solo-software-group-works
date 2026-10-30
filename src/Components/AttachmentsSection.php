<?php
// src/Components/AttachmentsSection.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * Attachments section wrapping section + file-upload.
 *
 * Every module has an attachments section with minor variations
 * in accepted file types and hint text. This component provides
 * the standard wrapper so modules don't rewrite the section +
 * file-upload nesting.
 *
 * Usage:
 *   {{-- Client: default types --}}
 *   <x-tssg.attachments-section :model="$model" />
 *
 *   {{-- Proposal: wider accept types with hint --}}
 *   <x-tssg.attachments-section :model="$model"
 *       hint="Upload contracts or SOWs for the client to review."
 *       accept="image/jpeg,image/png,application/pdf,.doc,.docx" />
 *
 *   {{-- Messaging: custom title --}}
 *   <x-tssg.attachments-section :model="$model"
 *       title="Media"
 *       hint="Attach images or use {default_photo}." />
 *
 *   {{-- Opt out of the thumbnail search filter --}}
 *   <x-tssg.attachments-section :model="$model"
 *       :searchable-thumb-select="false" />
 */
class AttachmentsSection extends Component
{
    public mixed $model;
    public string $title;
    public ?string $hint;
    public string $accept;
    public bool $multiple;
    public bool $searchableThumbSelect;

    /** Default accepted file types (images + PDF). */
    private const DEFAULT_ACCEPT =
        'image/jpeg,image/png,image/gif,image/webp,application/pdf';

    public function __construct(
        mixed   $model,
        string  $title    = 'Files',
        ?string $hint     = null,
        ?string $accept   = null,
        bool    $multiple = true,
        bool    $searchableThumbSelect = true
    ) {
        $this->model                 = $model;
        $this->title                 = $title;
        $this->hint                  = $hint;
        $this->accept                = $accept ?? self::DEFAULT_ACCEPT;
        $this->multiple              = $multiple;
        $this->searchableThumbSelect = $searchableThumbSelect;
    }

    public function render(): string
    {
        return 'admin.components.attachments-section';
    }
}
