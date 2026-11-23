<?php
// src/Model/PresetLineItem.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\PresetLineItemRepository;

/**
 * Preset line item.
 *
 * On apply, copied (snapshot) into the target's own line
 * item table. Mirrors the financial line item shape so
 * the apply flow is a flat field copy.
 */
class PresetLineItem extends AbstractLineItem
{
    /** A preset holds typed lines: it keeps the switch of a line it is captured from, never its kind. */
    public function copyTaxFrom(AbstractLineItem $source): void
    {
        parent::copyTaxFrom($source);
        $this->line_kind = self::KIND_TEXT;
    }

    public static function findByPreset(int $presetId): array
    {
        return static::repo()?->findByPreset($presetId) ?? [];
    }
  
    protected static function repositoryClass(): string
    {
        return PresetLineItemRepository::class;
    }
}
