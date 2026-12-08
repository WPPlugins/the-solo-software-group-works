<?php
// src/Components/MailCheckup.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Mail\Checkup;
use TSSG\Works\Settings\Settings;

/**
 * The checkup (MAIL.md, Part 8), drawn three ways.
 *
 * Whole, in Mail setup and under Settings > Mail: the last run's rows
 * with Check again. Where there is no last run, or it was read against
 * another mailbox or From address, the list is drawn empty and marked
 * to run itself once it is shown (mail-checkup.js). Under Settings >
 * Mail the list is folded under its summary ($summarised), which says
 * when it was read, so the list does not say it again.
 *
 * As its summary ($summary), in the header of Settings > Mail's
 * Checkup section, so the folded section still says how mail stands:
 * a bar a segment a row, how many passed, the rest by state, and when
 * (Checkup::summary()).
 *
 * As a line, where mail is written (the notifier editor): one warning
 * that says how many rows need fixing and links to the whole list,
 * drawn only while one does and only for a Works Admin, who is the
 * one who can fix it. It reads the last run and never runs one, so a
 * page that draws it asks DNS nothing.
 *
 * A row worth a look is not counted. It is said in full on the list.
 */
class MailCheckup extends Component
{
    public bool   $line;
    public bool   $summary;
    public bool   $summarised;
    public ?array $run;
    public int    $failing;
    public array  $tally;
    public string $url;
    public bool   $visible;

    public function __construct(bool $line = false, bool $summary = false, bool $summarised = false)
    {
        $this->line       = $line;
        $this->summary    = $summary;
        $this->summarised = $summarised;
        $this->run        = Checkup::last();
        $this->failing    = Checkup::failing($this->run);
        $this->tally      = $summary ? Checkup::summary($this->run) : [];
        $this->url        = Settings::sectionUrl('mail', 'tssg-mail-checkup');
        $this->visible    = !$line || ($this->failing > 0 && Access::can(Access::CAP_ADMIN));
    }

    public function render(): string
    {
        return 'admin.components.mail-checkup';
    }
}
