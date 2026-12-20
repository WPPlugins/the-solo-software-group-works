<?php
// src/Model/MailActivityLog.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

/**
 * Mail's own activity (MAIL.md, Part 16): what was done to a
 * mailbox, logged against its row. Who took a person's mailbox
 * over, who it was handed to and when its password changed are a
 * Works Admin's to read, so the entries are scoped here, at the
 * log's own tier, and not left to the tier that opens the Mail
 * page (ActivityLog::typeReadableBy()).
 *
 * No entry holds a password, and none names an email's subject or
 * its words: an entry says what was done to the mailbox and by
 * whom. An export, a backup and an auto-clean run say how many
 * emails, never which.
 */
class MailActivityLog extends ActivityLog
{
    // -- Action constants

    public const ACTION_MAILBOX_MADE     = 'mailbox_made';
    public const ACTION_WORK_EMAIL_SET   = 'work_email_set';
    public const ACTION_MAIN_NAMED       = 'main_named';
    public const ACTION_MAIN_CLEARED     = 'main_cleared';
    public const ACTION_MEMBER_ADDED     = 'member_added';
    public const ACTION_MEMBER_REMOVED   = 'member_removed';
    public const ACTION_TAKEN_OVER       = 'taken_over';
    public const ACTION_REASSIGNED       = 'reassigned';
    public const ACTION_HOLDER_LEFT      = 'holder_left';
    public const ACTION_PASSWORD_SET     = 'password_set';
    public const ACTION_PASSWORD_CHANGED = 'password_changed';
    // Moving and backups (MAIL.md, Part 15)
    public const ACTION_EXPORTED         = 'mail_exported';
    public const ACTION_BACKED_UP        = 'backed_up';
    public const ACTION_BACKUP_SKIPPED   = 'backup_skipped';
    public const ACTION_AUTO_CLEAN_SET   = 'auto_clean_set';
    public const ACTION_AUTO_CLEANED     = 'auto_cleaned';

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'action' => [
                self::ACTION_MAILBOX_MADE     => 'Mailbox Made',
                self::ACTION_WORK_EMAIL_SET   => 'Work Email Set',
                self::ACTION_MAIN_NAMED       => 'Main Mailbox Named',
                self::ACTION_MAIN_CLEARED     => 'Main Mailbox Cleared',
                self::ACTION_MEMBER_ADDED     => 'Member Added',
                self::ACTION_MEMBER_REMOVED   => 'Member Removed',
                self::ACTION_TAKEN_OVER       => 'Taken Over',
                self::ACTION_REASSIGNED       => 'Reassigned',
                self::ACTION_HOLDER_LEFT      => 'Holder Left',
                self::ACTION_PASSWORD_SET     => 'New Password for a Phone',
                self::ACTION_PASSWORD_CHANGED => 'Password Changed',
                self::ACTION_EXPORTED         => 'Exported',
                self::ACTION_BACKED_UP        => 'Backed Up',
                self::ACTION_BACKUP_SKIPPED   => 'Backup Skipped',
                self::ACTION_AUTO_CLEAN_SET   => 'Auto-clean Set',
                self::ACTION_AUTO_CLEANED     => 'Auto-cleaned',
            ],
            default => [],
        };
    }
}
