<?php
// src/Model/Posting.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Controllers\Admin\Banking\BankReviewController;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Controllers\Public\GoController;
use TSSG\Works\Model\AbstractModel;

/**
 * One revision of one source document and the journal entry it
 * produced (POSTING.md 4). The row is claimed first with journal_id
 * null and completed once; a row still null after the task interval
 * is an interrupted posting the walk finishes. A void row is keyed
 * void: plus the revision it reversed. An opening receivable is
 * keyed opening: plus sixteen hex of the document's state, the
 * figure it posts and the row it follows, so an opening posted again
 * at another figure has a key of its own
 * (LedgerPoster::openingUnit()); the void of one is void: plus those
 * sixteen, since the two prefixes together overrun the column. The
 * source is a CRM billing document or one of Books' own seven
 * (DOCUMENT_SOURCES), the last a sales tax payment since the Taxes
 * module, which post through DocumentPoster.
 */
class Posting extends AbstractModel
{
    public const SOURCE_INVOICE       = 'invoice';
    public const SOURCE_PAYMENT       = 'payment';
    public const SOURCE_CREDIT_NOTE   = 'credit_note';
    public const SOURCE_PAYOUT        = 'payout';
    public const SOURCE_EXPENSE       = 'expense';
    public const SOURCE_BILL          = 'bill';
    public const SOURCE_BILL_PAYMENT  = 'bill_payment';
    public const SOURCE_VENDOR_CREDIT = 'vendor_credit';
    public const SOURCE_MILEAGE_TRIP  = 'mileage_trip';
    public const SOURCE_BANK_LINE     = 'bank_line';
    /** A sales tax payment, keyed to the filing period it settles (modules/taxes.md 5). */
    public const SOURCE_TAX_PAYMENT   = 'tax_payment';

    /** Books' own documents, which DocumentPoster posts and the document walk reads (modules/expenses.md 5, modules/banking.md 5, modules/taxes.md 5). */
    public const DOCUMENT_SOURCES = [
        self::SOURCE_EXPENSE,
        self::SOURCE_BILL,
        self::SOURCE_BILL_PAYMENT,
        self::SOURCE_VENDOR_CREDIT,
        self::SOURCE_MILEAGE_TRIP,
        self::SOURCE_BANK_LINE,
        self::SOURCE_TAX_PAYMENT,
    ];

    public const VOID_PREFIX    = 'void:';
    public const OPENING_PREFIX = 'opening:';

    /**
     * Between a revision and its repeat count when a document comes
     * back to a state that posted once and was since reversed
     * (revision~2, ~3...), since the key is written once
     * (modules/ledger.md, Idempotency).
     */
    public const REPEAT_MARK = '~';

    /** The source types as the screens name them; manual is the Journal tab's word for an entry with no posting row. */
    public const SOURCE_LABELS = [
        self::SOURCE_INVOICE       => 'Invoice',
        self::SOURCE_PAYMENT       => 'Payment',
        self::SOURCE_CREDIT_NOTE   => 'Credit note',
        self::SOURCE_PAYOUT        => 'Payout',
        self::SOURCE_EXPENSE       => 'Expense',
        self::SOURCE_BILL          => 'Bill',
        self::SOURCE_BILL_PAYMENT  => 'Bill payment',
        self::SOURCE_VENDOR_CREDIT => 'Vendor credit',
        self::SOURCE_MILEAGE_TRIP  => 'Mileage trip',
        self::SOURCE_BANK_LINE     => 'Bank line',
        self::SOURCE_TAX_PAYMENT   => 'Tax payment',
    ];

    /** The table has no created_at or updated_at; posted_at is the database's. */
    public static function persistExclude(): array
    {
        return ['created_at', 'updated_at'];
    }

    // -- Labels

    public static function sourceLabelFor(string $sourceType): string
    {
        return self::SOURCE_LABELS[$sourceType] ?? ucfirst(str_replace('_', ' ', $sourceType));
    }

    // -- State

    public function isPosted(): bool
    {
        return (int) ($this->journal_id ?? 0) > 0;
    }

    public function isVoid(): bool
    {
        return str_starts_with((string) $this->revision, self::VOID_PREFIX);
    }

    /**
     * The revision a row stands for: without its void: or opening:
     * prefix and without a repeat mark, the form a snapshot's own
     * revision takes.
     */
    public static function baseRevision(string $revision): string
    {
        foreach ([self::VOID_PREFIX, self::OPENING_PREFIX] as $prefix) {
            if (str_starts_with($revision, $prefix)) {
                $revision = substr($revision, strlen($prefix));
                break;
            }
        }

        $mark = strpos($revision, self::REPEAT_MARK);

        return $mark === false ? $revision : substr($revision, 0, $mark);
    }

    public function isOpening(): bool
    {
        return str_starts_with((string) $this->revision, self::OPENING_PREFIX);
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- The clock

    /**
     * posted_at in the site's time zone, as 'Y-m-d H:i:s'. The column is
     * the database's own clock (the default on the insert, which the
     * walk's "older than" reads compare against the database's NOW()),
     * so a screen that puts it beside a time PHP stamped, an entry's
     * created_at or an activity row, reads it as a moment first
     * (PostingRepository::epochOf()) and writes that moment on the
     * site's clock; '' while the row has none.
     */
    public function postedAtLocal(): string
    {
        $raw   = trim((string) ($this->posted_at ?? ''));
        $epoch = $raw === '' ? null : (new PostingRepository())->epochOf($raw);

        return $epoch === null ? '' : wp_date('Y-m-d H:i:s', $epoch);
    }

    // -- The document's page

    /**
     * The page a Books source opens, for the entry view and the Logs
     * hub's Ledger tab: the expense, bill or trip editor, the filing
     * period of a tax payment, or the vendor's page for a payment or
     * a credit, which are listed there (modules/expenses.md 8); ''
     * for a CRM source, which core's short-link router names instead.
     */
    public static function sourceAdminUrl(string $sourceType, int $sourceId): string
    {
        if ($sourceId <= 0) {
            return '';
        }

        // A bank line opens the worklist filtered to its account and
        // scrolled to the line (modules/banking.md 8); the page is paid.
        if ($sourceType === self::SOURCE_BANK_LINE) {
            if (!class_exists(BankReviewController::class)) {
                return '';
            }
            $line = BankLine::find($sourceId);

            return $line instanceof BankLine
                ? admin_url('admin.php?page=' . BankReviewController::SLUG . '&account=' . (int) $line->bank_account_id . '&line=' . $sourceId)
                : '';
        }

        // A tax payment opens the filing period it settles.
        $slug = match ($sourceType) {
            self::SOURCE_EXPENSE      => 'tssg-expense-edit',
            self::SOURCE_BILL         => 'tssg-bill-edit',
            self::SOURCE_MILEAGE_TRIP => 'tssg-trip-edit',
            self::SOURCE_TAX_PAYMENT  => 'tssg-tax-period-edit',
            default                   => '',
        };
        if ($slug !== '') {
            return admin_url('admin.php?page=' . $slug . '&id=' . $sourceId);
        }

        $vendorId = match ($sourceType) {
            self::SOURCE_BILL_PAYMENT  => (int) (BillPayment::find($sourceId)?->vendor_id ?? 0),
            self::SOURCE_VENDOR_CREDIT => (int) (VendorCredit::find($sourceId)?->vendor_id ?? 0),
            default                    => 0,
        };

        return $vendorId > 0 ? admin_url('admin.php?page=tssg-vendor-edit&id=' . $vendorId) : '';
    }

    /**
     * The page any source opens, for a list that mixes them (the entry
     * view's Source line, a filing period's lines): a Books document's
     * own (sourceAdminUrl()), or a CRM one's where core's short-link
     * router routes it: an invoice or a credit note by id, a payment
     * through its invoice's reference. '' where no page answers.
     */
    public static function documentUrl(string $sourceType, int $sourceId, string $reference = ''): string
    {
        if ($sourceId <= 0) {
            return '';
        }

        if ($sourceType === self::SOURCE_INVOICE) {
            return GoController::recordUrl('invoice', $sourceId);
        }
        if ($sourceType === self::SOURCE_CREDIT_NOTE) {
            return GoController::recordUrl('credit-note', $sourceId);
        }
        if ($sourceType === self::SOURCE_PAYMENT) {
            $invoiceId = $reference === '' ? null : (new PostingRepository())->sourceIdForReference(self::SOURCE_INVOICE, $reference);

            return $invoiceId === null ? '' : GoController::recordUrl('invoice', $invoiceId);
        }

        return in_array($sourceType, self::DOCUMENT_SOURCES, true) ? self::sourceAdminUrl($sourceType, $sourceId) : '';
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return PostingRepository::class;
    }

    /**
     * A posting row is the engine's record of what it posted and is never deleted.
     * The list handler takes its class from the request, so the rule
     * is said here, where that handler asks before a trash or a
     * permanent delete.
     */
    public function deleteRefusal(): ?string
    {
        return 'A posting is the record of what was posted and is never deleted.';
    }
}
