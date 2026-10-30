<?php
// src/Components/SetupGuide.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Data\SetupGuides;

/**
 * Collapsed walkthrough for a third-party connection.
 *
 * Sits beside the credential fields it explains, on both the install
 * wizard and the Settings Integrations tab, reading the same copy
 * from SetupGuides either way.
 *
 * Native <details>, so it needs no script and survives a page with
 * its JS broken -- which is exactly the state someone reaching for
 * setup instructions may be in.
 *
 * Usage:
 *   <x-tssg.setup-guide guide="stripe" />
 */
class SetupGuide extends Component
{
    public string $key;
    public array  $guide;

    public function __construct(string $guide)
    {
        $this->key   = $guide;
        $this->guide = SetupGuides::get($guide) ?? [];
    }

    /**
     * Whether there is anything to show. An unknown key renders
     * nothing rather than an empty shell.
     */
    public function hasGuide(): bool
    {
        return !empty($this->guide['steps']);
    }

    public function title(): string
    {
        return (string) ($this->guide['title'] ?? '');
    }

    public function intro(): string
    {
        return (string) ($this->guide['intro'] ?? '');
    }

    /**
     * @return array<int, array{text: string, note: string}>
     */
    public function steps(): array
    {
        return $this->guide['steps'] ?? [];
    }

    /**
     * @return array{label: string, url: string}|null
     */
    public function link(): ?array
    {
        return $this->guide['link'] ?? null;
    }

    public function render(): string
    {
        return 'admin.components.setup-guide';
    }
}
