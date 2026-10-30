<?php
// src/Components/CalendarScopePill.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Service\CalendarService;

/**
 * Whose schedule the calendar shows, as a small pill-shaped select.
 *
 * Only where there is a choice to make: the team module has to be
 * available, and the viewer has to have more than one boundary. A
 * manager picks from Everyone, Mine, My services, each servicer and
 * Unassigned; a CRM User who leads a service picks Mine, My services
 * or Both. Anyone else has a fixed boundary and sees no pill, and a
 * single-user free install never draws one.
 *
 * The select carries data-calendar-pref="scope", so calendar.js saves
 * it through the prefs route like the other calendar settings and
 * reloads what the pill sits in. The page and the dashboard widget
 * each draw one, so the id takes the context.
 *
 * Usage:
 *   <x-tssg.calendar-scope-pill context="page" />
 */
class CalendarScopePill extends Component
{
    public string $context;
    public string $selectId;

    /** @var array<string,string> */
    public array $options = [];
    public string $current = '';

    public function __construct(string $context = 'page')
    {
        $viewerId = get_current_user_id();

        $this->context  = sanitize_key($context) ?: 'page';
        $this->selectId = 'tssg-calendar-scope-' . $this->context;

        if (!Access::available(Access::FEATURE_TEAM)) {
            return;
        }

        $this->options = CalendarService::scopeOptions($viewerId);

        // prefs() narrows the saved scope to these options, so one
        // of them is always the selected one.
        if ($this->options !== []) {
            $this->current = (string) CalendarService::prefs($viewerId)['scope'];
        }
    }

    /**
     * Named shouldShow(), not shouldRender(): TSSG\Works\Vendor\Illuminate\View\Component
     * owns shouldRender() in its own lifecycle.
     */
    public function shouldShow(): bool
    {
        return $this->options !== [];
    }

    public function isCurrent(string $value): bool
    {
        return $value === $this->current;
    }

    public function render(): string
    {
        return 'admin.components.calendar-scope-pill';
    }
}
