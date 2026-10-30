<?php
// src/Components/Section.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Access;

/**
 * Reusable edit page section wrapper.
 *
 * Replaces the bare <div class="section"> +
 * <h3 class="section-title"> pattern used across
 * all edit page blades.
 *
 * Collapsible sections (collapsible=true) participate
 * in section-collapse.js. Initial state is controlled
 * by initialCollapsed -- defaults to false (expanded).
 * The wrapping class will be "is-collapsed" or
 * "is-expanded" accordingly so section-collapse.js can
 * pick up the state on click without needing to
 * compute it.
 *
 * Usage:
 *   <x-tssg.section title="Details" hint="Fill in the basics.">
 *       ... fields ...
 *   </x-tssg.section>
 *
 *   <x-tssg.section title="Details">
 *       <x-slot:titleActions>
 *           <span class="tssg-ref-inline">REF-001</span>
 *       </x-slot:titleActions>
 *       ... fields ...
 *   </x-tssg.section>
 *
 *   <x-tssg.section title="Auto Promo Settings"
 *       :collapsible="true"
 *       :initialCollapsed="!$enabled">
 *       ... toggleable controls ...
 *   </x-tssg.section>
 *
 *   <x-tssg.section>
 *       ... untitled content ...
 *   </x-tssg.section>
 *
 *   <x-tssg.section title="Twilio" feature="sms">
 *       ... fields for a paid feature. A section for a feature
 *       the build does not carry renders nothing at all: no
 *       title, no wrapper. One the build carries but the license
 *       does not cover keeps its title and shows the lock note
 *       from the strip-listed slot partial in place of the body,
 *       so nothing configurable is offered that the license will
 *       not act on ...
 *   </x-tssg.section>
 */
class Section extends Component
{
    public ?string $title;
    public ?string $hint;
    public ?string $id;
    public bool $collapsible;
    public bool $initialCollapsed;
    public string $feature;
    public bool $carried;
    public bool $locked;

    public function __construct(
        ?string $title           = null,
        ?string $hint            = null,
        ?string $id              = null,
        bool    $collapsible     = false,
        bool    $initialCollapsed = false,
        string  $feature         = ''
    ) {
        $this->title            = $title;
        $this->hint             = $hint;
        $this->id               = $id;
        $this->collapsible      = $collapsible;
        $this->initialCollapsed = $initialCollapsed;
        $this->feature          = $feature;

        // Presence decides first: a build that does not ship the
        // module draws no section for it. The license only comes
        // into it once the module is carried.
        $this->carried = $feature === '' || Access::carries($feature);
        $this->locked  = $feature !== '' && !Access::allows($feature);
    }

    /**
     * Resolved class string for the section wrapper.
     * Combines the base "section", optional collapsible
     * marker, and the initial state class.
     */
    public function wrapperClass(): string
    {
        $classes = ['section'];

        if ($this->collapsible) {
            $classes[] = 'is-collapsible';
            $classes[] = $this->initialCollapsed
                ? 'is-collapsed'
                : 'is-expanded';
        }

        return implode(' ', $classes);
    }

    public function render(): string
    {
        return 'admin.components.section';
    }
}
